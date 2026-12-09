<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Http\Controllers;

use App\Support\AcademicCode;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Tutor;
use App\Models\TeachingClass;
use App\Services\Timetable\CourseStaffAssignment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class CourseStaffController extends Controller
{
    /** Show actual class assignments for a course and term, independently of eligibility. */
    public function courseTutors(Request $request): JsonResponse
    {
        return $this->run(function () use ($request): array {
            $input = $request->validate([
                'code' => ['required', 'string', 'max:30', 'exists:courses,code'],
                'term' => ['required', 'string', 'max:30', 'exists:academic_terms,code'],
            ]);
            $course = Course::where('code', $input['code'])->firstOrFail();
            $offerings = $course->courseOfferings()
                ->whereHas('academicTerm', fn ($term) => $term->where('code', $input['term']))
                ->with(['classes' => fn ($classes) => $classes->orderBy('class_code'),
                    'classes.tutor.user:id,name', 'classes.academicGroups.academicLevel.programme'])
                ->orderBy('offering_code')->get();

            return [
                'message' => 'Course tutor assignments retrieved successfully.',
                'course' => ['code' => $course->code, 'name' => $course->name],
                'term' => $input['term'],
                // Keep offerings separate: a course can have multiple offerings in the same term.
                'offerings' => $offerings->map(function (CourseOffering $offering): array {
                    $staff = fn ($classes) => $classes->pluck('tutor')->filter()->unique('id')
                        ->sortBy('staff_number')->map(fn (Tutor $tutor) => [
                            'tutor_number' => $tutor->staff_number, 'name' => $tutor->name,
                        ])->values();

                    return [
                        'offering_code' => $offering->offering_code,
                        'lecturers' => $staff($offering->classes->where('class_type', 'lecture')),
                        'tutors' => $staff($offering->classes->whereIn('class_type', ['tutorial', 'practical'])),
                        // Include every class, even when its tutor has not been assigned yet.
                        'classes' => $offering->classes->map(fn (TeachingClass $class) => [
                            'class_id' => $class->id,
                            'class_code' => $class->class_code,
                            'class_type' => $class->class_type,
                            'tutor_number' => $class->tutor?->staff_number,
                            'tutor_name' => $class->tutor?->name,
                            'academic_groups' => $class->academicGroups->map(function ($group): string {
                                $level = $group->academicLevel;
                                return AcademicCode::groupForLevel($level, $group->group_number);
                            })->unique()->sort()->values(),
                        ])->values(),
                    ];
                })->values(),
            ];
        });
    }

    /** Reverse lookup of term-independent eligibility, optionally limited to a course code. */
    public function listCourseEligibility(Request $request): JsonResponse
    {
        return $this->run(function () use ($request): array {
            $input = $request->validate([
                'course' => ['sometimes', 'required', 'string', 'max:30', 'exists:courses,code'],
            ]);

            // Load names with tutors in batches to avoid one account query per tutor.
            $query = Course::with(['eligibletutors' => fn ($tutors) => $tutors
                ->orderBy('staff_number')->with('user:id,name')])->orderBy('code');
            if (isset($input['course'])) {
                $query->where('code', $input['course']);
            }

            return [
                'message' => 'Course eligibility retrieved successfully.',
                'courses' => $query->get()->map(fn (Course $course) => [
                    'code' => $course->code,
                    'name' => $course->name,
                    // Courses without eligibility remain visible with an empty tutor list.
                    'eligible_tutors' => $course->eligibletutors->map(fn (Tutor $tutor) => [
                        'tutor_number' => $tutor->staff_number,
                        'name' => $tutor->name,
                    ])->values(),
                ]),
            ];
        });
    }

    /** List the courses a tutor is eligible to teach across all terms. */
    public function listEligibility(Request $request): JsonResponse
    {
        return $this->run(function () use ($request): array {
            $input = $request->validate([
                'tutor' => ['sometimes', 'required', 'string', 'max:30', 'exists:tutors,staff_number'],
            ]);
            $query = Tutor::with(['user:id,name', 'eligibleCourses' => fn ($courses) => $courses->orderBy('courses.code')])
                ->orderBy('staff_number');
            if (isset($input['tutor'])) {
                $query->where('staff_number', $input['tutor']);
            }

            return [
                'message' => 'Tutor eligibility retrieved successfully.',
                'tutors' => $query->get()->map(fn (Tutor $tutor) => $this->eligibilityResponse($tutor)),
            ];
        });
    }

    /** Append course codes to a tutor's eligibility, without removing existing courses. */
    public function storeEligibility(Request $request): JsonResponse
    {
        return $this->run(function () use ($request): array {
            $input = $request->validate([
                'tutor_number' => ['required', 'string', 'max:30', 'exists:tutors,staff_number'],
                'eligible_courses' => ['required', 'array', 'list', 'min:1'],
                'eligible_courses.*' => ['required', 'string', 'max:30', 'exists:courses,code'],
            ]);

            return DB::transaction(function () use ($input): array {
                // Serialize updates to this tutor and preserve existing term-independent links.
                $tutor = Tutor::where('staff_number', $input['tutor_number'])->lockForUpdate()->firstOrFail();
                $courseIds = Course::whereIn('code', $input['eligible_courses'])->pluck('id')->all();
                $tutor->eligibleCourses()->syncWithoutDetaching($courseIds);

                return ['message' => 'Tutor eligibility updated successfully.',
                    'tutor' => $this->eligibilityResponse($tutor->load(['user:id,name',
                        'eligibleCourses' => fn ($courses) => $courses->orderBy('courses.code')]))];
            });
        });
    }

    /** Keep eligibility responses consistent and exclude pivot and account metadata. */
    private function eligibilityResponse(Tutor $tutor): array
    {
        return [
            'tutor_number' => $tutor->staff_number,
            'name' => $tutor->name,
            'eligible_courses' => $tutor->eligibleCourses->map(fn (Course $course) => [
                'code' => $course->code,
                'name' => $course->name,
            ])->values(),
        ];
    }

    /** Assign a lecturer and distribute tutor groups for the offering identified by its code. */
    public function assignByOfferingCode(Request $request, CourseStaffAssignment $staff): JsonResponse
    {
        return $this->run(function () use ($request, $staff): array {
            $input = $request->validate([
                'offering_code' => ['required', 'string', 'exists:course_offerings,offering_code'],
                'lecturer' => ['present', 'nullable', 'string', 'exists:tutors,staff_number'],
                'tutors' => ['present', 'array', 'list'],
                'tutors.*' => ['required', 'string', 'distinct', 'exists:tutors,staff_number'],
            ]);
            $offering = CourseOffering::where('offering_code', $input['offering_code'])->firstOrFail();
            $lecturer = isset($input['lecturer']) ? Tutor::where('staff_number', $input['lecturer'])->sole()->id : null;
            $tutorIds = array_map(fn ($number) => Tutor::where('staff_number', $number)->sole()->id, $input['tutors']);

            return $this->assignmentResponse($staff->assign($offering, $lecturer, $tutorIds));
        });
    }

    /** Assign a tutor to one group’s tutorial and practical sections. */
    public function assignClass(Request $request, CourseStaffAssignment $staff): JsonResponse
    {
        return $this->run(function () use ($request, $staff): array {
            $input = $request->validate([
                'class_id' => ['required', 'integer', 'exists:classes,id'],
                'tutor_number' => ['required', 'string', 'exists:tutors,staff_number'],
                'tutor_id' => ['prohibited'],
            ]);

            return [
                'class_id' => (int) $input['class_id'],
                'tutor_number' => $input['tutor_number'],
                'updated_class_ids' => $staff->assignClassTutor(TeachingClass::findOrFail($input['class_id']), Tutor::where('staff_number', $input['tutor_number'])->sole()->id),
            ];
        });
    }

    /** Format the offering and its class assignments for the API response. */
    private function assignmentResponse(CourseOffering $assigned): array
    {
        return [
            'offering_id' => $assigned->id,
            'offering_code' => $assigned->offering_code,
            'assignments' => $assigned->classes->map(fn ($class) => [
                'class_id' => $class->id,
                'class_code' => $class->class_code,
                'type' => $class->class_type,
                'tutor_id' => $class->tutor_id,
                'tutor_number' => $class->tutor?->staff_number,
                'tutor_name' => $class->tutor?->name,
                'group_ids' => $class->academicGroups->modelKeys(),
            ])->values(),
        ];
    }

    /** Execute the action and format its JSON response. */
    private function run(callable $action): JsonResponse
    {
        // The API route middleware authenticates the account and checks the admin role.

        try {
            $data = $action();
        } catch (ValidationException $exception) {

            return response()->json(['status' => 'invalid_input', 'errors' => $exception->errors()], 422);
        } catch (HttpExceptionInterface $exception) {

            return response()->json(['status' => 'rejected', 'message' => $exception->getMessage()], $exception->getStatusCode());
        }

        return response()->json(['status' => 'success'] + $data);
    }
}
