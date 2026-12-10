<?php

/** Author: LIM SHEREEN (2509846) | Single additive, read-only M3 integration endpoint. */

namespace App\Http\Controllers;

use App\Http\Requests\Leave\ApprovedStudentLeaveRequest;
use App\Models\AcademicTerm;
use App\Models\ClassSession;
use App\Models\LeaveRequest;
use App\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

class ApprovedStudentLeaveController extends Controller
{
    public function index(ApprovedStudentLeaveRequest $request, Student $student): JsonResponse
    {
        $filters = $request->validated();
        $term = (int) $filters['academic_term_id'];
        $calendar = AcademicTerm::findOrFail($term);
        $query = LeaveRequest::query()->where('student_id', $student->id)->where('status', 'approved')
            ->whereDate('start_date', '<=', $calendar->end_date->toDateString())->whereDate('end_date', '>=', $calendar->start_date->toDateString())
            ->where(fn ($q) => $q->whereNull('academic_term_id')->orWhere('academic_term_id', $term))
            ->where(fn ($q) => $q->whereNull('course_offering_id')
                ->orWhereHas('courseOffering', fn ($offering) => $offering->where('academic_term_id', $term)))
            ->where(fn ($q) => $q->whereNull('class_session_id')
                ->orWhereHas('classSession.timetableSlot.class.courseOffering', fn ($offering) => $offering->where('academic_term_id', $term)));
        if ($request->attributes->get('attendchain_internal_service') !== true) {
            $user = $request->user();
            $role = $user->getRawOriginal('role');
            if (in_array($role, ['faculty_admin', 'admin'], true)) {
                $faculty = $user->admin?->faculty_id;
                abort_unless($faculty !== null && $student->cohort?->programme?->faculty_id === $faculty, 403);
            }
            if ($role === 'tutor') {
                $tutor = $user->tutor;
                abort_unless($tutor !== null && $student->academicGroups()->where('academic_groups.academic_term_id', $term)
                    ->whereHas('classes', fn ($q) => $q->where('tutor_id', $tutor->id))->exists(), 403);
                $offerings = $tutor->classes()->whereHas('courseOffering', fn ($q) => $q->where('academic_term_id', $term))
                    ->pluck('course_offering_id');
                $query->where(fn ($q) => $q->whereNull('course_offering_id')->orWhereIn('course_offering_id', $offerings))
                    ->where(fn ($q) => $q->whereNull('class_session_id')
                        ->orWhereHas('classSession.timetableSlot.class', fn ($class) => $class->where('tutor_id', $tutor->id)));
            }
        }
        $offeringId = $filters['course_offering_id'] ?? null;
        if (isset($filters['class_session_id'])) {
            $session = ClassSession::with('timetableSlot.class')->findOrFail($filters['class_session_id']);
            $offeringId = $session->timetableSlot->class->course_offering_id;
            $query->where(fn ($q) => $q->whereNull('class_session_id')->orWhere('class_session_id', $session->id));
            $date = substr((string) $session->getRawOriginal('session_date'), 0, 10);
            $query->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date);
        }
        if ($offeringId !== null) {
            $query->where(fn ($q) => $q->whereNull('course_offering_id')->orWhere('course_offering_id', $offeringId));
        }
        if (isset($filters['date_from'])) {
            $query->whereDate('end_date', '>=', $filters['date_from']);
        }
        if (isset($filters['date_to'])) {
            $query->whereDate('start_date', '<=', $filters['date_to']);
        }
        $limit = (int) ($filters['per_page'] ?? 100);
        $items = $query->where('id', '>', (int) ($filters['after_id'] ?? 0))->orderBy('id')->limit($limit + 1)
            ->get(['id', 'student_id', 'academic_term_id', 'course_offering_id', 'class_session_id', 'status', 'start_date', 'end_date']);
        $more = $items->count() > $limit;
        $items = $items->take($limit);
        $rows = $items->map(fn ($leave) => [
            'id' => $leave->id, 'student_id' => $leave->student_id,
            'academic_term_id' => $leave->academic_term_id, 'course_offering_id' => $leave->course_offering_id,
            'class_session_id' => $leave->class_session_id, 'status' => $leave->status,
            'start_date' => $leave->start_date->toDateString(), 'end_date' => $leave->end_date->toDateString(),
        ])->values()->all();

        return response()->json(['status' => 200, 'success' => true, 'message' => 'Approved leave retrieved.',
            'data' => ['student_id' => $student->id, 'academic_term_id' => $term, 'requests' => $rows,
                'next_after_id' => $more ? $items->last()->id : null],
            'meta' => ['timestamp' => CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s\Z'),
                'request_id' => $filters['request_id']]], 200, ['X-Request-Id' => $filters['request_id']]);
    }
}
