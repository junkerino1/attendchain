<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Http\Controllers;

use App\Support\AcademicCode;

use App\Models\AcademicGroup;
use App\Models\AcademicLevel;
use App\Models\AcademicTerm;
use App\Models\Course;
use App\Models\Faculty;
use App\Models\Programme;
use App\Models\Student;
use App\Models\StudentGroup;
use App\Models\TimetableSlot;
use App\Services\Notifications\NotificationDispatchService;
use App\Services\Timetable\CourseOfferingSetup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Throwable;

class AcademicSetupController extends Controller
{
    /** Read programme structure and counts without exposing student account details. */
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'faculty' => ['sometimes', 'required', 'string', 'max:20', 'exists:faculties,code'],
        ]);

        // Eager-load the hierarchy so listing more groups does not issue queries per group.
        $query = Programme::with([
            'faculty:id,code,name',
            'cohorts' => fn ($cohorts) => $cohorts->withCount('students')->orderBy('intake_code')->orderBy('id'),
            'academicLevels' => fn ($levels) => $levels->orderBy('year_number')->orderBy('semester_number'),
            'academicLevels.courses' => fn ($courses) => $courses->orderBy('courses.code'),
            'academicLevels.academicGroups' => fn ($groups) => $groups->withCount('groupMemberships')
                ->orderBy('academic_term_id')->orderBy('cohort_id')->orderBy('group_number'),
            'academicLevels.academicGroups.cohort',
            'academicLevels.academicGroups.academicTerm',
            'academicLevels.courseOfferings' => fn ($offerings) => $offerings->orderBy('offering_code'),
            'academicLevels.courseOfferings.course',
            'academicLevels.courseOfferings.academicTerm',
        ])->orderBy('code');
        if (isset($input['faculty'])) {
            $query->whereHas('faculty', fn ($faculty) => $faculty->where('code', $input['faculty']));
        }

        $programmes = $query->get()->map(fn (Programme $programme) => [
            'id' => $programme->id,
            'code' => $programme->code,
            'name' => $programme->name,
            'faculty' => ['code' => $programme->faculty->code, 'name' => $programme->faculty->name],
            'cohorts' => $programme->cohorts->map(fn ($cohort) => [
                'id' => $cohort->id, 'intake_code' => $cohort->intake_code, 'total_students' => $cohort->students_count,
            ])->values(),
            'academic_levels' => $programme->academicLevels->map(fn (AcademicLevel $level) => [
                'id' => $level->id,
                'academic_level' => AcademicCode::level($programme->code, $level->year_number, $level->semester_number),
                'year' => $level->year_number, 'semester' => $level->semester_number,
                'courses' => $level->courses->map(fn (Course $course) => [
                    'code' => $course->code, 'name' => $course->name, 'requirement_type' => $course->pivot->requirement_type,
                ])->values(),
                'academic_groups' => $level->academicGroups->map(fn (AcademicGroup $group) => [
                    'id' => $group->id,
                    'academic_group' => AcademicCode::group($programme->code, $level->year_number, $level->semester_number, $group->group_number),
                    'cohort_id' => $group->cohort_id, 'intake_code' => $group->cohort->intake_code,
                    'group_number' => $group->group_number,
                    'term' => $group->academicTerm->code,
                    'start_date' => $group->academicTerm->start_date->toDateString(),
                    'end_date' => $group->academicTerm->end_date->toDateString(),
                    'total_students' => $group->group_memberships_count,
                ])->values(),
                'course_offerings' => $level->courseOfferings->map(fn ($offering) => [
                    'offering_code' => $offering->offering_code,
                    'course_code' => $offering->course->code, 'course_name' => $offering->course->name,
                    'term' => $offering->academicTerm->code,
                ])->values(),
            ])->values(),
        ])->values();

        return response()->json(['message' => 'Programmes retrieved successfully.', 'programmes' => $programmes]);
    }

    /** Create only the programme catalogue entry; academic levels are configured separately. */
    public function programme(Request $request): JsonResponse
    {
        $input = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z][A-Z0-9]*$/', 'unique:programmes,code'],
            'name' => ['required', 'string', 'max:255'],
            'faculty_code' => ['required', 'string', 'exists:faculties,code'],
        ]);

        $data = DB::transaction(function () use ($input): array {
            $programme = Programme::create(['code' => $input['code'], 'name' => $input['name'],
                'faculty_id' => Faculty::where('code', $input['faculty_code'])->firstOrFail()->id]);

            return [
                'programme' => ['code' => $programme->code, 'name' => $programme->name, 'faculty' => $input['faculty_code']],
            ];
        });

        return response()->json(['message' => 'Programme created successfully.'] + $data, 201);
    }

    /** Add an academic stage to an existing programme without changing other levels' courses. */
    public function academicLevel(Request $request, string $programmeCode): JsonResponse
    {
        $input = $request->validate([
            'year' => ['required', 'integer', 'between:1,10'],
            'semester' => ['required', 'integer', 'between:1,10'],
            'term' => ['required', 'string', 'max:30', 'exists:academic_terms,code'],
            'intake_code' => ['required', 'string', 'max:30'],
            'group_count' => ['required', 'integer', 'between:1,100'],
            'course_codes' => ['sometimes', 'array', 'list'],
            'course_codes.*' => ['required', 'string', 'max:30', 'distinct', 'exists:courses,code'],
        ]);

        $data = DB::transaction(function () use ($input, $programmeCode): array {
            $term = AcademicTerm::where('code', $input['term'])->lockForUpdate()->firstOrFail();
            // Serialize stage creation across terms so the programme/year/semester stays unique.
            $programme = Programme::with('faculty')->where('code', $programmeCode)->lockForUpdate()->first();
            abort_unless($programme, 404, 'Programme not found.');
            $courses = Course::whereIn('code', $input['course_codes'] ?? [])->orderBy('code')->get();
            $level = $programme->academicLevels()->firstOrCreate([
                'year_number' => $input['year'], 'semester_number' => $input['semester'],
            ]);

            if (! $level->wasRecentlyCreated) {
                // Omitted course_codes keeps the existing curriculum when adding another term/intake.
                if (! array_key_exists('course_codes', $input)) {
                    $courses = $level->courses()->wherePivot('requirement_type', 'compulsory')->orderBy('courses.code')->get();
                }
                // Curriculum is attached to the level, not the term. Reusing it cannot rewrite history.
                $current = $level->courses()->wherePivot('requirement_type', 'compulsory')->pluck('courses.code')->sort()->values()->all();
                $requested = $courses->pluck('code')->sort()->values()->all();
                abort_if($current !== $requested, 409,
                    'This academic level already exists with different compulsory courses. Its curriculum was not changed.');
            } else {
                foreach ($courses as $course) {
                    $level->academicLevelCourses()->create(['course_id' => $course->id, 'requirement_type' => 'compulsory']);
                }
            }

            // An existing intake is reused; a new intake creates a separate cohort under this programme.
            $cohort = $programme->cohorts()->firstOrCreate(['intake_code' => $input['intake_code']]);
            abort_if($level->academicGroups()->where('cohort_id', $cohort->id)->where('academic_term_id', $term->id)->exists(),
                409, 'Academic groups already exist for this level, intake and term. No groups were added or replaced.');
            $groups = [];
            foreach (range(1, $input['group_count']) as $number) {
                $group = AcademicGroup::create(['cohort_id' => $cohort->id, 'academic_level_id' => $level->id,
                    'academic_term_id' => $term->id, 'group_number' => $number]);
                $groups[] = ['id' => $group->id, 'academic_group' => AcademicCode::group($programme->code, (int) $input['year'], (int) $input['semester'], $number)];
            }

            return [
                'programme' => ['code' => $programme->code, 'name' => $programme->name, 'faculty' => $programme->faculty->code],
                'cohort' => ['id' => $cohort->id, 'intake_code' => $cohort->intake_code],
                'academic_level' => AcademicCode::level($programme->code, (int) $input['year'], (int) $input['semester']),
                'year' => (int) $input['year'], 'semester' => (int) $input['semester'],
                'term' => $term->code, 'academic_groups' => $groups, 'compulsory_courses' => $courses->pluck('code'),
            ];
        });

        return response()->json(['message' => 'Academic level and groups created successfully.'] + $data, 201);
    }

    /** Add a fully staffed term offering for an existing course, using selected groups. */
    public function offering(Request $request, CourseOfferingSetup $setup): JsonResponse
    {
        $input = $request->validate(['code' => ['required', 'string', 'exists:courses,code']]);
        $course = Course::where('code', $input['code'])->firstOrFail();
        $offering = $setup->create($course, $request->all());

        return response()->json(['message' => 'Course offering created successfully.',
            'course' => ['code' => $course->code, 'name' => $course->name],
            'offering' => $setup->response($offering)], 201);
    }

    /** Enrol new or existing student profiles in one term group and its compulsory classes. */
    public function students(Request $request, NotificationDispatchService $notifications): JsonResponse
    {
        $input = $request->validate([
            'academic_group_id' => ['required', 'integer', 'exists:academic_groups,id'],
            'student_numbers' => ['required', 'array', 'list', 'min:1', 'max:500'],
            'student_numbers.*' => ['required', 'string', 'max:30', 'distinct'],
        ]);

        [$data, $enrolledStudents, $group] = DB::transaction(function () use ($input): array {
            $group = AcademicGroup::with(['academicLevel.programme', 'academicTerm'])->findOrFail($input['academic_group_id']);
            AcademicTerm::whereKey($group->academic_term_id)->lockForUpdate()->firstOrFail();
            $numbers = $input['student_numbers'];
            $added = [];
            foreach ($numbers as $number) {
                $student = Student::where('student_number', $number)->lockForUpdate()->first();
                if ($student && $student->cohort_id !== $group->cohort_id) {
                    throw ValidationException::withMessages(['student_numbers' => "Student {$number} belongs to a different intake cohort."]);
                }
                $membership = $student?->groupMemberships()->where('academic_term_id', $group->academic_term_id)->first();
                if ($membership) {
                    abort_if($membership->academic_group_id !== $group->id, 409, "Student {$number} already belongs to another group in this term.");
                    continue;
                }
                $added[] = $number;
            }
            // A changed group size can invalidate venue capacity in an existing schedule.
            abort_if($added !== [] && TimetableSlot::whereHas('class.academicGroups', fn ($groups) => $groups->whereKey($group->id))->exists(),
                409, 'Students cannot be added while this group has scheduled timetable slots. Review the schedule first.');
            $enrolledStudents = [];
            foreach ($added as $number) {
                // Profiles may be provisioned before login accounts; this does not create a login.
                $student = Student::firstOrCreate(['student_number' => $number], ['cohort_id' => $group->cohort_id]);
                if ($student->cohort_id !== $group->cohort_id) {
                    throw ValidationException::withMessages(['student_numbers' => "Student {$number} belongs to a different intake cohort."]);
                }
                StudentGroup::create(['student_id' => $student->id, 'academic_group_id' => $group->id,
                    'academic_term_id' => $group->academic_term_id]);
                $enrolledStudents[] = $student;
            }
            $level = $group->academicLevel;

            return [[
                'academic_group' => AcademicCode::groupForLevel($level, $group->group_number),
                'term' => $group->academicTerm->code,
                'student_numbers' => $numbers,
                'added_count' => count($added),
                'total_students' => $group->groupMemberships()->count(),
            ], $enrolledStudents, $group];
        });

        // Module 5 (Chaw Chun Jia): Dispatch post-commit enrolment notifications to newly enrolled students and linked parents.
        if ($enrolledStudents !== [] && Schema::hasTable('notifications')) {
            $primaryOffering = null;
            $levelOfferings = $group->academicLevel
                ->courseOfferings()
                ->where('academic_term_id', $group->academic_term_id)
                ->with(['course', 'academicTerm'])
                ->get();
            if ($levelOfferings->count() === 1) {
                $primaryOffering = $levelOfferings->first();
            }

            foreach ($enrolledStudents as $enrolledStudent) {
                try {
                    $notifications->dispatchEnrollmentAlert(
                        student: $enrolledStudent,
                        courseOffering: $primaryOffering,
                        groupLabel: (string) $data['academic_group'],
                        academicTermId: (int) $group->academic_term_id,
                    );
                } catch (Throwable $exception) {
                    Log::warning('Module 5 enrolment alert dispatch skipped after student group assignment', [
                        'student_id' => $enrolledStudent->id,
                        'academic_group_id' => $group->id,
                        'error' => $exception->getMessage(),
                    ]);
                }
            }
        }

        return response()->json(['message' => 'Students assigned to academic group successfully.'] + $data);
    }
}
