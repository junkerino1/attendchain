<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management
 * Description: RESTful API controller exposing student leave submission, role-scoped listing,
 *              Faculty Admin approval/rejection, student cancellation, and Module 4/5 integration endpoints.
 */

namespace App\Http\Controllers;

use App\Contracts\Integration\UserAccessGatewayInterface;
use App\Http\Requests\Analytics\AnalyticsFilterRequest;
use App\Http\Requests\Leave\LeaveIndexRequest;
use App\Http\Requests\Leave\ReviewLeaveRequest;
use App\Http\Requests\Leave\StoreLeaveRequest;
use App\Http\Resources\LeaveRequestResource;
use App\Models\LeaveQuota;
use App\Models\LeaveRequest;
use App\Models\Student;
use App\Models\Teacher;
use App\Patterns\Strategy\DTO\AnalyticsFilter;
use App\Services\Leave\LeaveManagementService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class LeaveRequestApiController extends Controller
{
    public function __construct(
        private readonly LeaveManagementService $leaveService,
        private readonly UserAccessGatewayInterface $userAccessGateway,
    ) {
    }

    public function index(LeaveIndexRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', LeaveRequest::class);

        $user = $request->user();
        $role = $this->userAccessGateway->resolveRole($user);
        $validated = $request->validated();

        $query = LeaveRequest::query()
            ->with(['student', 'academicTerm', 'courseOffering.course', 'classSession', 'reviewer'])
            ->withStatus($validated['status'] ?? null)
            ->ofLeaveType($validated['leave_type'] ?? null)
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($role === 'student') {
            $ownStudentId = Student::query()->where('user_id', $user->id)->value('id') ?? -1;
            $query->where('student_id', $ownStudentId);
        } elseif ($role === 'parent') {
            $linkedStudentIds = $this->userAccessGateway->getLinkedStudentIds($user);
            $query->whereIn('student_id', $linkedStudentIds === [] ? [-1] : $linkedStudentIds);
            if (! empty($validated['student_id'])) {
                $query->where('student_id', (int) $validated['student_id']);
            }
        } elseif ($role === 'tutor') {
            $teacher = Teacher::query()->where('user_id', $user->id)->first();
            $offeringIds = $teacher !== null
                ? $teacher->classes()->pluck('course_offering_id')->unique()->all()
                : [];
            $query->whereIn('course_offering_id', $offeringIds === [] ? [-1] : $offeringIds);
            if (! empty($validated['student_id'])) {
                $query->where('student_id', (int) $validated['student_id']);
            }
        } else {
            // faculty_admin or internal_service
            if (! empty($validated['student_id'])) {
                $query->where('student_id', (int) $validated['student_id']);
            }
        }

        if (! empty($validated['course_offering_id'])) {
            $query->where('course_offering_id', (int) $validated['course_offering_id']);
        }
        if (! empty($validated['academic_term_id'])) {
            $query->where('academic_term_id', (int) $validated['academic_term_id']);
        }
        if (! empty($validated['date_from'])) {
            $query->whereDate('start_date', '>=', (string) $validated['date_from']);
        }
        if (! empty($validated['date_to'])) {
            $query->whereDate('end_date', '<=', (string) $validated['date_to']);
        }

        $perPage = (int) ($validated['per_page'] ?? 20);
        $paginator = $query->paginate($perPage);

        return LeaveRequestResource::collection($paginator)
            ->additional(['status' => 'ok'])
            ->response();
    }

    public function store(StoreLeaveRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $targetStudent = isset($validated['student_id'])
            ? Student::query()->find((int) $validated['student_id'])
            : Student::query()->where('user_id', $user->id)->first();

        Gate::authorize('create', [LeaveRequest::class, $targetStudent]);

        $leaveRequest = $this->leaveService->submitLeaveApplication($user, $validated);

        return response()->json([
            'status' => 'ok',
            'data' => new LeaveRequestResource($leaveRequest),
        ], 201);
    }

    public function show(Request $request, LeaveRequest $leaveRequest): JsonResponse
    {
        Gate::authorize('view', $leaveRequest);

        $leaveRequest->load(['student', 'academicTerm', 'courseOffering.course', 'classSession', 'reviewer']);

        return response()->json([
            'status' => 'ok',
            'data' => new LeaveRequestResource($leaveRequest),
        ]);
    }

    public function approve(ReviewLeaveRequest $request, LeaveRequest $leaveRequest): JsonResponse
    {
        Gate::authorize('review', $leaveRequest);

        try {
            $updated = $this->leaveService->approveLeaveRequest(
                $leaveRequest,
                $request->user(),
                $request->validated('review_remarks')
            );

            return response()->json([
                'status' => 'ok',
                'data' => new LeaveRequestResource($updated),
            ]);
        } catch (DomainException $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 409);
        }
    }

    public function reject(ReviewLeaveRequest $request, LeaveRequest $leaveRequest): JsonResponse
    {
        Gate::authorize('review', $leaveRequest);

        try {
            $updated = $this->leaveService->rejectLeaveRequest(
                $leaveRequest,
                $request->user(),
                (string) $request->validated('review_remarks')
            );

            return response()->json([
                'status' => 'ok',
                'data' => new LeaveRequestResource($updated),
            ]);
        } catch (DomainException $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 409);
        }
    }

    public function cancel(ReviewLeaveRequest $request, LeaveRequest $leaveRequest): JsonResponse
    {
        Gate::authorize('cancel', $leaveRequest);

        try {
            $updated = $this->leaveService->cancelLeaveRequest(
                $leaveRequest,
                $request->user(),
                $request->validated('review_remarks')
            );

            return response()->json([
                'status' => 'ok',
                'data' => new LeaveRequestResource($updated),
            ]);
        } catch (DomainException $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 409);
        }
    }

    /**
     * Endpoint exposed for Module 4 (Academic Analytics) CompositeLeaveDataGateway.
     */
    public function analyticsTrends(AnalyticsFilterRequest $request): JsonResponse
    {
        $filter = AnalyticsFilter::fromArray($request->validated());
        $trends = $this->leaveService->buildAnalyticsTrends($filter);

        return response()->json(array_merge(['status' => 'ok'], $trends));
    }

    /**
     * Endpoint exposed for Module 5 (Parent Portal) CompositeLeaveDataGateway & student leave overview.
     */
    public function studentOverview(Request $request, Student $student): JsonResponse
    {
        Gate::authorize('viewStudentQuota', [LeaveQuota::class, $student]);

        $termId = $request->query('academic_term_id') !== null
            ? (int) $request->query('academic_term_id')
            : null;

        $overview = $this->leaveService->getStudentLeaveOverview($student, $termId);

        return response()->json(array_merge(['status' => 'ok'], $overview));
    }
}
