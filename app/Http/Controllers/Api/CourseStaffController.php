<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Teacher;
use App\Models\TeachingClass;
use App\Services\Timetable\CourseStaffAssignment;
use App\Services\TimetableAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class CourseStaffController extends Controller
{
    /** List the courses a teacher is eligible to teach across all terms. */
    public function listEligibility(Request $request): JsonResponse
    {
        return $this->run($request, 'list_teacher_eligibility', [], function () use ($request): array {
            $input = $request->validate(['teacher_id' => ['required', 'integer', 'exists:teachers,id']]);
            $teacher = Teacher::findOrFail($input['teacher_id']);

            return [
                'teacher_id' => $teacher->id,
                'courses' => $teacher->eligibleCourses()->orderBy('code')->get(['courses.id', 'courses.code', 'courses.name'])
                    ->map(fn (Course $course) => ['course_id' => $course->id, 'code' => $course->code, 'name' => $course->name]),
            ];
        });
    }

    /** Grant a teacher eligibility to teach a course. */
    public function storeEligibility(Request $request): JsonResponse
    {
        return $this->run($request, 'grant_teacher_eligibility', [], function () use ($request): array {
            $input = $request->validate([
                'teacher_id' => ['required', 'integer', 'exists:teachers,id'],
                'course_id' => ['required', 'integer', 'exists:courses,id'],
            ]);

            return $this->saveEligibility(array_map('intval', $input));
        });
    }

    /** Record the teacher and course pair once and return its IDs. */
    private function saveEligibility(array $details): array
    {
        // The unique course/teacher pair makes repeated requests safe across terms.
        DB::table('course_teacher')->insertOrIgnore($details + ['created_at' => now(), 'updated_at' => now()]);

        return $details;
    }

    /** Assign a lecturer and distribute tutor groups for the offering identified by its code. */
    public function assignByOfferingCode(Request $request, CourseStaffAssignment $staff): JsonResponse
    {
        return $this->run($request, 'assign_teaching_staff', [], function () use ($request, $staff): array {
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
        return $this->run($request, 'assign_class_tutor', [], function () use ($request, $staff): array {
            $input = $request->validate([
                'class_id' => ['required', 'integer', 'exists:classes,id'],
                'teacher_id' => ['required', 'integer', 'min:1'],
            ]);

            return [
                'class_id' => (int) $input['class_id'],
                'teacher_id' => (int) $input['teacher_id'],
                'updated_class_ids' => $staff->assignClassTutor(TeachingClass::findOrFail($input['class_id']), (int) $input['teacher_id']),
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
                'teacher_id' => $class->teacher_id,
                'teacher_name' => $class->teacher->name,
                'group_ids' => $class->academicGroups->modelKeys(),
            ])->values(),
        ];
    }

    /** Authorize the request, audit its outcome, and format the JSON response. */
    private function run(Request $request, string $operation, array $details, callable $action): JsonResponse
    {
        $audit = TimetableAudit::start('api', operation: $operation, details: $details);
        $token = config('timetable.api_token');
        if (! is_string($token) || $token === '' || ! hash_equals($token, $request->bearerToken() ?? '')) {
            $audit->write('unauthorized', $details);

            return response()->json(['message' => 'Unauthorized.'], 401, ['WWW-Authenticate' => 'Bearer']);
        }

        try {
            $data = $action();
        } catch (ValidationException $exception) {
            $audit->write('invalid_input', $details + ['errors' => $exception->errors()]);

            return response()->json(['status' => 'invalid_input', 'errors' => $exception->errors()], 422);
        } catch (HttpExceptionInterface $exception) {
            $audit->write('rejected', $details + ['status_code' => $exception->getStatusCode()]);

            return response()->json(['status' => 'rejected', 'message' => $exception->getMessage()], $exception->getStatusCode());
        } catch (Throwable $exception) {
            $audit->write('failed', $details + ['exception_type' => $exception::class]);

            throw $exception;
        }

        $audit->write('success', $details + array_intersect_key($data, array_flip(['teacher_id', 'course_id', 'class_id', 'offering_id', 'offering_code', 'updated_class_ids'])) + ['assigned_classes' => count($data['assignments'] ?? [])]);

        return response()->json(['status' => 'success'] + $data);
    }
}
