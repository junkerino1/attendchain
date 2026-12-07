<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking (Exposed REST API)
 * Description: Exposes policy-protected REST endpoints for user profile inspection, Factory Method account
 *              provisioning, profile updates, status governance, login auditing, and canonical role resolution.
 */

namespace App\Http\Controllers\Api;

use App\Contracts\Integration\UserAccessGatewayInterface;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Users\BulkUpdateUserStatusRequest;
use App\Http\Requests\Users\LoginAuditRequest;
use App\Http\Requests\Users\StoreUserRequest;
use App\Http\Requests\Users\UpdateUserProfileRequest;
use App\Http\Requests\Users\UpdateUserStatusRequest;
use App\Http\Requests\Users\UserIndexRequest;
use App\Http\Requests\Users\UserLookupRequest;
use App\Http\Resources\UserProfileResource;
use App\Models\User;
use App\Services\Storage\S3MediaStorageService;
use App\Services\Users\UserManagementService;
use App\Support\StandardApiResponse;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserManagementApiController extends Controller
{
    public function __construct(
        private readonly UserManagementService $userManagementService,
        private readonly UserAccessGatewayInterface $userAccessGateway,
    ) {
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->load([
            'student.cohort.programme.faculty',
            'student.parents:id,name,email,status',
            'tutor.faculty',
            'admin.faculty',
            'children.user:id,name,email,status',
            'children.cohort.programme.faculty',
        ]);

        return StandardApiResponse::ok(
            request: $request,
            title: 'User Profile Retrieved',
            desc: 'Authenticated user profile and linked relationships loaded successfully.',
            data: new UserProfileResource($user),
        );
    }

    public function index(UserIndexRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $paginated = $this->userManagementService->listUsers($request->validated());

        return StandardApiResponse::ok(
            request: $request,
            title: 'User Accounts Listed',
            desc: 'Paginated user accounts retrieved successfully.',
            data: [
                'users' => UserProfileResource::collection($paginated->items())->resolve($request),
                'pagination' => [
                    'current_page' => $paginated->currentPage(),
                    'per_page' => $paginated->perPage(),
                    'total' => $paginated->total(),
                    'last_page' => $paginated->lastPage(),
                ],
            ],
        );
    }

    public function stats(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        return StandardApiResponse::ok(
            request: $request,
            title: 'User Statistics Retrieved',
            desc: 'Aggregated user account and parent-student linking statistics retrieved successfully.',
            data: $this->userManagementService->getUserStats(),
        );
    }

    public function options(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $requestId = StandardApiResponse::resolveRequestId($request);

        return StandardApiResponse::ok(
            request: $request,
            title: 'User Provisioning Options Retrieved',
            desc: 'Role, status, academic catalog, and parent-student linking options retrieved successfully.',
            data: $this->userManagementService->getProvisioningOptions(
                bearerToken: $request->bearerToken(),
                requestId: $requestId,
            ),
        );
    }

    public function export(UserIndexRequest $request): StreamedResponse
    {
        Gate::authorize('viewAny', User::class);

        /** @var User $actor */
        $actor = $request->user();
        $requestId = StandardApiResponse::resolveRequestId($request);

        return $this->userManagementService->exportUsersCsv(
            filters: $request->validated(),
            actor: $actor,
            requestId: $requestId,
        );
    }

    public function bulkUpdateStatus(BulkUpdateUserStatusRequest $request): JsonResponse
    {
        /** @var User $adminActor */
        $adminActor = $request->user();
        Gate::authorize('updateStatus', $adminActor);

        $validated = $request->validated();
        $requestId = StandardApiResponse::resolveRequestId($request);

        $result = $this->userManagementService->bulkUpdateStatus(
            actor: $adminActor,
            userIds: (array) $validated['user_ids'],
            status: (string) $validated['status'],
            reason: isset($validated['reason']) ? (string) $validated['reason'] : null,
            meta: [
                'ip' => $request->ip(),
                'ua' => $request->userAgent(),
                'request_id' => $requestId,
            ],
        );

        return StandardApiResponse::ok(
            request: $request,
            title: 'Bulk User Status Updated',
            desc: 'Eligible user account statuses updated and audited successfully.',
            data: $result,
        );
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        Gate::authorize('create', User::class);

        /** @var User $adminActor */
        $adminActor = $request->user();
        $requestId = StandardApiResponse::resolveRequestId($request);

        $payload = $request->validated();
        $uploadedAvatar = null;
        if ($request->hasFile('profile_picture')) {
            $uploadedAvatar = app(S3MediaStorageService::class)->storeUploadedFile(
                file: $request->file('profile_picture'),
                directory: 'profile-pictures',
                mode: S3MediaStorageService::MODE_IMAGE,
                fieldName: 'profile_picture',
            );
            $payload['profile_picture_url'] = $uploadedAvatar['canonical_url'] ?? $uploadedAvatar['url'];
        }
        unset($payload['profile_picture']);

        try {
            $provisioned = $this->userManagementService->provisionUser(
                adminActor: $adminActor,
                payload: $payload,
                ip: $request->ip(),
                ua: $request->userAgent(),
                requestId: $requestId,
                callerBearerToken: $request->bearerToken(),
            );
        } catch (\Throwable $exception) {
            if ($uploadedAvatar !== null) {
                app(S3MediaStorageService::class)->deleteQuietly($uploadedAvatar['disk'], $uploadedAvatar['path']);
            }
            throw $exception;
        }

        return StandardApiResponse::created(
            request: $request,
            title: 'User Account Provisioned',
            desc: 'User account and role profile were provisioned and recorded in the audit ledger.',
            data: [
                'user' => (new UserProfileResource($provisioned->user))->resolve($request),
                'role' => $provisioned->role->value,
                'canonical_role' => $provisioned->canonicalRole(),
                'profile_summary' => $provisioned->profileSummary,
            ],
        );
    }

    public function show(Request $request, User $user): JsonResponse
    {
        Gate::authorize('view', $user);

        $user->load([
            'student.cohort.programme.faculty',
            'student.parents:id,name,email,status',
            'tutor.faculty',
            'admin.faculty',
            'children.user:id,name,email,status',
            'children.cohort.programme.faculty',
        ]);

        return StandardApiResponse::ok(
            request: $request,
            title: 'User Account Retrieved',
            desc: 'User account profile retrieved successfully.',
            data: new UserProfileResource($user),
        );
    }

    public function update(UpdateUserProfileRequest $request, User $user): JsonResponse
    {
        Gate::authorize('update', $user);

        /** @var User $actor */
        $actor = $request->user();
        $requestId = StandardApiResponse::resolveRequestId($request);

        $payload = $request->validated();
        $uploadedAvatar = null;
        if ($request->hasFile('profile_picture')) {
            $uploadedAvatar = app(S3MediaStorageService::class)->storeUploadedFile(
                file: $request->file('profile_picture'),
                directory: 'profile-pictures',
                mode: S3MediaStorageService::MODE_IMAGE,
                fieldName: 'profile_picture',
            );
            $payload['profile_picture_url'] = $uploadedAvatar['canonical_url'] ?? $uploadedAvatar['url'];
        }
        unset($payload['profile_picture']);

        try {
            $updated = $this->userManagementService->updateProfile(
                actor: $actor,
                target: $user,
                payload: $payload,
                ip: $request->ip(),
                ua: $request->userAgent(),
                requestId: $requestId,
            );
        } catch (\Throwable $exception) {
            if ($uploadedAvatar !== null) {
                app(S3MediaStorageService::class)->deleteQuietly($uploadedAvatar['disk'], $uploadedAvatar['path']);
            }
            throw $exception;
        }

        return StandardApiResponse::ok(
            request: $request,
            title: 'User Profile Updated',
            desc: 'Allowed profile attributes updated and recorded in the audit ledger.',
            data: new UserProfileResource($updated),
        );
    }

    public function updateStatus(UpdateUserStatusRequest $request, User $user): JsonResponse
    {
        Gate::authorize('updateStatus', $user);

        /** @var User $adminActor */
        $adminActor = $request->user();
        $validated = $request->validated();
        $newStatus = UserStatus::from((string) $validated['status']);
        $requestId = StandardApiResponse::resolveRequestId($request);

        try {
            $updated = $this->userManagementService->updateStatus(
                adminActor: $adminActor,
                target: $user,
                newStatus: $newStatus,
                reason: isset($validated['reason']) ? (string) $validated['reason'] : null,
                ip: $request->ip(),
                ua: $request->userAgent(),
                requestId: $requestId,
            );
        } catch (DomainException $exception) {
            return StandardApiResponse::error(
                request: $request,
                status: 409,
                title: 'Status Update Rejected',
                desc: $exception->getMessage(),
            );
        }

        return StandardApiResponse::ok(
            request: $request,
            title: 'User Status Updated',
            desc: 'User account lifecycle status updated and audited successfully.',
            data: new UserProfileResource($updated),
        );
    }

    public function recordLogin(LoginAuditRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $requestId = StandardApiResponse::resolveRequestId($request);

        $userAgent = $request->userAgent();
        if ($userAgent === null || trim($userAgent) === '') {
            $userAgent = isset($validated['user_agent']) ? (string) $validated['user_agent'] : 'unknown';
        }

        $result = $this->userManagementService->recordLoginEvent(
            user: $user,
            ip: $request->ip() ?? '127.0.0.1',
            ua: $userAgent,
            requestId: $requestId,
        );

        return StandardApiResponse::created(
            request: $request,
            title: 'Login Event Recorded',
            desc: 'Login timestamp updated, audit event anchored, and security login alert dispatched.',
            data: $result,
        );
    }

    public function resolveRole(UserLookupRequest $request): JsonResponse
    {
        $isInternalService = $request->attributes->get('attendchain_internal_service') === true;
        $validated = $request->validated();

        $userId = isset($validated['user_id']) ? (int) $validated['user_id'] : null;
        $email = isset($validated['email']) ? (string) $validated['email'] : null;

        if (! $isInternalService) {
            $actor = $request->user();
            if ($actor === null) {
                return StandardApiResponse::error(
                    request: $request,
                    status: 401,
                    title: 'Unauthenticated',
                    desc: 'Authentication is required to resolve user roles.',
                );
            }

            $actorRole = $this->userAccessGateway->resolveRole($actor);
            if (! in_array($actorRole, ['faculty_admin', 'admin'], true)) {
                $isSelfLookup = ($userId !== null && (int) $actor->id === $userId)
                    || ($email !== null && strcasecmp($actor->email, trim($email)) === 0);

                if (! $isSelfLookup) {
                    return StandardApiResponse::error(
                        request: $request,
                        status: 403,
                        title: 'Forbidden',
                        desc: 'You are only permitted to resolve your own account role.',
                    );
                }
            }
        }

        $payload = $this->userManagementService->resolveRolePayload($userId, $email);
        if ($payload === null) {
            return StandardApiResponse::error(
                request: $request,
                status: 404,
                title: 'User Not Found',
                desc: 'No matching user account was found for the provided lookup criteria.',
            );
        }

        return StandardApiResponse::ok(
            request: $request,
            title: 'User Role Resolved',
            desc: 'Canonical and raw user role metadata resolved successfully.',
            data: $payload,
        );
    }

    public function rotateToken(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $requestId = StandardApiResponse::resolveRequestId($request);

        $result = $this->userManagementService->rotateApiToken(
            user: $user,
            ip: $request->ip(),
            ua: $request->userAgent(),
            requestId: $requestId,
        );

        return StandardApiResponse::created(
            request: $request,
            title: 'API Token Rotated',
            desc: 'Personal API bearer token rotated. Record the access_token now; it is displayed only once.',
            data: $result,
            headers: [
                'Cache-Control' => 'no-store',
            ],
        );
    }

    public function revokeToken(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $requestId = StandardApiResponse::resolveRequestId($request);

        $result = $this->userManagementService->revokeApiToken(
            user: $user,
            ip: $request->ip(),
            ua: $request->userAgent(),
            requestId: $requestId,
        );

        return StandardApiResponse::ok(
            request: $request,
            title: 'API Token Revoked',
            desc: 'Personal API bearer token revoked and recorded in the audit ledger.',
            data: $result,
            headers: [
                'Cache-Control' => 'no-store',
            ],
        );
    }
}
