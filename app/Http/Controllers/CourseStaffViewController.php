<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AcademicTerm;
use App\Models\CourseOffering;
use App\Models\Tutor;
use App\Services\Timetable\CourseStaffAssignment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CourseStaffViewController extends Controller
{
    /** Load the selected term’s offerings, eligible tutors, and staffing status for the page. */
    public function view(Request $request, CourseStaffAssignment $staff): JsonResponse
    {
        $terms = AcademicTerm::orderByDesc('start_date')->orderBy('code')->get();
        $term = $terms->firstWhere('code', $request->query('term')) ?? $terms->first();
        $offerings = $term === null ? collect() : CourseOffering::where('academic_term_id', $term->id)
            ->with(['course.eligibletutors.user:id,name', 'classes.tutor.user:id,name', 'classes.academicGroups.academicLevel.programme'])
            ->orderBy('offering_code')->get();
        $issues = $offerings->mapWithKeys(fn ($offering) => [
            $offering->id => $staff->readinessIssue($offering, $offering->classes),
        ]);

        $tutors = $offerings->isEmpty() ? collect() : Tutor::with('user:id,name')->orderBy('id')->get(['id', 'user_id', 'staff_number'])->sortBy('name')->values();

        return response()->json(['message' => 'Course staffing retrieved successfully.'] + compact('terms', 'term', 'offerings', 'issues', 'tutors'));
    }
}
