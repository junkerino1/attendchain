<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Http\Controllers;

use App\Models\AcademicGroup;
use App\Support\AcademicCode;
use Illuminate\Http\JsonResponse;

class AcademicGroupStudentsController extends Controller
{
    /** List the selected group's term memberships; unlinked profiles have no account name. */
    public function __invoke(AcademicGroup $group): JsonResponse
    {
        $group->load(['academicLevel.programme', 'academicTerm', 'cohort']);
        // Batch-load account names. Do not use Student::name, which falls back to student_number.
        $students = $group->students()->wherePivot('academic_term_id', $group->academic_term_id)
            ->with('user:id,name')->orderBy('students.student_number')->orderBy('students.id')
            ->get(['students.id', 'students.user_id', 'students.student_number'])
            ->map(fn ($student) => ['student_number' => $student->student_number, 'name' => $student->user?->name])->values();

        return response()->json(['message' => 'Academic group students retrieved successfully.',
            'academic_group_id' => $group->id, 'academic_group' => AcademicCode::forGroup($group),
            'term' => $group->academicTerm->code, 'intake_code' => $group->cohort->intake_code,
            'students' => $students, 'total_students' => $students->count()]);
    }
}
