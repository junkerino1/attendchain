<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking (Exposed REST API)
 * Description: Exposes policy-protected REST endpoints for listing/verifying parent-student links,
 *              generating single-use invitation codes, redeeming codes, and revoking links.
 */

namespace App\Http\Controllers\Api;

use App\Contracts\Integration\UserAccessGatewayInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Users\AcceptParentInvitationRequest;
use App\Http\Requests\Users\CreateParentInvitationRequest;
use App\Http\Requests\Users\DirectParentLinkRequest;
use App\Http\Requests\Users\ListParentInvitationsRequest;
use App\Http\Resources\ParentLinkInvitationResource;
use App\Models\ParentLinkInvitation;
use App\Models\Student;
use App\Models\User;
use App\Services\Users\ParentLinkService;
use App\Support\StandardApiResponse;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ParentLinkApiController extends Controller
{
    public function __construct(
        private readonly ParentLinkService $parentLinkService,
        private readonly UserAccessGatewayInterface $userAccessGateway,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $isInternalService = $request->attributes->get('attendchain_internal_service') === true;
        $actor = $request->user();

        $validated = $request->validate([
            'parent_user_id' => ['nullable', 'integer', 'min:1'],
            'student_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $parentUserId = isset($validated['parent_user_id']) ? (int) $validated['parent_user_id'] : null;
        $studentId = isset($validated['student_id']) ? (int) $validated['student_id'] : null;

        $result = $this->parentLinkService->listParentLinksForUser(
            actor: $actor,
            parentUserId: $parentUserId,
            studentId: $studentId,
            isInternalService: $isInternalService,
        );

        if (isset($result['invitations']) && $result['invitations'] instanceof Collection) {
            $result['invitations'] = ParentLinkInvitationResource::collection($result['invitations'])->resolve($request);
        }

        return StandardApiResponse::ok(
            request: $request,
            title: 'Parent Links Retrieved',
            desc: 'Parent-student link records retrieved successfully.',
            data: $result,
        );
    }

    public function storeDirectLink(DirectParentLinkRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();
        $requestId = StandardApiResponse::resolveRequestId($request);

        try {
            $result = $this->parentLinkService->createDirectLink(
                actor: $actor,
                parentUserId: (int) $validated['parent_user_id'],
                studentId: (int) $validated['student_id'],
                note: isset($validated['note']) ? (string) $validated['note'] : null,
                meta: [
                    'ip' => $request->ip(),
                    'ua' => $request->userAgent(),
                    'request_id' => $requestId,
                ],
            );
        } catch (DomainException $exception) {
            $status = in_array((int) $exception->getCode(), [403, 404, 409, 422], true)
                ? (int) $exception->getCode()
                : 409;

            return StandardApiResponse::error(
                request: $request,
                status: $status,
                title: $status === 409 ? 'Parent Link Already Exists' : 'Direct Parent Link Failed',
                desc: $exception->getMessage(),
            );
        }

        return StandardApiResponse::created(
            request: $request,
            title: 'Parent-Student Link Created',
            desc: 'Parent-student link created directly by administrator and recorded in the audit ledger.',
            data: $result,
        );
    }

    public function listInvitations(ListParentInvitationsRequest $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $result = $this->parentLinkService->listInvitations(
                actor: $actor,
                filters: $request->validated(),
            );
        } catch (DomainException $exception) {
            $status = in_array((int) $exception->getCode(), [403, 404, 409, 422], true)
                ? (int) $exception->getCode()
                : 403;

            return StandardApiResponse::error(
                request: $request,
                status: $status,
                title: $status === 403 ? 'Forbidden' : 'Invitation Listing Failed',
                desc: $exception->getMessage(),
            );
        }

        return StandardApiResponse::ok(
            request: $request,
            title: 'Parent Link Invitations Retrieved',
            desc: 'Scoped parent-student link invitations retrieved successfully.',
            data: $result,
        );
    }

    public function verify(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'parent_user_id' => ['required', 'integer', 'min:1'],
            'student_id' => ['required', 'integer', 'min:1'],
        ]);

        $parentUserId = (int) $validated['parent_user_id'];
        $studentId = (int) $validated['student_id'];
        $isInternalService = $request->attributes->get('attendchain_internal_service') === true;

        if (! $isInternalService) {
            $actor = $request->user();
            if ($actor === null) {
                return StandardApiResponse::error(
                    request: $request,
                    status: 401,
                    title: 'Unauthenticated',
                    desc: 'Authentication is required to verify parent-student links.',
                );
            }

            $role = $this->userAccessGateway->resolveRole($actor);
            $allowed = in_array($role, ['faculty_admin', 'admin'], true)
                || ($role === 'parent' && (int) $actor->id === $parentUserId);

            if (! $allowed) {
                return StandardApiResponse::error(
                    request: $request,
                    status: 403,
                    title: 'Forbidden',
                    desc: 'You are not authorized to verify this parent-student relationship.',
                );
            }
        }

        $verification = $this->parentLinkService->verifyParentLink($parentUserId, $studentId);

        return StandardApiResponse::ok(
            request: $request,
            title: 'Parent Link Verified',
            desc: 'Parent-student link authorization status verified successfully.',
            data: $verification,
        );
    }

    public function createInvitation(CreateParentInvitationRequest $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();
        $role = $this->userAccessGateway->resolveRole($actor);

        if (in_array($role, ['faculty_admin', 'admin'], true)) {
            if (empty($validated['student_id'])) {
                throw ValidationException::withMessages([
                    'student_id' => ['The student_id field is required when an administrator creates an invitation.'],
                ]);
            }

            $student = Student::query()->findOrFail((int) $validated['student_id']);
        } elseif ($role === 'student') {
            if (! empty($validated['student_id'])) {
                $student = Student::query()->findOrFail((int) $validated['student_id']);
            } else {
                $student = $actor->student;
                if ($student === null) {
                    return StandardApiResponse::error(
                        request: $request,
                        status: 404,
                        title: 'Student Profile Not Found',
                        desc: 'No student profile is associated with the authenticated account.',
                    );
                }
            }
        } else {
            return StandardApiResponse::error(
                request: $request,
                status: 403,
                title: 'Forbidden',
                desc: 'Only students and faculty administrators may generate parent link invitations.',
            );
        }

        Gate::authorize('createParentInvitation', [User::class, $student]);

        $requestId = StandardApiResponse::resolveRequestId($request);
        $created = $this->parentLinkService->createInvitation(
            actor: $actor,
            student: $student,
            parentEmail: isset($validated['parent_email']) ? (string) $validated['parent_email'] : null,
            ttlMinutes: isset($validated['ttl_minutes']) ? (int) $validated['ttl_minutes'] : null,
            ip: $request->ip(),
            ua: $request->userAgent(),
            requestId: $requestId,
        );

        return StandardApiResponse::created(
            request: $request,
            title: 'Parent Link Invitation Created',
            desc: 'Single-use parent link invitation created. Record the invite_code now; it is displayed only once.',
            data: [
                'invitation' => (new ParentLinkInvitationResource($created['invitation']))->resolve($request),
                'invite_code' => $created['plain_code'],
            ],
        );
    }

    public function acceptInvitation(AcceptParentInvitationRequest $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        Gate::authorize('acceptParentInvitation', User::class);

        $validated = $request->validated();
        $requestId = StandardApiResponse::resolveRequestId($request);

        try {
            $result = $this->parentLinkService->acceptInvitation(
                parentUser: $actor,
                plainCode: (string) $validated['invite_code'],
                ip: $request->ip(),
                ua: $request->userAgent(),
                requestId: $requestId,
            );
        } catch (DomainException $exception) {
            $status = in_array((int) $exception->getCode(), [403, 404, 409, 410], true)
                ? (int) $exception->getCode()
                : 409;

            return StandardApiResponse::error(
                request: $request,
                status: $status,
                title: 'Invitation Redemption Failed',
                desc: $exception->getMessage(),
            );
        }

        /** @var Student $student */
        $student = $result['student'];

        return StandardApiResponse::ok(
            request: $request,
            title: 'Parent Link Established',
            desc: 'Invitation redeemed and parent-student link established successfully.',
            data: [
                'invitation' => (new ParentLinkInvitationResource($result['invitation']))->resolve($request),
                'student' => [
                    'id' => (int) $student->id,
                    'student_number' => $student->student_number,
                    'name' => $student->name,
                    'email' => $student->user?->email,
                ],
                'parent_user_id' => (int) $result['parent_user_id'],
                'linked' => true,
                'notifications' => $result['notifications'],
            ],
        );
    }

    public function revokeInvitation(Request $request, ParentLinkInvitation $invitation): JsonResponse
    {
        Gate::authorize('revokeParentInvitation', [User::class, $invitation]);

        /** @var User $actor */
        $actor = $request->user();
        $requestId = StandardApiResponse::resolveRequestId($request);

        try {
            $revoked = $this->parentLinkService->revokeInvitation(
                actor: $actor,
                invitation: $invitation,
                ip: $request->ip(),
                ua: $request->userAgent(),
                requestId: $requestId,
            );
        } catch (DomainException $exception) {
            $status = in_array((int) $exception->getCode(), [403, 404, 409, 410], true)
                ? (int) $exception->getCode()
                : 409;

            return StandardApiResponse::error(
                request: $request,
                status: $status,
                title: 'Invitation Revocation Failed',
                desc: $exception->getMessage(),
            );
        }

        return StandardApiResponse::ok(
            request: $request,
            title: 'Parent Link Invitation Revoked',
            desc: 'Parent link invitation has been revoked and recorded in the audit ledger.',
            data: (new ParentLinkInvitationResource($revoked))->resolve($request),
        );
    }

    public function revoke(Request $request, Student $student): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $role = $this->userAccessGateway->resolveRole($actor);

        if ($role === 'parent') {
            if ($request->filled('parent_user_id') && $request->integer('parent_user_id') !== (int) $actor->id) {
                return StandardApiResponse::error(
                    request: $request,
                    status: 403,
                    title: 'Forbidden',
                    desc: 'Parent accounts may only revoke their own link to a student.',
                );
            }

            $parentUser = $actor;
        } elseif ($role === 'student' || in_array($role, ['faculty_admin', 'admin'], true)) {
            $validated = $request->validate([
                'parent_user_id' => ['required', 'integer', 'exists:users,id'],
            ]);

            $parentUser = User::query()->findOrFail((int) $validated['parent_user_id']);
        } else {
            return StandardApiResponse::error(
                request: $request,
                status: 403,
                title: 'Forbidden',
                desc: 'You are not authorized to revoke parent-student links.',
            );
        }

        Gate::authorize('revokeParentLink', [User::class, $student, $parentUser]);

        $requestId = StandardApiResponse::resolveRequestId($request);

        try {
            $this->parentLinkService->revokeLink(
                actor: $actor,
                parentUser: $parentUser,
                student: $student,
                ip: $request->ip(),
                ua: $request->userAgent(),
                requestId: $requestId,
            );
        } catch (DomainException $exception) {
            $status = in_array((int) $exception->getCode(), [403, 404, 409], true)
                ? (int) $exception->getCode()
                : 409;

            return StandardApiResponse::error(
                request: $request,
                status: $status,
                title: 'Link Revocation Failed',
                desc: $exception->getMessage(),
            );
        }

        return StandardApiResponse::ok(
            request: $request,
            title: 'Parent Link Revoked',
            desc: 'Parent-student link has been revoked and logged to the audit ledger.',
            data: [
                'parent_user_id' => (int) $parentUser->id,
                'student_id' => (int) $student->id,
                'linked' => false,
            ],
        );
    }
}
