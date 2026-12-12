<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Services\Attendance;

use App\Contracts\Integration\AnalyticsPolicyGatewayInterface;
use App\Models\AcademicTerm;
use App\Models\AttendanceRecord;
use App\Models\AttendanceWindow;
use App\Models\CourseOffering;
use App\Models\Tutor;
use App\Models\User;
use App\Services\Integration\Gateways\CompositeAnalyticsPolicyGateway;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AttendanceReportingService
{
    public function __construct(
        private readonly AttendanceService $attendance,
        private readonly ?AnalyticsPolicyGatewayInterface $analyticsPolicyGateway = null
    ) {}

    public function records(?User $actor, bool $internal, array $filters): Builder
    {
        $query = AttendanceRecord::query()->with([
            'student.user', 'academicGroup.cohort.programme.faculty', 'classSession.timetableSlot.timetable',
            'classSession.timetableSlot.class.courseOffering.course', 'classSession.timetableSlot.venue', 'classSession.venue', 'window.assignedTutor.user',
            'window.records:id,attendance_window_id,outcome,verification_status',
        ]);
        if (! $internal) {
            abort_unless($actor !== null, 403);
            $role = $actor->getRawOriginal('role');
            if ($role === 'student') {
                abort_unless($actor->student !== null, 403);
                $query->where('student_id', $actor->student->id);
            } elseif ($role === 'parent') {
                $query->whereIn('student_id', $actor->children()->select('students.id'));
                if (isset($filters['student_id'])) {
                    abort_unless($actor->children()->whereKey($filters['student_id'])->exists(), 403);
                }
            } elseif ($role === 'tutor') {
                $query->whereHas('window', fn ($q) => $q->where('assigned_tutor_user_id', $actor->id)
                    ->orWhereHas('classSession.timetableSlot.class', fn ($c) => $c->where('tutor_id', $actor->tutor?->id ?? 0)));
            } elseif ($role === 'admin') {
                abort_unless($actor->admin?->faculty_id !== null, 403);
                // Frozen course ownership, not an email suffix or a null/unrestricted faculty.
                $query->where('academic_snapshot->course_faculty_id', $actor->admin->faculty_id);
            } else {
                abort(403);
            }
        }
        foreach (['academic_term_id', 'course_offering_id', 'faculty_id', 'class_id'] as $field) {
            if (isset($filters[$field])) {
                $query->where('academic_snapshot->'.$field, (int) $filters[$field]);
            }
        }
        if (isset($filters['tutor_id'])) {
            if (! $internal) {
                abort_unless($actor?->getRawOriginal('role') === 'admin'
                    && Tutor::query()->teachingInFaculty($actor->admin->faculty_id)->whereKey($filters['tutor_id'])->exists(),
                    403, 'Tutor is outside your reporting scope.');
            }
            $query->whereHas('classSession.timetableSlot.class', fn ($class) => $class->where('tutor_id', $filters['tutor_id']));
        }
        if (isset($filters['student_id'])) {
            if (! $internal && $actor?->getRawOriginal('role') === 'student') {
                abort_unless((int) $filters['student_id'] === (int) $actor->student?->id, 403);
            }
            $query->where('student_id', (int) $filters['student_id']);
        }
        if (isset($filters['course_id'])) {
            $query->whereIn('academic_snapshot->course_offering_id', CourseOffering::select('id')->where('course_id', $filters['course_id']));
        }
        foreach (['date_from' => '>=', 'date_to' => '<='] as $key => $operator) {
            if (isset($filters[$key])) {
                $query->whereHas('classSession', fn ($q) => $q->whereDate('session_date', $operator, $filters[$key]));
            }
        }
        if (isset($filters['search'])) {
            // Bound parameter; escape LIKE wildcards so search is literal rather than a scope expansion.
            $search = '%'.addcslashes($filters['search'], '\\%_').'%';
            $query->where(function ($q) use ($search) {
                $q->whereHas('student', fn ($s) => $s->where('student_number', 'like', $search))
                    ->orWhereHas('classSession.timetableSlot.class', fn ($s) => $s->where('class_code', 'like', $search))
                    ->orWhereHas('classSession.timetableSlot.class.courseOffering.course', fn ($s) => $s->where('code', 'like', $search));
            });
        }
        if (isset($filters['outcome'])) {
            $filters['outcome'] === 'unresolved' ? $query->whereNull('outcome') : $query->where('outcome', $filters['outcome']);
        }
        if (isset($filters['verification_status'])) {
            $query->where('verification_status', $filters['verification_status']);
        }
        if (isset($filters['checked_in'])) {
            filter_var($filters['checked_in'], FILTER_VALIDATE_BOOLEAN)
                ? $query->whereNotNull('checked_in_at')
                : $query->whereNull('checked_in_at');
        }
        if (array_key_exists('flagged', $filters) && $filters['flagged'] !== null) {
            if (! $internal && ! in_array($actor?->getRawOriginal('role'), ['tutor', 'admin'], true)) {
                abort(403, 'You are not permitted to filter by attendance flags.');
            }
            $query->where('is_flagged', filter_var($filters['flagged'], FILTER_VALIDATE_BOOLEAN));
        }

        return $query;
    }

    /** All ordering columns are server-owned; an untrusted SQL identifier is never interpolated. */
    public function orderedRecords(?User $actor, bool $internal, array $filters): Builder
    {
        $query = $this->records($actor, $internal, $filters);
        $direction = ($filters['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        $column = match ($filters['sort'] ?? 'date') {
            'student' => 'student_id', 'outcome' => 'outcome', 'verification_status' => 'verification_status', default => null,
        };
        if ($column !== null) {
            $query->orderBy($column, $direction);
        } else {
            $query->orderBy(AttendanceWindow::select('scheduled_starts_at')->whereColumn('attendance_windows.id', 'attendance_records.attendance_window_id'), $direction);
        }

        return $query->orderBy('id', $direction);
    }

    public function reportable(AttendanceRecord $record): bool
    {
        $window = $record->window;

        return $record->classSession->status !== 'cancelled'
            && $record->classSession->timetableSlot->timetable->status === 'published'
            && $window->finalized_at !== null && $window->suspended_at === null
            && CarbonImmutable::now('UTC')->gte($window->scheduled_ends_at)
            && $window->records->isNotEmpty()
            && $window->records->every(fn ($item) => $item->outcome !== null && $item->verification_status->value === 'verified');
    }

    public function sessionDetail(AttendanceRecord $record): array
    {
        $class = $record->classSession->timetableSlot->class;

        return ['student_id' => (int) $record->student_id, 'session_id' => (int) $record->class_session_id,
            'course_code' => $class->courseOffering->course->code, 'course_name' => $class->courseOffering->course->name,
            'class_code' => $class->class_code, 'class_type' => $class->class_type,
            // Existing M5 frontend fields; academic status is distinct from attendance outcome.
            'session_date' => substr((string) $record->classSession->getRawOriginal('session_date'), 0, 10),
            'venue_code' => ($record->classSession->venue ?? $record->classSession->timetableSlot->venue)?->code,
            'status' => $record->classSession->status,
            'starts_at' => $record->window->scheduled_starts_at->toIso8601String(),
            'ends_at' => $record->window->scheduled_ends_at->toIso8601String(),
            'demonstration' => AttendanceSampleDataService::provenance($record->academic_snapshot),
            'attendance_status' => $record->outcome?->value ?? 'unresolved',
            'verification_status' => $record->verification_status->value,
            'checked_in_at' => $record->checked_in_at?->toIso8601String(), 'official_reportable' => $this->reportable($record)];
    }

    public function summary(?User $actor, bool $internal, array $filters): array
    {
        // Aggregate the complete authorised record set before applying the consumer's row limit.
        $records = $this->records($actor, $internal, array_diff_key($filters, array_flip(['outcome', 'verification_status'])))->orderBy('id')->get();
        if ($filters['official_only'] ?? false) {
            $records = $records->filter(fn ($record) => AttendanceSampleDataService::provenance($record->academic_snapshot) === null && $this->reportable($record));
        }
        $resolveOfferingId = static fn (AttendanceRecord $r): ?int => isset($r->academic_snapshot['course_offering_id'])
            ? (int) $r->academic_snapshot['course_offering_id']
            : ($r->classSession?->timetableSlot?->class?->course_offering_id !== null
                ? (int) $r->classSession->timetableSlot->class->course_offering_id
                : null);
        $resolveClassId = static fn (AttendanceRecord $r): ?int => isset($r->academic_snapshot['class_id'])
            ? (int) $r->academic_snapshot['class_id']
            : ($r->classSession?->timetableSlot?->class_id !== null
                ? (int) $r->classSession->timetableSlot->class_id
                : null);
        $offerings = CourseOffering::with(['course', 'academicTerm'])
            ->whereIn('id', $records->map($resolveOfferingId)->filter()->unique()->values())->get()->keyBy('id');
        $sessions = $this->visibleSessions($actor, $internal, $filters)->with('timetableSlot')->get();
        $windowIds = AttendanceWindow::whereIn('class_session_id', $sessions->modelKeys())->pluck('class_session_id')->all();
        $unrecordedSessions = $sessions->reject(fn ($session) => in_array($session->id, $windowIds, true));
        $rows = $records->groupBy(fn ($r) => $r->student_id.':'.($resolveClassId($r) ?? 0).':'.$r->academic_group_id)
            ->map(function ($items) use ($offerings, $sessions, $unrecordedSessions, $filters, $resolveOfferingId, $resolveClassId) {
                $first = $items->first();
                $snapshot = is_array($first->academic_snapshot) ? $first->academic_snapshot : [];
                $offeringId = $resolveOfferingId($first);
                $classId = $resolveClassId($first);
                $group = $first->academicGroup;
                $programme = $group?->cohort?->programme;
                $class = $first->classSession?->timetableSlot?->class;
                $offering = ($offeringId !== null ? $offerings->get($offeringId) : null) ?? $class?->courseOffering;
                $eligible = $items->filter(fn ($r) => $this->reportable($r));
                $counts = array_fill_keys(['present', 'late', 'absent', 'excused'], 0);
                foreach ($eligible as $record) {
                    $counts[$record->outcome->value]++;
                }
                $total = $counts['present'] + $counts['late'] + $counts['absent'];
                $groupNumber = $snapshot['group_number'] ?? $group?->group_number;

                return [
                    'student_id' => (int) $first->student_id, 'student_user_id' => $first->student->user_id,
                    'student_number' => $first->student->student_number, 'student_name' => $first->student->name,
                    'student_email' => $first->student->user?->email, 'academic_term_id' => $snapshot['academic_term_id'] ?? $offering?->academic_term_id ?? $group?->academic_term_id,
                    'academic_term_code' => $offering?->academicTerm?->code, 'faculty_id' => $snapshot['faculty_id'] ?? $first->faculty_id ?? $programme?->faculty_id,
                    'faculty_code' => $programme?->faculty?->code, 'programme_code' => $programme?->code,
                    'academic_group_id' => $first->academic_group_id,
                    'academic_group_label' => ($group?->cohort?->intake_code ?? '').'-G'.($groupNumber ?? ''),
                    'course_offering_id' => $offering?->id ?? $offeringId, 'offering_code' => $offering?->offering_code,
                    'course_id' => $offering?->course_id, 'course_code' => $offering?->course?->code, 'course_name' => $offering?->course?->name,
                    'class_id' => $classId, 'class_code' => $class?->class_code, 'class_type' => $class?->class_type,
                    'teacher_name' => $first->window->assignedTutor?->name ?? 'Unassigned',
                    'total_scheduled_sessions' => $classId !== null ? $sessions->filter(fn ($s) => (int) $s->timetableSlot->class_id === $classId)->count() : 0,
                    'unrecorded_sessions' => $classId !== null ? $unrecordedSessions->filter(fn ($s) => (int) $s->timetableSlot->class_id === $classId)->count() : 0,
                    'completed_sessions' => $items->filter(fn ($r) => CarbonImmutable::now('UTC')->gte($r->window->scheduled_ends_at) && $r->classSession->status !== 'cancelled')->count(),
                    'demonstration_records' => $items->filter(fn ($r) => AttendanceSampleDataService::provenance($r->academic_snapshot) !== null)->count(),
                    'total_sessions' => $total, 'present_count' => $counts['present'], 'late_count' => $counts['late'],
                    'absent_count' => $counts['absent'], 'excused_count' => $counts['excused'],
                    'punctuality_percentage' => ($counts['present'] + $counts['late']) > 0 ? round($counts['present'] / ($counts['present'] + $counts['late']) * 100, 2) : null,
                    'low_attendance' => $total > 0 && ($counts['present'] + $counts['late']) / $total * 100 < (float) ($filters['threshold'] ?? 80),
                    'attendance_percentage' => $total > 0 ? round(($counts['present'] + $counts['late']) / $total * 100, 2) : null,
                    'pending_verification_sessions' => $items->filter(fn ($r) => ! $this->reportable($r) && $r->classSession->status !== 'cancelled')->count(),
                    'reportable_sessions' => $total,
                ];
            })->values();
        $recent = $records->sortByDesc(fn ($record) => $record->window->scheduled_starts_at->getTimestamp())
            ->map(fn ($record) => $this->sessionDetail($record))->values();
        $unrecorded = $unrecordedSessions->count();
        $limit = (int) ($filters['limit'] ?? 100);

        $page = (int) ($filters['page'] ?? 1);

        return ['source' => 'module2_api', 'records' => $rows->forPage($page, $limit)->values()->all(), 'recent_sessions' => $recent->take($limit)->all(),
            'diagnostics' => ['unrecorded_sessions' => $unrecorded, 'unrecorded_scope' => 'authorised non-cancelled published academic sessions without a frozen roster',
                'pending_verification_sessions' => $records->filter(fn ($r) => ! $this->reportable($r) && $r->classSession->status !== 'cancelled')->pluck('class_session_id')->unique()->count(),
                'reportable_sessions' => $records->filter(fn ($r) => $this->reportable($r))->pluck('class_session_id')->unique()->count()],
            'pagination' => ['limit' => $limit, 'current_page' => $page, 'last_page' => max(1, (int) ceil($rows->count() / $limit)), 'total_groups' => $rows->count(), 'truncated' => $rows->count() > $limit]];
    }

    /** Complete student-only aggregation, independent of history pagination and consumer row limits. */
    public function studentOverview(User $actor, array $filters): array
    {
        $scope = $this->overviewScope($actor, $filters);
        $termId = $scope[4]?->id;
        $gateway = $this->analyticsPolicyGateway ?? new CompositeAnalyticsPolicyGateway(
            app(AttendancePolicyHttpProxy::class));
        $policy = $gateway->getEffectivePolicy($termId);
        $minimum = $policy['min_attendance_percentage'] ?? null;
        abort_unless(is_numeric($minimum) && is_finite((float) $minimum) && $minimum >= 0 && $minimum <= 100
            && (($policy['academic_term_id'] ?? null) === null || (int) $policy['academic_term_id'] === $termId),
            503, 'Attendance information is temporarily unavailable.');
        Log::info('M2 policy source resolved.', ['source' => $gateway->sourceName(), 'academic_term_id' => $termId]);

        return DB::transaction(function () use ($actor, $filters, $termId, $minimum): array {
            $scope = $this->overviewScope($actor, $filters);
            abort_unless($scope[4]?->id === $termId, 409, 'Attendance information changed. Please refresh.');

            return $this->studentOverviewProtected($actor, $scope, (float) $minimum);
        });
    }

    private function overviewScope(User $actor, array $filters): array
    {
        abort_unless($actor->getRawOriginal('role') === 'student' && $actor->student !== null, 403);
        // This endpoint admits only academic scope; never let row/outcome filters redefine official totals.
        $filters = array_intersect_key($filters, array_flip(['academic_term_id', 'student_id']));
        $visible = $this->attendance->sessions($actor, [])->get();
        $termIds = $visible->map(fn ($s) => $s->timetableSlot->timetable->academic_term_id)->unique();
        $terms = AcademicTerm::whereIn('id', $termIds)->orderByDesc('start_date')->get();
        $today = CarbonImmutable::now('Asia/Kuala_Lumpur')->toDateString();
        $term = isset($filters['academic_term_id']) ? $terms->firstWhere('id', (int) $filters['academic_term_id'])
            : ($terms->first(fn ($t) => $t->start_date->toDateString() <= $today && $t->end_date->toDateString() >= $today) ?? $terms->first());
        abort_if(isset($filters['academic_term_id']) && ! $term, 403, 'Academic term is outside your attendance scope.');

        return [$filters, $visible, $terms, $today, $term];
    }

    private function studentOverviewProtected(User $actor, array $scope, float $threshold): array
    {
        [$filters, $visible, $terms, $today, $term] = $scope;
        $metrics = static function ($items) use ($threshold) {
            $counts = ['present' => 0, 'late' => 0, 'absent' => 0, 'excused' => 0];
            foreach ($items as $r) {
                $counts[$r->outcome->value]++;
            }
            $n = $counts['present'] + $counts['late'] + $counts['absent'];
            $attended = $counts['present'] + $counts['late'];
            $checkins = $counts['present'] + $counts['late'];

            return $counts + ['total_sessions' => $n, 'attendance_percentage' => $n ? round($attended / $n * 100, 2) : null,
                'punctuality_percentage' => $checkins ? round($counts['present'] / $checkins * 100, 2) : null, 'threshold' => $threshold, 'meets_requirement' => $n ? ($attended / $n * 100 >= $threshold) : null];
        };
        $records = $term ? $this->records($actor, false, ['academic_term_id' => $term->id] + array_intersect_key($filters, ['student_id' => true]))->get()->unique('class_session_id') : collect();
        $eligible = $records->filter(fn ($r) => $this->reportable($r));
        $subjects = collect();
        foreach ($visible->filter(fn ($s) => $term && $s->timetableSlot->timetable->academic_term_id === $term->id) as $session) {
            $course = $session->timetableSlot->class->courseOffering->course;
            $subjects->put($course->id, ['course_id' => $course->id, 'course_code' => $course->code, 'course_name' => $course->name]);
        }
        // Preserve recorded historical subjects even if source assignment later changes.
        foreach ($records as $r) {
            $course = $r->classSession->timetableSlot->class->courseOffering->course;
            $subjects->put($course->id, ['course_id' => $course->id, 'course_code' => $course->code, 'course_name' => $course->name]);
        }
        $subjectRows = $subjects->map(fn ($c) => $c + $metrics($eligible->filter(fn ($r) => $r->classSession->timetableSlot->class->courseOffering->course_id === $c['course_id'])))->values();
        $weekly = [];
        if ($term) {
            $weeks = (int) floor($term->start_date->diffInDays($term->end_date) / 7) + 1;
            for ($week = 1; $week <= $weeks; $week++) {
                $from = $term->start_date->copy()->addDays(($week - 1) * 7);
                $to = $from->copy()->addDays(6)->min($term->end_date);
                $items = $eligible->filter(fn ($r) => substr($r->classSession->getRawOriginal('session_date'), 0, 10) >= $from->toDateString() && substr($r->classSession->getRawOriginal('session_date'), 0, 10) <= $to->toDateString());
                $weekly[] = ['week' => $week, 'from' => $from->toDateString(), 'to' => $to->toDateString()] + $metrics($items);
            }
        }

        return ['overall' => $metrics($eligible), 'subjects' => $subjectRows, 'weekly' => $weekly,
            'pending_sessions' => $records->filter(fn ($r) => ! $this->reportable($r) && $r->classSession->status !== 'cancelled')->count(),
            'selected_term_id' => $term?->id, 'terms' => $terms->map(fn ($t) => ['id' => $t->id, 'code' => $t->code, 'start_date' => $t->start_date->toDateString(), 'end_date' => $t->end_date->toDateString(),
                'current_week' => $today < $t->start_date->toDateString() ? 0 : (int) floor($t->start_date->diffInDays(CarbonImmutable::parse(min($today, $t->end_date->toDateString())), false) / 7) + 1]),
            'server_time' => CarbonImmutable::now('UTC')->toIso8601String()];
    }

    private function visibleSessions(?User $actor, bool $internal, array $filters): Builder
    {
        if (! $internal && $actor?->getRawOriginal('role') !== 'parent') {
            $query = $this->attendance->sessions($actor, $filters);
        } else {
            $query = $this->attendance->publishedSessions();
            if (! $internal) {
                $ids = $actor->children()->pluck('students.id');
                $query->where(function ($q) use ($ids) {
                    $q->whereIn('class_sessions.id', AttendanceRecord::select('class_session_id')->whereIn('student_id', $ids))
                        ->orWhereHas('timetableSlot.class.academicGroups.students', fn ($s) => $s->whereIn('students.id', $ids));
                });
            }
        }
        $query->where('class_sessions.status', '!=', 'cancelled');
        foreach (['academic_term_id' => 'academic_term_id', 'course_offering_id' => 'id', 'course_id' => 'course_id'] as $filter => $column) {
            if (isset($filters[$filter])) {
                $query->whereHas('timetableSlot.class.courseOffering', fn ($q) => $q->where($column, $filters[$filter]));
            }
        }
        if (isset($filters['tutor_id'])) {
            $query->whereHas('timetableSlot.class', fn ($class) => $class->where('tutor_id', $filters['tutor_id']));
        }
        if (isset($filters['class_id'])) {
            $query->whereHas('timetableSlot', fn ($q) => $q->where('class_id', $filters['class_id']));
        }
        if (isset($filters['faculty_id'])) {
            $query->whereHas('timetableSlot.class.courseOffering.course', fn ($q) => $q->where('faculty_id', $filters['faculty_id']));
        }
        if (isset($filters['student_id'])) {
            $query->where(function ($q) use ($filters) {
                $q->whereIn('class_sessions.id', AttendanceRecord::select('class_session_id')->where('student_id', $filters['student_id']))
                    ->orWhere(function ($live) use ($filters) {
                        $live->whereNotIn('class_sessions.id', AttendanceWindow::select('class_session_id'))
                            ->whereHas('timetableSlot.class.academicGroups.students', fn ($s) => $s->whereKey($filters['student_id']));
                    });
            });
        }
        foreach (['date_from' => '>=', 'date_to' => '<='] as $key => $operator) {
            if (isset($filters[$key])) {
                $query->whereDate('class_sessions.session_date', $operator, $filters[$key]);
            }
        }

        return $query;
    }
}
