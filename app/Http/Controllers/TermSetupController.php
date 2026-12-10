<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Http\Controllers;

use App\Models\AcademicGroup;
use App\Models\AcademicLevel;
use App\Models\AcademicTerm;
use App\Models\CourseOffering;
use App\Models\Programme;
use App\Services\Timetable\CourseOfferingSetup;
use App\Services\Timetable\CourseStaffAssignment;
use App\Support\AcademicCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TermSetupController extends Controller
{
    /** Return the configured selector default; writes always require an explicit term. */
    public function current(): JsonResponse
    {
        return response()->json(['message' => 'Current term retrieved successfully.', 'current_term' => (string) config('academic.current_term')]);
    }

    /** Create groups for a reusable academic level, an intake and one explicit term. */
    public function groups(Request $request): JsonResponse
    {
        $input = $request->validate(['academic_level' => ['required', 'string', 'max:40'],
            'term' => ['required', 'string', 'exists:academic_terms,code'], 'intake_code' => ['required', 'string', 'max:30'],
            'group_count' => ['required', 'integer', 'between:1,100'], 'course_codes' => ['prohibited']]);
        $level = AcademicLevel::with('programme')->get()->first(fn ($level) => AcademicCode::forLevel($level) === $input['academic_level']);
        abort_unless($level, 404, 'Academic level not found. Create its programme structure first.');
        $data = DB::transaction(function () use ($level, $input) {
            $term = AcademicTerm::where('code', $input['term'])->lockForUpdate()->firstOrFail();
            $programme = Programme::whereKey($level->programme_id)->lockForUpdate()->firstOrFail();
            $cohort = $programme->cohorts()->firstOrCreate(['intake_code' => $input['intake_code']]);
            abort_if($level->academicGroups()->where('cohort_id', $cohort->id)->where('academic_term_id', $term->id)->exists(),
                409, 'Groups already exist for this academic level, intake and term.');
            // Offerings snapshot group membership. New groups require new offering preparation.
            abort_if($level->courseOfferings()->where('academic_term_id', $term->id)->exists(),
                409, 'Prepare all intake groups before creating offerings for this academic level and term.');
            $groups = [];
            for ($number = 1; $number <= $input['group_count']; $number++) {
                $group = AcademicGroup::create(['cohort_id' => $cohort->id, 'academic_level_id' => $level->id,
                    'academic_term_id' => $term->id, 'group_number' => $number]);
                $groups[] = ['id' => $group->id, 'academic_group' => AcademicCode::groupForLevel($level, $number)];
            }
            return ['academic_level' => $input['academic_level'], 'term' => $term->code,
                'cohort' => ['id' => $cohort->id, 'intake_code' => $cohort->intake_code], 'academic_groups' => $groups];
        });
        return response()->json(['message' => 'Term groups created successfully.'] + $data, 201);
    }

    /** Prepare offerings, course_offering_levels, classes, class_groups, and eligible staff for all levels in one term. */
    public function offering(Request $request, CourseOfferingSetup $setup, CourseStaffAssignment $staff): JsonResponse
    {
        $input = $request->validate([
            'term' => ['required', 'string', 'exists:academic_terms,code'],
            'code' => ['prohibited'],
            'academic_level' => ['prohibited'],
            'offering_code' => ['prohibited'],
            'lecturer' => ['prohibited'],
            'tutors' => ['prohibited'],
            'lecture_hours' => ['prohibited'],
            'tutorial_hours' => ['prohibited'],
            'practical_hours' => ['prohibited'],
        ]);
        $term = AcademicTerm::where('code', $input['term'])->firstOrFail();
        $offerings = $setup->prepareForTerm($term, $staff);

        return response()->json([
            'message' => $offerings !== [] ? 'Course offerings created successfully.' : 'Course offerings for this term already exist.',
            'term' => $term->code,
            'created_count' => count($offerings),
            'offerings' => $offerings,
        ], $offerings !== [] ? 201 : 200);
    }

    /** Return preparation data for the term screen, without mixing it into catalogue creation. */
    public function index(Request $request, CourseOfferingSetup $setup): JsonResponse
    {
        $input = $request->validate(['term' => ['required', 'string', 'exists:academic_terms,code'],
            'programme' => ['sometimes', 'required', 'string', 'exists:programmes,code']]);
        $groups = AcademicGroup::with(['academicLevel.programme', 'cohort'])->withCount('groupMemberships')
            ->whereHas('academicTerm', fn ($q) => $q->where('code', $input['term']));
        $offerings = CourseOffering::with('course')->whereHas('academicTerm', fn ($q) => $q->where('code', $input['term']));
        if (isset($input['programme'])) {
            $groups->whereHas('academicLevel.programme', fn ($q) => $q->where('code', $input['programme']));
            $offerings->whereHas('academicLevels.programme', fn ($q) => $q->where('code', $input['programme']));
        }
        return response()->json(['message' => 'Term setup retrieved successfully.', 'term' => $input['term'],
            'academic_groups' => $groups->orderBy('id')->get()->map(fn ($g) => ['id' => $g->id,
                'academic_group' => AcademicCode::forGroup($g), 'academic_level' => AcademicCode::forLevel($g->academicLevel),
                'intake_code' => $g->cohort->intake_code, 'total_students' => $g->group_memberships_count]),
            'offerings' => $offerings->orderBy('offering_code')->get()->map(fn ($o) => ['course_code' => $o->course->code] + $setup->response($o))]);
    }
}
