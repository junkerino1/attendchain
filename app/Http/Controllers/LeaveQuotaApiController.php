<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management
 * Description: RESTful API controller managing term-default leave quota policies
 *              and per-student leave quota ledgers.
 */

namespace App\Http\Controllers;

use App\Contracts\Integration\UserAccessGatewayInterface;
use App\Http\Requests\Leave\UpsertLeaveQuotaRequest;
use App\Http\Resources\LeaveQuotaResource;
use App\Models\AcademicTerm;
use App\Models\LeaveQuota;
use App\Models\Student;
use App\Services\Leave\LeaveAndReplacementSanitizer;
use App\Services\Leave\LeaveManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class LeaveQuotaApiController extends Controller
{
    public function __construct(
        private readonly LeaveManagementService $leaveService,
        private readonly LeaveAndReplacementSanitizer $sanitizer,
        private readonly UserAccessGatewayInterface $userAccessGateway,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', LeaveQuota::class);

        $user = $request->user();
        $role = $this->userAccessGateway->resolveRole($user);
        $termId = $request->query('academic_term_id') !== null
            ? (int) $request->query('academic_term_id')
            : null;
        $effectiveTermId = $termId ?? AcademicTerm::query()->orderByDesc('start_date')->value('id');

        $query = LeaveQuota::query()
            ->with(['student.user', 'academicTerm:id,code'])
            ->when($termId !== null, fn ($q) => $q->where('academic_term_id', $termId))
            ->orderByRaw('CASE WHEN student_id IS NULL THEN 0 ELSE 1 END')
            ->orderByRaw('CASE WHEN academic_term_id IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('academic_term_id')
            ->orderBy('student_id');

        if ($role === 'student') {
            $ownStudent = Student::query()->where('user_id', $user->id)->first();
            if ($ownStudent !== null) {
                if ($termId !== null || LeaveQuota::query()->where('student_id', $ownStudent->id)->doesntExist()) {
                    LeaveQuota::resolveOrCreateForStudent($ownStudent->id, $effectiveTermId);
                }
                $query->where('student_id', $ownStudent->id);
            } else {
                $query->whereRaw('1 = 0');
            }
        } elseif ($role === 'parent') {
            $linkedStudentIds = $this->userAccessGateway->getLinkedStudentIds($user);
            foreach ($linkedStudentIds as $sid) {
                if ($termId !== null || LeaveQuota::query()->where('student_id', $sid)->doesntExist()) {
                    LeaveQuota::resolveOrCreateForStudent($sid, $effectiveTermId);
                }
            }
            $query->whereIn('student_id', $linkedStudentIds === [] ? [-1] : $linkedStudentIds);
        }

        $quotas = $query->get();

        return response()->json([
            'status' => 'ok',
            'effective_default_policy' => LeaveQuota::resolveDefaultPolicyLimits($effectiveTermId),
            'data' => LeaveQuotaResource::collection($quotas),
        ]);
    }

    public function studentQuota(Request $request, Student $student): JsonResponse
    {
        Gate::authorize('viewStudentQuota', [LeaveQuota::class, $student]);

        $termId = $request->query('academic_term_id') !== null
            ? (int) $request->query('academic_term_id')
            : null;
        $effectiveTermId = $termId ?? AcademicTerm::query()->orderByDesc('start_date')->value('id');

        $quota = LeaveQuota::resolveOrCreateForStudent($student->id, $effectiveTermId);
        $quota->load(['student.user', 'academicTerm:id,code']);

        $overview = $this->leaveService->getStudentLeaveOverview($student, $termId);

        return response()->json([
            'status' => 'ok',
            'data' => [
                'quota_ledger' => new LeaveQuotaResource($quota),
                'summary' => $overview['quota'],
                'recent_requests' => $overview['requests'],
            ],
        ]);
    }

    public function upsertPolicy(UpsertLeaveQuotaRequest $request): JsonResponse
    {
        Gate::authorize('manage', LeaveQuota::class);

        $validated = $request->validated();
        $studentId = $validated['student_id'] ?? null;
        $termId = $validated['academic_term_id'] ?? null;
        if ($studentId === null && $termId === null) {
            $termId = AcademicTerm::query()->orderByDesc('start_date')->value('id');
        }

        $cleanRemarks = isset($validated['remarks'])
            ? $this->sanitizer->sanitizeText((string) $validated['remarks'], 255)
            : null;

        $quota = LeaveQuota::query()->updateOrCreate(
            [
                'student_id' => $studentId,
                'academic_term_id' => $termId,
            ],
            [
                'annual_limit' => (int) $validated['annual_limit'],
                'medical_limit' => (int) $validated['medical_limit'],
                'emergency_limit' => (int) $validated['emergency_limit'],
                'carry_forward_days' => (int) ($validated['carry_forward_days'] ?? 0),
                'is_active' => (bool) ($validated['is_active'] ?? true),
                'remarks' => $cleanRemarks,
            ]
        );

        $quota->load(['student.user', 'academicTerm:id,code']);

        return response()->json([
            'status' => 'ok',
            'data' => new LeaveQuotaResource($quota),
        ]);
    }
}
