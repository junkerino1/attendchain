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
use App\Models\AcademicTerm;
use App\Models\CourseOffering;
use App\Models\LeaveQuota;
use App\Models\LeaveRequest;
use App\Models\Student;
use App\Models\Tutor;
use App\Services\Integration\Gateways\CompositeLeaveDataGateway;
use App\Services\Leave\LeaveManagementService;
use App\Services\Storage\S3MediaStorageService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
            ->with(['student.user', 'academicTerm', 'courseOffering.course', 'classSession', 'reviewer'])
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
            $tutor = Tutor::query()->where('user_id', $user->id)->first();
            $offeringIds = $tutor !== null
                ? $tutor->classes()->pluck('course_offering_id')->unique()->all()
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

        $leaveRequest = $this->leaveService->submitLeaveApplication(
            $user,
            $validated,
            $request->file('attachment')
        );

        return response()->json([
            'status' => 'ok',
            'data' => new LeaveRequestResource($leaveRequest),
        ], 201);
    }

    public function show(Request $request, LeaveRequest $leaveRequest): JsonResponse
    {
        Gate::authorize('view', $leaveRequest);

        $leaveRequest->load(['student.user', 'academicTerm', 'courseOffering.course', 'classSession', 'reviewer']);

        return response()->json([
            'status' => 'ok',
            'data' => new LeaveRequestResource($leaveRequest),
        ]);
    }

    /**
     * Serve the uploaded supporting attachment file inline, or return/redirect to a 2-hour AWS S3
     * pre-signed URL (`?format=url`, `?signed=1`, or `?redirect=1`) after enforcing LeaveRequestPolicy::view (BOLA check).
     */
    public function downloadAttachment(Request $request, LeaveRequest $leaveRequest): StreamedResponse|BinaryFileResponse|JsonResponse|RedirectResponse
    {
        Gate::authorize('view', $leaveRequest);

        $path = (string) ($leaveRequest->attachment_reference ?? '');
        $configuredDisk = (string) config('attendchain.storage.attachments_disk', config('filesystems.default', 'local'));
        $metaDisk = is_array($leaveRequest->metadata) ? ($leaveRequest->metadata['attachment']['disk'] ?? null) : null;
        $disk = is_string($metaDisk) && $metaDisk !== '' ? $metaDisk : $configuredDisk;

        $exists = false;
        if (
            $path !== ''
            && str_starts_with($path, 'leave-attachments/')
            && ! str_contains($path, '..')
        ) {
            try {
                $exists = Storage::disk($disk)->exists($path);
            } catch (\Throwable) {
                $exists = false;
            }
        }

        if (! $exists) {
            return response()->json([
                'status' => 'error',
                'message' => 'No uploaded supporting attachment file exists for this leave application.',
            ], 404);
        }

        $safeName = basename((string) ($leaveRequest->attachment_name ?: $path));
        $mimeType = is_array($leaveRequest->metadata)
            ? ($leaveRequest->metadata['attachment']['mime_type'] ?? null)
            : null;
        $resolvedMime = is_string($mimeType) ? $mimeType : null;

        $storage = app(S3MediaStorageService::class);
        $format = strtolower(trim((string) $request->query('format', '')));
        $wantsUrl = $format === 'url' || $request->boolean('signed');
        $wantsRedirect = $request->boolean('redirect');

        if ($wantsUrl || $wantsRedirect) {
            $options = $storage->inlineResponseOptions($safeName, $path, $resolvedMime);
            $signed = $storage->temporarySignedUrlDetails($disk, $path, $options, null, ['leave-attachments']);

            if ($wantsUrl) {
                $fallbackStreamUrl = url('/api/leaves/'.$leaveRequest->id.'/attachment');

                return response()->json([
                    'status' => 'ok',
                    'data' => [
                        'disk' => $disk,
                        'path' => $path,
                        'filename' => $safeName,
                        'mime_type' => $resolvedMime,
                        'url' => $signed['signed'] && is_string($signed['url']) ? $signed['url'] : $fallbackStreamUrl,
                        'stream_url' => $fallbackStreamUrl,
                        'signed' => $signed['signed'],
                        'expires_at' => $signed['expires_at'],
                        'ttl_seconds' => $signed['ttl_seconds'],
                    ],
                ])->header('Cache-Control', 'no-store');
            }

            if ($signed['signed'] && is_string($signed['url'])) {
                return redirect()->away($signed['url'], 302)->header('Cache-Control', 'no-store');
            }
        }

        return $storage->streamFile(
            disk: $disk,
            path: $path,
            downloadName: $safeName,
            mimeType: $resolvedMime,
        );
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
        $filter = $request->toFilterDto();
        $trends = $filter->tutorId === null
            ? $this->leaveService->buildAnalyticsTrends($filter)
            : app(CompositeLeaveDataGateway::class)->buildTutorScopedTrends(
                $filter,
                $filter->tutorId,
                $request->user()?->admin?->faculty_id ?? (int) $request->validated('reporting_faculty_id'),
            );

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

    /**
     * Form options for Student/Admin leave submission (enrolled offerings, terms, leave categories).
     */
    public function options(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', LeaveRequest::class);

        $user = $request->user();
        $role = $this->userAccessGateway->resolveRole($user);

        $student = $role === 'student'
            ? Student::query()->with('user:id,name,email')->where('user_id', $user->id)->first()
            : null;

        $offeringsQuery = CourseOffering::query()->with(['course:id,code,name', 'academicTerm:id,code']);

        if ($student !== null) {
            $enrolledIds = $student->academicGroups()
                ->with('classes:id,course_offering_id')
                ->get()
                ->flatMap(fn ($group) => $group->classes->pluck('course_offering_id'))
                ->unique()
                ->values()
                ->all();

            if ($enrolledIds !== []) {
                $offeringsQuery->whereIn('id', $enrolledIds);
            } else {
                $offeringsQuery->whereRaw('1 = 0');
            }
        }

        $offerings = $offeringsQuery->orderBy('offering_code')->get()->map(fn (CourseOffering $offering): array => [
            'id' => $offering->id,
            'offering_code' => $offering->offering_code,
            'course_code' => $offering->course?->code ?? '',
            'course_name' => $offering->course?->name ?? '',
            'academic_term_id' => $offering->academic_term_id,
            'academic_term_code' => $offering->academicTerm?->code ?? '',
        ])->values()->all();

        $terms = AcademicTerm::query()
            ->orderByDesc('start_date')
            ->get(['id', 'code', 'start_date', 'end_date']);

        $leaveTypes = collect(LeaveRequest::allowedLeaveTypes())->map(fn (string $type): array => [
            'value' => $type,
            'label' => LeaveRequest::humanReadableType($type),
        ])->values()->all();

        return response()->json([
            'status' => 'ok',
            'data' => [
                'student' => $student !== null ? [
                    'id' => $student->id,
                    'student_number' => $student->student_number,
                    'name' => $student->name,
                ] : null,
                'leave_types' => $leaveTypes,
                'course_offerings' => $offerings,
                'academic_terms' => $terms,
            ],
        ]);
    }
}
