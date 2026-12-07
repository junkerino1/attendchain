<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Services\Attendance;

use App\Models\AttendanceRecord;
use App\Models\AttendanceWindow;
use App\Models\LeaveRequest;
use Illuminate\Support\Facades\DB;

class AttendanceLeaveService
{
    public function __construct(private readonly AttendanceHistory $history) {}

    /** Standard committed reads; never use READ UNCOMMITTED or an M3 request-body approval flag. */
    public function applicable(AttendanceRecord $record): ?LeaveRequest
    {
        $snapshot = $record->academic_snapshot;
        $date = substr((string) $record->classSession->getRawOriginal('session_date'), 0, 10);

        return LeaveRequest::query()->where('student_id', $record->student_id)->where('status', 'approved')
            ->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)
            ->where(fn ($q) => $q->whereNull('academic_term_id')->orWhere('academic_term_id', $snapshot['academic_term_id']))
            ->where(fn ($q) => $q->whereNull('course_offering_id')->orWhere('course_offering_id', $snapshot['course_offering_id']))
            ->where(fn ($q) => $q->whereNull('class_session_id')->orWhere('class_session_id', $record->class_session_id))
            ->orderBy('id')->first();
    }

    /** Caller owns window/record locks. Present and Late are genuine evidence and remain untouched. */
    public function reconcileRecord(AttendanceWindow $window, AttendanceRecord $record): bool
    {
        if ($record->outcome?->value !== 'absent' || $record->classSession->status === 'cancelled') {
            return false;
        }
        $leave = $this->applicable($record);
        if ($leave === null) {
            return false;
        }
        $before = $this->history->snapshot($record);
        $record->forceFill(['outcome' => 'excused', 'leave_request_id' => $leave->id,
            'verification_status' => 'pending', 'verified_at' => null, 'verified_by_user_id' => null,
            'version' => $record->version + 1])->save();
        $this->history->record($window, $record, null, 'attendance.leave_reconciled', $before,
            $this->history->snapshot($record), 'Committed approved leave reconciled.');

        return true;
    }

    public function reconcile(?int $leaveId = null): int
    {
        $changed = 0;
        $query = AttendanceWindow::whereNotNull('finalized_at')->orderBy('id');
        $query->chunkById(100, function ($windows) use (&$changed, $leaveId): void {
            foreach ($windows as $item) {
                $changed += DB::transaction(function () use ($item, $leaveId): int {
                    ClassSessionLock::acquire($item->class_session_id);
                    $window = AttendanceWindow::whereKey($item->id)->lockForUpdate()->firstOrFail();
                    $count = 0;
                    foreach ($window->records()->where('outcome', 'absent')->orderBy('id')->lockForUpdate()->get() as $record) {
                        if ($leaveId !== null && $this->applicable($record)?->id !== $leaveId) {
                            continue;
                        }
                        $count += (int) $this->reconcileRecord($window, $record);
                    }

                    return $count;
                }, 3);
            }
        });

        return $changed;
    }
}
