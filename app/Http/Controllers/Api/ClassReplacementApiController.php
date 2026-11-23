<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management
 * Description: RESTful API controller exposing tutor class-replacement request submission,
 *              conflict inspection, Faculty Admin approval/rejection, and tutor cancellation.
 */

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;

use App\Contracts\Integration\UserAccessGatewayInterface;
use App\Http\Requests\Replacement\ClassReplacementIndexRequest;
use App\Http\Requests\Replacement\ReviewClassReplacementRequest;
use App\Http\Requests\Replacement\StoreClassReplacementRequest;
use App\Http\Resources\ClassReplacementRequestResource;
use App\Models\ClassReplacementRequest;
use App\Models\ClassSession;
use App\Models\Student;
use App\Models\Tutor;
use App\Services\Leave\ClassReplacementManagementService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ClassReplacementApiController extends Controller
{
    public function __construct(
        private readonly ClassReplacementManagementService $replacementService,
        private readonly UserAccessGatewayInterface $userAccessGateway,
    ) {
    }

    public function index(ClassReplacementIndexRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', ClassReplacementRequest::class);

        $user = $request->user();
        $role = $this->userAccessGateway->resolveRole($user);
        $validated = $request->validated();

        $query = ClassReplacementRequest::query()
            ->with([
                'classSession',
                'replacementSession',
                'tutor.user',
                'courseOffering.course',
                'proposedVenue',
                'reviewer',
            ])
            ->withStatus($validated['status'] ?? null)
            ->orderByDesc('proposed_date')
            ->orderByDesc('id');

        if ($role === 'tutor') {
            $ownTutorId = Tutor::query()->where('user_id', $user->id)->value('id') ?? -1;
            $query->where('tutor_id', $ownTutorId);
        } elseif ($role === 'student') {
            $student = Student::query()->where('user_id', $user->id)->first();
            $offeringIds = $student !== null
                ? $student->academicGroups()
                    ->with('classes:id,course_offering_id')
                    ->get()
                    ->flatMap(fn ($group) => $group->classes->pluck('course_offering_id'))
                    ->unique()
                    ->all()
                : [];
            $query->whereIn('course_offering_id', $offeringIds === [] ? [-1] : $offeringIds);
        } elseif ($role === 'parent') {
            $linkedStudentIds = $this->userAccessGateway->getLinkedStudentIds($user);
            $offeringIds = $linkedStudentIds !== []
                ? Student::query()
                    ->whereIn('id', $linkedStudentIds)
                    ->with('academicGroups.classes:id,course_offering_id')
                    ->get()
                    ->flatMap(fn ($s) => $s->academicGroups->flatMap(fn ($g) => $g->classes->pluck('course_offering_id')))
                    ->unique()
                    ->all()
                : [];
            $query->whereIn('course_offering_id', $offeringIds === [] ? [-1] : $offeringIds);
        } else {
            $filterTutorId = $validated['tutor_id'] ?? $validated['teacher_id'] ?? null;
            if (! empty($filterTutorId)) {
                $query->where('tutor_id', (int) $filterTutorId);
            }
        }

        if (! empty($validated['course_offering_id'])) {
            $query->where('course_offering_id', (int) $validated['course_offering_id']);
        }
        if (! empty($validated['proposed_venue_id'])) {
            $query->where('proposed_venue_id', (int) $validated['proposed_venue_id']);
        }
        if (! empty($validated['date_from'])) {
            $query->whereDate('proposed_date', '>=', (string) $validated['date_from']);
        }
        if (! empty($validated['date_to'])) {
            $query->whereDate('proposed_date', '<=', (string) $validated['date_to']);
        }

        $perPage = (int) ($validated['per_page'] ?? 20);
        $paginator = $query->paginate($perPage);

        return ClassReplacementRequestResource::collection($paginator)
            ->additional(['status' => 'ok'])
            ->response();
    }

    public function store(StoreClassReplacementRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $session = ClassSession::query()
            ->with('timetableSlot.class')
            ->findOrFail((int) $validated['class_session_id']);

        Gate::authorize('create', [ClassReplacementRequest::class, $session]);

        $replacement = $this->replacementService->submitReplacementRequest(
            $request->user(),
            $validated
        );

        return response()->json([
            'status' => 'ok',
            'data' => new ClassReplacementRequestResource($replacement),
        ], 201);
    }

    public function show(Request $request, ClassReplacementRequest $replacementRequest): JsonResponse
    {
        Gate::authorize('view', $replacementRequest);

        $replacementRequest->load([
            'classSession',
            'replacementSession',
            'tutor.user',
            'courseOffering.course',
            'proposedVenue',
            'reviewer',
        ]);

        return response()->json([
            'status' => 'ok',
            'data' => new ClassReplacementRequestResource($replacementRequest),
        ]);
    }

    public function approve(
        ReviewClassReplacementRequest $request,
        ClassReplacementRequest $replacementRequest
    ): JsonResponse {
        Gate::authorize('review', $replacementRequest);

        try {
            $updated = $this->replacementService->approveReplacementRequest(
                $replacementRequest,
                $request->user(),
                $request->validated('review_remarks')
            );

            return response()->json([
                'status' => 'ok',
                'data' => new ClassReplacementRequestResource($updated),
            ]);
        } catch (DomainException $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 409);
        }
    }

    public function reject(
        ReviewClassReplacementRequest $request,
        ClassReplacementRequest $replacementRequest
    ): JsonResponse {
        Gate::authorize('review', $replacementRequest);

        try {
            $updated = $this->replacementService->rejectReplacementRequest(
                $replacementRequest,
                $request->user(),
                (string) $request->validated('review_remarks')
            );

            return response()->json([
                'status' => 'ok',
                'data' => new ClassReplacementRequestResource($updated),
            ]);
        } catch (DomainException $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 409);
        }
    }

    public function cancel(
        ReviewClassReplacementRequest $request,
        ClassReplacementRequest $replacementRequest
    ): JsonResponse {
        Gate::authorize('cancel', $replacementRequest);

        try {
            $updated = $this->replacementService->cancelReplacementRequest(
                $replacementRequest,
                $request->user(),
                $request->validated('review_remarks')
            );

            return response()->json([
                'status' => 'ok',
                'data' => new ClassReplacementRequestResource($updated),
            ]);
        } catch (DomainException $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], 409);
        }
    }
}
