<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Http\Controllers;

use App\Support\AcademicCode;

use App\Enums\UserRole;
use App\Models\AcademicTerm;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentGroupController extends Controller
{
    /** Resolve a student number to its group in the requested or latest assigned term. */
    public function __invoke(Request $request): JsonResponse
    {
        $input = $request->validate([
            'role' => ['required', 'in:student'],
            'id_number' => ['required', 'string', 'max:30'],
            'term' => ['sometimes', 'required', 'string', 'max:30', 'exists:academic_terms,code'],
        ]);
        $user = $request->user();
        $admin = $user->role === UserRole::Admin;
        abort_unless($admin || ($user->role === UserRole::Student
            && $user->student?->student_number === $input['id_number']),
            403, 'You can only look up your own student academic group.');
        $student = Student::where('student_number', $input['id_number'])->first();
        abort_unless($student, 404, 'Student not found.');

        $memberships = $student->groupMemberships()->with('academicGroup.academicLevel.programme');
        if (isset($input['term'])) {
            $memberships->whereHas('academicTerm', fn ($terms) => $terms->where('code', $input['term']));
        } else {
            // Sort by the term calendar, rather than assuming term codes sort chronologically.
            $memberships->orderByDesc(AcademicTerm::select('start_date')
                ->whereColumn('academic_terms.id', 'student_group.academic_term_id')->limit(1));
        }
        $membership = $memberships->orderByDesc('id')->first();
        abort_unless($membership, 404, 'No academic group is assigned to this student for the selected term.');
        $group = $membership->academicGroup;
        $level = $group->academicLevel;

        return response()->json([
            'message' => 'Academic group retrieved successfully.',
            'academic_group' => AcademicCode::groupForLevel($level, $group->group_number),
        ]);
    }
}
