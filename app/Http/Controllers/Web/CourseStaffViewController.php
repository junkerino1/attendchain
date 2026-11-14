<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AcademicTerm;
use App\Models\CourseOffering;
use App\Models\Teacher;
use App\Services\Timetable\CourseStaffAssignment;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class CourseStaffViewController extends Controller
{
    /** Load the selected term’s offerings, eligible teachers, and staffing status for the page. */
    public function __invoke(Request $request, CourseStaffAssignment $staff): View
    {
        $terms = AcademicTerm::orderByDesc('start_date')->orderBy('code')->get();
        $term = $terms->firstWhere('code', $request->query('term')) ?? $terms->first();
        $offerings = $term === null ? collect() : CourseOffering::where('academic_term_id', $term->id)
            ->with(['course.eligibleTeachers', 'classes.teacher', 'classes.academicGroups.academicLevel.programme'])
            ->orderBy('offering_code')->get();
        $issues = $offerings->mapWithKeys(fn ($offering) => [
            $offering->id => $staff->readinessIssue($offering, $offering->classes),
        ]);

        $teachers = $offerings->isEmpty() ? collect() : Teacher::orderBy('name')->orderBy('id')->get(['id', 'name', 'staff_number']);

        return view('timetable.staffing', compact('terms', 'term', 'offerings', 'issues', 'teachers'));
    }
}
