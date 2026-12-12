<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Services\Attendance;

use App\Models\AttendanceRecord;
use App\Models\AttendanceWindow;
use App\Models\LeaveRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class AttendanceLeaveService
{
    public function __construct(private readonly AttendanceHistory $history) {}

    /** Standard committed reads; never use READ UNCOMMITTED or an M3 request-body approval flag. */
    public function applicable(AttendanceRecord $record, ?array $approvedIds = null): ?LeaveRequest
    {
        $snapshot = is_array($record->academic_snapshot) ? $record->academic_snapshot : [];
        $termId = $snapshot['academic_term_id'] ?? $record->academicGroup?->academic_term_id;
        $offeringId = $snapshot['course_offering_id'] ?? $record->classSession?->timetableSlot?->class?->course_offering_id;
        $date = substr((string) $record->classSession->getRawOriginal('session_date'), 0, 10);

        return LeaveRequest::query()->when($approvedIds !== null, fn ($q) => $q->whereIn('id', $approvedIds))->where('student_id', $record->student_id)->where('status', 'approved')
            ->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)
            ->where(fn ($q) => $q->whereNull('academic_term_id')->orWhere('academic_term_id', $termId))
            ->where(fn ($q) => $q->whereNull('course_offering_id')->orWhere('course_offering_id', $offeringId))
            ->where(fn ($q) => $q->whereNull('class_session_id')->orWhere('class_session_id', $record->class_session_id))
            ->orderBy('id')->first();
    }

    /** Caller owns window/record locks. Present and Late are genuine evidence and remain untouched. */
    public function reconcileRecord(AttendanceWindow $window, AttendanceRecord $record, ?array $approved = null): bool
    {
        if (! in_array($record->outcome?->value, ['absent', 'excused'], true)
            || ($record->outcome?->value === 'excused' && $record->verification_status->value === 'verified')
            || $record->classSession->status === 'cancelled') {
            return false;
        }
        $leave = $this->applicable($record, $approved === null ? null : $this->confirmedIds($record, $approved));
        if ($leave === null) {
            return false;
        }
        $before = $this->history->snapshot($record);
        $record->forceFill(['outcome' => 'excused', 'leave_request_id' => $leave->id,
            'verification_status' => 'verified', 'verified_at' => CarbonImmutable::now('UTC'), 'verified_by_user_id' => null,
            'version' => $record->version + 1])->save();
        $this->history->record($window, $record, null, 'attendance.leave_reconciled', $before,
            $this->history->snapshot($record), 'Committed approved leave reconciled.');

        return true;
    }

    /** One HTTP snapshot per relevant student/term, before an ordinary finalisation takes locks. */
    public function prefetch(iterable $records): ?array
    {
        if (! config('attendance.leave_http_enabled', true)) {
            return null;
        }
        abort_unless(DB::transactionLevel() === 0, 503, 'Approved leave information is temporarily unavailable.');
        $snapshots = [];
        foreach ($records as $record) {
            $term = (int) ($record->academic_snapshot['academic_term_id'] ?? 0);
            $key = $record->student_id.':'.$term;
            if (array_key_exists($key, $snapshots)) {
                continue;
            }
            try {
                if ($term < 1) {
                    throw new \RuntimeException('Academic scope unavailable.');
                }
                $snapshots[$key] = app(AttendanceApprovedLeaveClient::class)->fetch($record->student_id, $term);
                Log::info('M2 approved-leave snapshot resolved.', ['source' => 'module3_api', 'academic_term_id' => $term,
                    'approved_count' => count($snapshots[$key])]);
            } catch (Throwable) {
                Log::warning('M2 finalisation deferred: approved-leave HTTP unavailable.');
                abort(503, 'Approved leave information is temporarily unavailable. Please try again later.');
            }
        }

        return $snapshots;
    }

    /** Re-check the returned nomination against current committed local state while holding M2 locks. */
    public function fromSnapshot(AttendanceRecord $record, array $snapshots): ?LeaveRequest
    {
        $key = $record->student_id.':'.(int) ($record->academic_snapshot['academic_term_id'] ?? 0);
        abort_unless(array_key_exists($key, $snapshots), 409, 'Attendance information changed. Please refresh.');

        return $this->applicable($record, $this->confirmedIds($record, $snapshots[$key]));
    }

    /** Remote identifiers nominate candidates; committed local scope/status is revalidated under M2 locks. */
    private function confirmedIds(AttendanceRecord $record, array $approved): array
    {
        $ids = [];
        $committed = LeaveRequest::whereIn('id', array_column($approved, 'id'))->get()->keyBy('id');
        foreach ($approved as $item) {
            if ($item['student_id'] !== $record->student_id) {
                continue;
            }
            $leave = $committed->get($item['id']);
            if ($leave === null || $leave->status !== 'approved') {
                continue;
            }
            foreach (['student_id', 'academic_term_id', 'course_offering_id', 'class_session_id'] as $field) {
                if ($item[$field] !== $leave->$field) {
                    continue 2;
                }
            }
            if ($leave->start_date->toDateString() === $item['start_date'] && $leave->end_date->toDateString() === $item['end_date']) {
                $ids[] = $leave->id;
            }
        }

        return $ids;
    }

    public function reconcile(?int $leaveId = null): int
    {
        // M3 push reconciliation never calls back into M3. Locked verification retains its existing local path.
        $remote = $leaveId === null && (bool) config('attendance.leave_http_enabled', false);
        if ($remote && DB::transactionLevel() !== 0) {
            Log::warning('M2 approved-leave HTTP reconciliation deferred: active transaction.');

            return 0;
        }
        $snapshots = [];
        $changed = 0;
        $query = AttendanceWindow::whereNotNull('finalized_at')->orderBy('id');
        $query->chunkById(100, function ($windows) use (&$changed, $leaveId, $remote, &$snapshots): void {
            if ($remote) {
                $records = AttendanceRecord::whereIn('attendance_window_id', $windows->modelKeys())
                    ->where(fn ($q) => $q->where('outcome', 'absent')->orWhere(fn ($pending) => $pending->where('outcome', 'excused')->where('verification_status', 'pending')))->orderBy('id')->get();
                foreach ($records as $record) {
                    $term = (int) ($record->academic_snapshot['academic_term_id'] ?? 0);
                    $key = $record->student_id.':'.$term;
                    if (! array_key_exists($key, $snapshots)) {
                        try {
                            $snapshots[$key] = $term > 0
                                ? app(AttendanceApprovedLeaveClient::class)->fetch($record->student_id, $term) : null;
                        } catch (Throwable) {
                            // Fail closed: an outage is not an authoritative empty approved-leave result.
                            $snapshots[$key] = null;
                            Log::warning('M2 approved-leave reconciliation deferred: provider unavailable or invalid response.');
                        }
                    }
                }
            }
            foreach ($windows as $item) {
                $changed += DB::transaction(function () use ($item, $leaveId, $remote, &$snapshots): int {
                    ClassSessionLock::acquire($item->class_session_id);
                    $window = AttendanceWindow::whereKey($item->id)->lockForUpdate()->firstOrFail();
                    $count = 0;
                    foreach ($window->records()->where(fn ($q) => $q->where('outcome', 'absent')->orWhere(fn ($pending) => $pending->where('outcome', 'excused')->where('verification_status', 'pending')))->orderBy('id')->lockForUpdate()->get() as $record) {
                        if ($leaveId !== null && $this->applicable($record)?->id !== $leaveId) {
                            continue;
                        }
                        if ($remote) {
                            $key = $record->student_id.':'.(int) ($record->academic_snapshot['academic_term_id'] ?? 0);
                            if (! isset($snapshots[$key])) {
                                continue;
                            }
                            $count += (int) $this->reconcileRecord($window, $record, $snapshots[$key]);
                        } else {
                            $count += (int) $this->reconcileRecord($window, $record);
                        }
                    }

                    return $count;
                }, 3);
            }
        });

        return $changed;
    }
}
