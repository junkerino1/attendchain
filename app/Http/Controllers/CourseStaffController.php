<?php

namespace App\Http\Controllers;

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
    /** List the courses a tutor is eligible to teach across all terms. */
    public function listEligibility(Request $request): JsonResponse
    {
        return $this->run(function () use ($request): array {
            $input = $request->validate(['tutor_id' => ['required', 'integer', 'exists:tutors,id']]);
            $tutor = Tutor::findOrFail($input['tutor_id']);

            return [
                'tutor_id' => $tutor->id,
                'courses' => $tutor->eligibleCourses()->orderBy('code')->get(['courses.id', 'courses.code', 'courses.name'])
                    ->map(fn (Course $course) => ['course_id' => $course->id, 'code' => $course->code, 'name' => $course->name]),
            ];
        });
    }

    /** Grant a tutor eligibility to teach a course. */
    public function storeEligibility(Request $request): JsonResponse
    {
        return $this->run(function () use ($request): array {
            $input = $request->validate([
                'tutor_id' => ['required', 'integer', 'exists:tutors,id'],
                'course_id' => ['required', 'integer', 'exists:courses,id'],
            ]);

            return $this->saveEligibility(array_map('intval', $input));
        });
    }

    /** Record the tutor and course pair once and return its IDs. */
    private function saveEligibility(array $details): array
    {
        // The unique course/tutor pair makes repeated requests safe across terms.
        DB::table('course_tutor')->insertOrIgnore($details + ['created_at' => now(), 'updated_at' => now()]);

        return $details;
    }

    /** Assign a lecturer and distribute tutor groups for the offering identified by its code. */
    public function assignByOfferingCode(Request $request, CourseStaffAssignment $staff): JsonResponse
    {
        return $this->run(function () use ($request, $staff): array {
            $input = $request->validate([
                'offering_code' => ['required', 'string', 'exists:course_offerings,offering_code'],
                'lecturer' => ['nullable', 'integer', 'min:1'],
                'tutors' => ['present', 'array', 'list'],
                'tutors.*' => ['required', 'integer', 'min:1', 'distinct'],
            ]);
            $offering = CourseOffering::where('offering_code', $input['offering_code'])->firstOrFail();
            $lecturer = isset($input['lecturer']) ? (int) $input['lecturer'] : null;

            return $this->assignmentResponse($staff->assign($offering, $lecturer, array_map('intval', $input['tutors'])));
        });
    }

    /** Assign a tutor to one group’s tutorial and practical sections. */
    public function assignClass(Request $request, CourseStaffAssignment $staff): JsonResponse
    {
        return $this->run(function () use ($request, $staff): array {
            $input = $request->validate([
                'class_id' => ['required', 'integer', 'exists:classes,id'],
                'tutor_id' => ['required', 'integer', 'min:1'],
            ]);

            return [
                'class_id' => (int) $input['class_id'],
                'tutor_id' => (int) $input['tutor_id'],
                'updated_class_ids' => $staff->assignClassTutor(TeachingClass::findOrFail($input['class_id']), (int) $input['tutor_id']),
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
