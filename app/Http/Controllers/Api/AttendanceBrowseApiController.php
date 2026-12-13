<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\AttendanceBrowseRequest;
use App\Models\AttendanceRecord;
use App\Models\AttendanceWindow;
use App\Models\Course;
use App\Models\Student;
use App\Models\TeachingClass;
use App\Models\Tutor;
use App\Services\Attendance\AttendanceService;
use Illuminate\Http\JsonResponse;

/** Directories are derived from authorised sessions, including frozen historical membership. */
class AttendanceBrowseApiController extends Controller
{
    public function __invoke(AttendanceBrowseRequest $request, AttendanceService $attendance): JsonResponse
    {
        $filters = $request->validated();
        $search = $filters['search'] ?? '';
        unset($filters['search']);
        $sessions = $attendance->sessions($request->user(), $filters)->reorder();
        $sessionIds = (clone $sessions)->select('class_sessions.id');
        $classIds = (clone $sessions)->select('m2_class.id');
        $classes = TeachingClass::whereIn('classes.id', $classIds);
        // Keep the tutor selector stable while a tutor filter is applied.
        $allSessions = $attendance->sessions($request->user(), array_diff_key($filters, ['tutor_id' => true, 'class_id' => true, 'student_id' => true, 'course_id' => true]))->reorder();
        $tutors = Tutor::with('user')->where(fn ($q) => $q->whereIn('id', TeachingClass::whereIn('id', (clone $allSessions)->select('m2_class.id'))->select('tutor_id'))
            ->orWhereIn('id', AttendanceWindow::whereIn('class_session_id', (clone $allSessions)->select('class_sessions.id'))->select('assigned_tutor_id')))
            ->get()->map(fn ($t) => ['id' => $t->id, 'name' => $t->user?->name ?? $t->staff_number])->sortBy('name')->values();
        $kind = $filters['kind'];
        $query = match ($kind) {
            'students' => Student::with('user')->where(fn ($q) => $q
                ->whereIn('id', AttendanceRecord::whereIn('class_session_id', clone $sessionIds)->select('student_id'))
                ->orWhereHas('groupMemberships', fn ($m) => $m->whereHas('academicGroup', fn ($g) => $g
                    ->whereColumn('academic_groups.academic_term_id', 'student_group.academic_term_id')
                    ->whereHas('classes', fn ($c) => $c->whereIn('classes.id', clone $classIds)))))->orderBy('student_number'),
            'courses' => Course::whereIn('id', (clone $classes)->join('course_offerings', 'course_offerings.id', '=', 'classes.course_offering_id')->select('course_offerings.course_id'))->orderBy('code'),
            'classes' => $classes->with(['courseOffering.course', 'tutor.user'])->orderBy('class_code'),
            'tutors' => Tutor::with('user')->whereIn('id', $tutors->pluck('id'))->when(isset($filters['tutor_id']), fn ($q) => $q->whereKey($filters['tutor_id']))->orderBy('staff_number'),
        };
        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '\\%_').'%';
            $query->where(function ($q) use ($kind, $pattern) {
                if (in_array($kind, ['students', 'tutors'], true)) {
                    $q->where($kind === 'students' ? 'student_number' : 'staff_number', 'like', $pattern)->orWhereHas('user', fn ($u) => $u->where('name', 'like', $pattern));
                } elseif ($kind === 'courses') {
                    $q->where('code', 'like', $pattern)->orWhere('name', 'like', $pattern);
                } else {
                    $q->where('class_code', 'like', $pattern)->orWhereHas('courseOffering.course', fn ($c) => $c->where('code', 'like', $pattern)->orWhere('name', 'like', $pattern));
                }
            });
        }
        $page = $query->paginate($request->integer('per_page', 20));
        return response()->json(['items' => $page->getCollection()->map(fn ($row) => match ($kind) {
            'students' => ['id' => $row->id, 'name' => $row->name, 'code' => $row->student_number, 'description' => 'View courses and attendance'],
            'tutors' => ['id' => $row->id, 'name' => $row->user?->name ?? $row->staff_number, 'code' => $row->staff_number, 'description' => 'View supervised classes'],
            'courses' => ['id' => $row->id, 'name' => $row->name, 'code' => $row->code, 'description' => 'View student attendance'],
            'classes' => ['id' => $row->id, 'name' => $row->class_code, 'code' => $row->courseOffering->course->code,
                'description' => $row->courseOffering->course->name.' · '.($row->tutor?->user?->name ?? 'Unassigned tutor')],
        }), 'tutors' => $tutors, 'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]]);
    }
}
