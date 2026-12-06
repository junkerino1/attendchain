<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 5 - Parent Portal (Exposed REST API)
 * Description: Exposes policy-protected JSON endpoints for parents to view linked children's
 *              attendance, timetable sessions, leave status, and alerts (enforcing BOLA/IDOR defense).
 */

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use App\Models\Student;
use App\Services\ParentPortal\ParentPortalService;
use App\Support\StandardApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ParentPortalApiController extends Controller
{
    public function __construct(
        private readonly ParentPortalService $parentPortalService
    ) {
    }

    public function students(Request $request): JsonResponse
    {
        Gate::authorize('viewPortal', Student::class);

        $students = $this->parentPortalService->getLinkedStudents($request->user());

        return response()->json([
            'status' => 'ok',
            'data' => $students->map(fn (Student $student): array => [
                'id' => $student->id,
                'student_number' => $student->student_number,
                'name' => $student->name,
                'email' => $student->user?->email,
                'programme_code' => $student->cohort?->programme?->code,
                'faculty_code' => $student->cohort?->programme?->faculty?->code,
                'intake_code' => $student->cohort?->intake_code,
                'link_status' => 'active',
                'linked_at' => $student->getAttribute('linked_at'),
            ])->values(),
        ])->header('X-Request-Id', StandardApiResponse::resolveRequestId($request));
    }

    public function studentOverview(Request $request, Student $student): JsonResponse
    {
        // Strict BOLA / IDOR enforcement: rejects unlinked students with 403 Forbidden.
        Gate::authorize('viewChild', $student);

        $termId = $request->integer('academic_term_id') ?: null;
        $overview = $this->parentPortalService->buildStudentOverview($request->user(), $student, $termId);
        $overview['recent_alerts'] = NotificationResource::collection($overview['recent_alerts']);

        return response()->json([
            'status' => 'ok',
            'data' => $overview,
        ])->header('X-Request-Id', StandardApiResponse::resolveRequestId($request));
    }
}
