<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking
 * Description: Manages cryptographically random, SHA-256 hashed single-use parent-student link invitations,
 *              transactional redemption, link revocation, inter-module link verification, and Module 5/6 integration.
 */

namespace App\Services\Users;

use App\Contracts\Integration\UserAccessGatewayInterface;
use App\Enums\UserStatus;
use App\Models\NotificationRecord;
use App\Models\ParentLinkInvitation;
use App\Models\Student;
use App\Models\User;
use App\Patterns\Facade\AuditManagementFacade;
use App\Services\Integration\NotificationServiceClient;
use DateTimeInterface;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class ParentLinkService
{
    public function __construct(
        private readonly AuditManagementFacade $auditFacade,
        private readonly NotificationServiceClient $notificationClient,
        private readonly UserAccessGatewayInterface $userAccessGateway,
    ) {
    }

    /**
     * Generate a CSPRNG single-use invitation code, storing ONLY its SHA-256 hash in the database.
     *
     * @return array{invitation: ParentLinkInvitation, plain_code: string}
     */
    public function createInvitation(
        User $actor,
        Student $student,
        ?string $parentEmail = null,
        ?int $ttlMinutes = null,
        ?string $ip = null,
        ?string $ua = null,
        ?string $requestId = null
    ): array {
        $defaultTtl = (int) config('audit_user.security.parent_invite_ttl_minutes', 60);
        $resolvedTtl = min(10080, max(5, $ttlMinutes ?? $defaultTtl));

        $plainCode = 'ATT-'.strtoupper(bin2hex(random_bytes(6)));
        $normalizedCode = strtoupper(trim($plainCode));
        $codeHash = hash('sha256', $normalizedCode);
        $codePrefix = substr($normalizedCode, 0, 8);

        $normalizedParentEmail = ($parentEmail !== null && trim($parentEmail) !== '')
            ? strtolower(trim($parentEmail))
            : null;

        $invitation = ParentLinkInvitation::query()->create([
            'student_id' => $student->id,
            'created_by_user_id' => $actor->id,
            'parent_email' => $normalizedParentEmail,
            'code_hash' => $codeHash,
            'code_prefix' => $codePrefix,
            'status' => ParentLinkInvitation::STATUS_PENDING,
            'expires_at' => now()->addMinutes($resolvedTtl),
        ]);

        $invitation->load(['student.user', 'creator']);

        $this->auditFacade->recordAuditEvent(
            actor: $actor,
            module: 'users',
            eventType: 'parent_link_invitation_created',
            action: sprintf(
                'Created parent link invitation (%s****) for student %s',
                $codePrefix,
                $student->student_number
            ),
            payload: [
                'invitation_id' => $invitation->id,
                'student_id' => $student->id,
                'student_number' => $student->student_number,
                'code_prefix' => $codePrefix,
                'restricted_parent_email' => $normalizedParentEmail,
                'ttl_minutes' => $resolvedTtl,
                'expires_at' => $invitation->expires_at?->toIso8601String(),
            ],
            ipAddress: $ip,
            userAgent: $ua,
            requestId: $requestId,
            anchorOnBlockchain: true,
            generateAiSummary: true,
        );

        if ($normalizedParentEmail !== null) {
            $targetParent = $this->findUserByEmailQuietly($normalizedParentEmail);
            if ($targetParent !== null) {
                $expiresAtIso = $this->formatUtcIso($invitation->expires_at);
                $studentName = $invitation->student?->name ?? $student->name;

                $this->dispatchLinkConfirmation(
                    recipientUserId: (int) $targetParent->id,
                    studentId: (int) $student->id,
                    subject: 'Parent-Student Link Invitation Generated',
                    message: sprintf(
                        'A parent-student link invitation was generated for student %s (%s). Please enter the single-use invitation code shared by the student before %s.',
                        $studentName,
                        $student->student_number,
                        $expiresAtIso ?? 'it expires'
                    ),
                    metadata: [
                        'sub_event' => 'parent_link_invitation_created',
                        'invitation_id' => (int) $invitation->id,
                        'code_prefix' => $codePrefix,
                        'student_id' => (int) $student->id,
                        'student_number' => $student->student_number,
                        'expires_at' => $expiresAtIso,
                    ],
                    requestId: $requestId,
                );
            }
        }

        return [
            'invitation' => $invitation,
            'plain_code' => $plainCode,
        ];
    }

    /**
     * Redeem a single-use invitation code inside a row-locked transaction, attach parent-student link,
     * audit via Module 6, and dispatch confirmation alerts via Module 5.
     *
     * @return array<string, mixed>
     */
    public function acceptInvitation(
        User $parentUser,
        string $plainCode,
        ?string $ip = null,
        ?string $ua = null,
        ?string $requestId = null
    ): array {
        if ($this->userAccessGateway->resolveRole($parentUser) !== 'parent') {
            throw new DomainException('Only parent accounts can redeem parent-student link invitations.', 403);
        }

        $normalizedCode = strtoupper(trim($plainCode));
        $codeHash = hash('sha256', $normalizedCode);

        $outcome = DB::transaction(function () use ($parentUser, $codeHash): array {
            /** @var ParentLinkInvitation|null $invitation */
            $invitation = ParentLinkInvitation::query()
                ->where('code_hash', $codeHash)
                ->lockForUpdate()
                ->first();

            if ($invitation === null) {
                throw new DomainException('Invitation code is invalid or does not exist.', 404);
            }

            if ($invitation->status === ParentLinkInvitation::STATUS_REVOKED || $invitation->revoked_at !== null) {
                throw new DomainException('This invitation code has been revoked.', 409);
            }

            if ($invitation->status === ParentLinkInvitation::STATUS_ACCEPTED || $invitation->accepted_at !== null) {
                throw new DomainException('This invitation code has already been redeemed.', 409);
            }

            if ($invitation->status !== ParentLinkInvitation::STATUS_PENDING) {
                throw new DomainException('This invitation code is no longer active.', 409);
            }

            if ($invitation->isExpired()) {
                $invitation->update(['status' => ParentLinkInvitation::STATUS_EXPIRED]);

                return ['expired' => true, 'invitation' => $invitation];
            }

            if ($invitation->parent_email !== null
                && strcasecmp($invitation->parent_email, (string) $parentUser->email) !== 0) {
                throw new DomainException('This invitation code is restricted to a different parent email address.', 403);
            }

            $parentUser->children()->syncWithoutDetaching([$invitation->student_id]);

            $invitation->update([
                'status' => ParentLinkInvitation::STATUS_ACCEPTED,
                'accepted_by_parent_user_id' => $parentUser->id,
                'accepted_at' => now(),
            ]);

            $invitation->load([
                'student.user',
                'student.cohort.programme.faculty',
                'creator',
                'acceptedByParent',
            ]);

            return ['expired' => false, 'invitation' => $invitation];
        });

        if ($outcome['expired'] === true) {
            throw new DomainException('This invitation code has expired.', 410);
        }

        /** @var ParentLinkInvitation $invitation */
        $invitation = $outcome['invitation'];
        /** @var Student $student */
        $student = $invitation->student;

        $this->auditFacade->recordAuditEvent(
            actor: $parentUser,
            module: 'users',
            eventType: 'parent_link_accepted',
            action: sprintf(
                'Parent %s linked to student %s via invitation %s****',
                $parentUser->email,
                $student->student_number,
                $invitation->code_prefix
            ),
            payload: [
                'invitation_id' => $invitation->id,
                'parent_user_id' => $parentUser->id,
                'parent_email' => $parentUser->email,
                'student_id' => $student->id,
                'student_number' => $student->student_number,
                'code_prefix' => $invitation->code_prefix,
            ],
            ipAddress: $ip,
            userAgent: $ua,
            requestId: $requestId,
            anchorOnBlockchain: true,
            generateAiSummary: true,
        );

        $notifications = [
            'parent' => $this->dispatchLinkConfirmation(
                recipientUserId: (int) $parentUser->id,
                studentId: (int) $student->id,
                subject: 'Parent-Student Account Link Confirmed',
                message: sprintf(
                    'Your parent account (%s) is now linked to student %s (%s). You may now view their attendance and alerts in the Parent Portal.',
                    $parentUser->email,
                    $student->name,
                    $student->student_number
                ),
                metadata: [
                    'sub_event' => 'parent_student_linked',
                    'invitation_id' => $invitation->id,
                    'parent_user_id' => $parentUser->id,
                    'student_id' => $student->id,
                    'student_number' => $student->student_number,
                ],
                requestId: $requestId,
            ),
            'student' => null,
        ];

        if ($student->user_id !== null) {
            $notifications['student'] = $this->dispatchLinkConfirmation(
                recipientUserId: (int) $student->user_id,
                studentId: (int) $student->id,
                subject: 'Parent Account Linked to Your Student Profile',
                message: sprintf(
                    'Parent account %s (%s) has successfully linked to your AttendChain student profile (%s). If you did not authorize this, revoke the link immediately.',
                    $parentUser->name,
                    $parentUser->email,
                    $student->student_number
                ),
                metadata: [
                    'sub_event' => 'parent_student_linked',
                    'invitation_id' => $invitation->id,
                    'parent_user_id' => $parentUser->id,
                    'parent_email' => $parentUser->email,
                    'student_id' => $student->id,
                ],
                requestId: $requestId,
            );
        }

        return [
            'invitation' => $invitation,
            'student' => $student,
            'parent_user_id' => (int) $parentUser->id,
            'linked' => true,
            'notifications' => $notifications,
        ];
    }

    /**
     * Revoke an active parent-student link invitation inside a row-locked transaction and audit via Module 6.
     */
    public function revokeInvitation(
        User $actor,
        ParentLinkInvitation $invitation,
        ?string $ip = null,
        ?string $ua = null,
        ?string $requestId = null
    ): ParentLinkInvitation {
        $outcome = DB::transaction(static function () use ($invitation): array {
            /** @var ParentLinkInvitation $locked */
            $locked = ParentLinkInvitation::query()
                ->whereKey($invitation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === ParentLinkInvitation::STATUS_REVOKED || $locked->revoked_at !== null) {
                throw new DomainException('This invitation has already been revoked.', 409);
            }

            if ($locked->status === ParentLinkInvitation::STATUS_ACCEPTED || $locked->accepted_at !== null) {
                throw new DomainException('Cannot revoke an invitation that has already been redeemed.', 409);
            }

            if ($locked->status === ParentLinkInvitation::STATUS_EXPIRED || $locked->isExpired()) {
                if ($locked->status !== ParentLinkInvitation::STATUS_EXPIRED) {
                    $locked->update(['status' => ParentLinkInvitation::STATUS_EXPIRED]);
                }

                return ['expired' => true, 'invitation' => $locked];
            }

            if ($locked->status !== ParentLinkInvitation::STATUS_PENDING) {
                throw new DomainException('This invitation is no longer active.', 409);
            }

            $locked->update([
                'status' => ParentLinkInvitation::STATUS_REVOKED,
                'revoked_at' => now(),
            ]);

            return ['expired' => false, 'invitation' => $locked];
        });

        if ($outcome['expired'] === true) {
            throw new DomainException('This invitation has already expired.', 410);
        }

        /** @var ParentLinkInvitation $revoked */
        $revoked = $outcome['invitation']->fresh(['student.user', 'creator']) ?? $outcome['invitation'];
        $studentLabel = $revoked->student?->student_number ?? ('#'.(int) $revoked->student_id);

        $this->auditFacade->recordAuditEvent(
            actor: $actor,
            module: 'users',
            eventType: 'parent_link_invitation_revoked',
            action: sprintf(
                'Revoked parent link invitation (%s****) for student %s',
                $revoked->code_prefix,
                $studentLabel
            ),
            payload: [
                'invitation_id' => (int) $revoked->id,
                'student_id' => (int) $revoked->student_id,
                'student_number' => $revoked->student?->student_number,
                'code_prefix' => $revoked->code_prefix,
                'revoked_by_user_id' => (int) $actor->id,
                'revoked_at' => $revoked->revoked_at?->toIso8601String(),
            ],
            ipAddress: $ip,
            userAgent: $ua,
            requestId: $requestId,
            anchorOnBlockchain: true,
            generateAiSummary: true,
        );

        $targetParent = $this->findUserByEmailQuietly($revoked->parent_email);
        if ($targetParent !== null) {
            $studentName = $revoked->student?->name ?? $studentLabel;

            $this->dispatchLinkConfirmation(
                recipientUserId: (int) $targetParent->id,
                studentId: (int) $revoked->student_id,
                subject: 'Parent-Student Link Invitation Cancelled',
                message: sprintf(
                    'The pending parent-student link invitation (%s****) for student %s (%s) was cancelled and can no longer be redeemed.',
                    $revoked->code_prefix,
                    $studentName,
                    $studentLabel
                ),
                metadata: [
                    'sub_event' => 'parent_link_invitation_revoked',
                    'invitation_id' => (int) $revoked->id,
                    'code_prefix' => $revoked->code_prefix,
                    'student_id' => (int) $revoked->student_id,
                    'student_number' => $revoked->student?->student_number,
                    'revoked_at' => $this->formatUtcIso($revoked->revoked_at),
                ],
                requestId: $requestId,
            );
        }

        return $revoked;
    }

    /**
     * Revoke an active parent-student link from parent_student and record the action in Module 6.
     */
    public function revokeLink(
        User $actor,
        User $parentUser,
        Student $student,
        ?string $ip = null,
        ?string $ua = null,
        ?string $requestId = null
    ): void {
        $isLinked = $parentUser->children()->where('students.id', $student->id)->exists();
        if (! $isLinked) {
            throw new DomainException('No active parent-student link exists for the specified parent and student.', 404);
        }

        DB::transaction(static function () use ($parentUser, $student): void {
            $parentUser->children()->detach($student->id);
        });

        $student->loadMissing('user:id,name,email');

        $this->auditFacade->recordAuditEvent(
            actor: $actor,
            module: 'users',
            eventType: 'parent_link_revoked',
            action: sprintf(
                'Revoked parent-student link between %s and student %s',
                $parentUser->email,
                $student->student_number
            ),
            payload: [
                'parent_user_id' => $parentUser->id,
                'parent_email' => $parentUser->email,
                'student_id' => $student->id,
                'student_number' => $student->student_number,
                'revoked_by_user_id' => $actor->id,
            ],
            ipAddress: $ip,
            userAgent: $ua,
            requestId: $requestId,
            anchorOnBlockchain: true,
            generateAiSummary: true,
        );

        $actorRole = $this->userAccessGateway->resolveRole($actor);
        $actorRoleLabel = match ($actorRole) {
            'faculty_admin', 'admin' => 'a faculty administrator',
            'student' => 'the student',
            'parent' => 'the parent',
            default => 'an authorized user',
        };

        $this->dispatchLinkConfirmation(
            recipientUserId: (int) $parentUser->id,
            studentId: (int) $student->id,
            subject: 'Parent-Student Account Link Revoked',
            message: sprintf(
                'Your parent-student link with student %s (%s) was revoked by %s (%s).',
                $student->name,
                $student->student_number,
                $actorRoleLabel,
                $actorRole
            ),
            metadata: [
                'sub_event' => 'parent_student_link_revoked',
                'parent_user_id' => (int) $parentUser->id,
                'student_id' => (int) $student->id,
                'student_number' => $student->student_number,
                'initiated_by_role' => $actorRole,
            ],
            requestId: $requestId,
        );

        if ($student->user_id !== null) {
            $this->dispatchLinkConfirmation(
                recipientUserId: (int) $student->user_id,
                studentId: (int) $student->id,
                subject: 'Parent Account Unlinked from Your Student Profile',
                message: sprintf(
                    'The parent-student link between parent %s (%s) and your student profile (%s) was revoked by %s (%s).',
                    $parentUser->name,
                    $parentUser->email,
                    $student->student_number,
                    $actorRoleLabel,
                    $actorRole
                ),
                metadata: [
                    'sub_event' => 'parent_student_link_revoked',
                    'parent_user_id' => (int) $parentUser->id,
                    'parent_email' => $parentUser->email,
                    'student_id' => (int) $student->id,
                    'initiated_by_role' => $actorRole,
                ],
                requestId: $requestId,
            );
        }
    }

    /**
     * List parent-student link invitations scoped strictly to the actor's role with effective expiry handling.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function listInvitations(User $actor, array $filters = []): array
    {
        $role = $this->userAccessGateway->resolveRole($actor);
        $perPage = min(50, max(1, (int) ($filters['per_page'] ?? 15)));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $now = now();

        $requestedStudentId = isset($filters['student_id']) && (int) $filters['student_id'] > 0
            ? (int) $filters['student_id']
            : null;
        $requestedStatus = isset($filters['status']) && is_string($filters['status']) && trim($filters['status']) !== ''
            ? strtolower(trim($filters['status']))
            : null;
        $requestedParentEmail = isset($filters['parent_email']) && is_string($filters['parent_email']) && trim($filters['parent_email']) !== ''
            ? strtolower(trim($filters['parent_email']))
            : null;

        $query = ParentLinkInvitation::query()
            ->with(['student.user:id,name,email', 'creator:id,name,email'])
            ->orderByDesc('id');

        if ($role === 'student') {
            $ownStudentId = $actor->student()->value('id');

            if ($requestedStudentId !== null && ($ownStudentId === null || $requestedStudentId !== (int) $ownStudentId)) {
                throw new DomainException('Students may only view parent-link invitations for their own student profile.', 403);
            }

            if ($ownStudentId === null) {
                $query->whereKey(-1);
            } else {
                $query->where('student_id', (int) $ownStudentId);
            }

            if ($requestedParentEmail !== null) {
                $escaped = addcslashes($requestedParentEmail, '%_\\');
                $query->whereRaw('LOWER(parent_email) LIKE ?', ['%'.$escaped.'%']);
            }
        } elseif ($role === 'parent') {
            $parentEmailLower = strtolower(trim((string) $actor->email));

            $query->where(static function (Builder $builder) use ($actor, $parentEmailLower): void {
                $builder->whereRaw('LOWER(parent_email) = ?', [$parentEmailLower])
                    ->orWhere('accepted_by_parent_user_id', (int) $actor->id);
            });

            if ($requestedStudentId !== null) {
                $query->where('student_id', $requestedStudentId);
            }

            if ($requestedParentEmail !== null) {
                $escaped = addcslashes($requestedParentEmail, '%_\\');
                $query->whereRaw('LOWER(parent_email) LIKE ?', ['%'.$escaped.'%']);
            }
        } elseif (in_array($role, ['faculty_admin', 'admin'], true)) {
            if ($requestedStudentId !== null) {
                $query->where('student_id', $requestedStudentId);
            }

            if ($requestedParentEmail !== null) {
                $escaped = addcslashes($requestedParentEmail, '%_\\');
                $query->whereRaw('LOWER(parent_email) LIKE ?', ['%'.$escaped.'%']);
            }
        } else {
            throw new DomainException('You are not authorized to view parent-link invitations.', 403);
        }

        if ($requestedStatus === ParentLinkInvitation::STATUS_PENDING) {
            $query->where('status', ParentLinkInvitation::STATUS_PENDING)
                ->where('expires_at', '>', $now)
                ->whereNull('revoked_at')
                ->whereNull('accepted_at');
        } elseif ($requestedStatus === ParentLinkInvitation::STATUS_EXPIRED) {
            $query->where(static function (Builder $builder) use ($now): void {
                $builder->where('status', ParentLinkInvitation::STATUS_EXPIRED)
                    ->orWhere(static function (Builder $pendingExpired) use ($now): void {
                        $pendingExpired->where('status', ParentLinkInvitation::STATUS_PENDING)
                            ->where('expires_at', '<=', $now);
                    });
            });
        } elseif (in_array($requestedStatus, [ParentLinkInvitation::STATUS_ACCEPTED, ParentLinkInvitation::STATUS_REVOKED], true)) {
            $query->where('status', $requestedStatus);
        }

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        $invitations = collect($paginator->items())
            ->map(function (ParentLinkInvitation $invitation) use ($now): array {
                $rawStatus = (string) $invitation->status;
                $isEffectiveExpired = $rawStatus === ParentLinkInvitation::STATUS_PENDING
                    && $invitation->expires_at !== null
                    && $invitation->expires_at->lessThanOrEqualTo($now);
                $effectiveStatus = $isEffectiveExpired
                    ? ParentLinkInvitation::STATUS_EXPIRED
                    : $rawStatus;

                return [
                    'id' => (int) $invitation->id,
                    'student_id' => (int) $invitation->student_id,
                    'student_number' => $invitation->student?->student_number,
                    'student_name' => $invitation->student?->name,
                    'parent_email' => $invitation->parent_email,
                    'code_prefix' => $invitation->code_prefix,
                    'masked_code' => $invitation->code_prefix.'********',
                    'status' => $effectiveStatus,
                    'raw_status' => $rawStatus,
                    'expires_at' => $this->formatUtcIso($invitation->expires_at),
                    'accepted_at' => $this->formatUtcIso($invitation->accepted_at),
                    'revoked_at' => $this->formatUtcIso($invitation->revoked_at),
                    'created_at' => $this->formatUtcIso($invitation->created_at),
                    'created_by_user_id' => (int) $invitation->created_by_user_id,
                    'accepted_by_parent_user_id' => $invitation->accepted_by_parent_user_id !== null
                        ? (int) $invitation->accepted_by_parent_user_id
                        : null,
                ];
            })
            ->values()
            ->all();

        return [
            'invitations' => $invitations,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ];
    }

    /**
     * Directly link an active parent user to a student as an administrator, recording audit & fail-soft alerts.
     *
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    public function createDirectLink(
        User $actor,
        int $parentUserId,
        int $studentId,
        ?string $note = null,
        array $meta = []
    ): array {
        $actorRole = $this->userAccessGateway->resolveRole($actor);
        if (! in_array($actorRole, ['faculty_admin', 'admin'], true)) {
            throw new DomainException('Only faculty administrators may create direct parent-student links.', 403);
        }

        $parentUser = User::query()->find($parentUserId);
        if ($parentUser === null) {
            throw ValidationException::withMessages([
                'parent_user_id' => ['Selected parent account was not found.'],
            ]);
        }

        if ($this->userAccessGateway->resolveRole($parentUser) !== 'parent') {
            throw ValidationException::withMessages([
                'parent_user_id' => ['Selected user account must have the parent role.'],
            ]);
        }

        $parentStatus = $parentUser->status instanceof UserStatus
            ? $parentUser->status->value
            : (string) ($parentUser->getRawOriginal('status') ?? '');
        if ($parentStatus !== UserStatus::Active->value) {
            throw ValidationException::withMessages([
                'parent_user_id' => ['Selected parent account must be active before linking to a student.'],
            ]);
        }

        $student = Student::query()
            ->with(['user:id,name,email,status', 'cohort.programme.faculty'])
            ->find($studentId);
        if ($student === null) {
            throw ValidationException::withMessages([
                'student_id' => ['Selected student record was not found.'],
            ]);
        }

        $sanitizedNote = $note !== null && trim(strip_tags($note)) !== ''
            ? mb_substr(trim(strip_tags($note)), 0, 255)
            : null;

        $linkedAt = now();

        DB::transaction(static function () use ($parentUser, $student, $linkedAt): void {
            $alreadyLinked = DB::table('parent_student')
                ->where('parent_user_id', (int) $parentUser->id)
                ->where('student_id', (int) $student->id)
                ->lockForUpdate()
                ->exists();

            if ($alreadyLinked) {
                throw new DomainException('This parent account is already linked to the specified student.', 409);
            }

            $parentUser->children()->attach((int) $student->id, [
                'created_at' => $linkedAt,
                'updated_at' => $linkedAt,
            ]);
        });

        $requestId = isset($meta['request_id']) && is_string($meta['request_id']) ? $meta['request_id'] : null;

        $this->auditFacade->recordAuditEvent(
            actor: $actor,
            module: 'user_management',
            eventType: 'parent_link.created_by_admin',
            action: sprintf(
                'Admin %s linked parent %s to student %s',
                $actor->email,
                $parentUser->email,
                $student->student_number
            ),
            payload: [
                'parent_user_id' => (int) $parentUser->id,
                'parent_email' => $parentUser->email,
                'student_id' => (int) $student->id,
                'student_number' => $student->student_number,
                'created_by_user_id' => (int) $actor->id,
                'note' => $sanitizedNote,
                'linked_at' => $this->formatUtcIso($linkedAt),
            ],
            ipAddress: isset($meta['ip']) && is_string($meta['ip']) ? $meta['ip'] : null,
            userAgent: isset($meta['ua']) && is_string($meta['ua']) ? $meta['ua'] : null,
            requestId: $requestId,
            anchorOnBlockchain: true,
            generateAiSummary: true,
        );

        $notifications = [
            'parent' => $this->dispatchLinkConfirmation(
                recipientUserId: (int) $parentUser->id,
                studentId: (int) $student->id,
                subject: 'Parent-Student Account Link Confirmed',
                message: sprintf(
                    'Your parent account (%s) has been linked to student %s (%s) by a faculty administrator. You may now view their attendance and alerts in the Parent Portal.',
                    $parentUser->email,
                    $student->name,
                    $student->student_number
                ),
                metadata: [
                    'sub_event' => 'parent_student_linked_by_admin',
                    'parent_user_id' => (int) $parentUser->id,
                    'student_id' => (int) $student->id,
                    'student_number' => $student->student_number,
                    'note' => $sanitizedNote,
                ],
                requestId: $requestId,
            ),
            'student' => null,
        ];

        if ($student->user_id !== null) {
            $notifications['student'] = $this->dispatchLinkConfirmation(
                recipientUserId: (int) $student->user_id,
                studentId: (int) $student->id,
                subject: 'Parent Account Linked to Your Student Profile',
                message: sprintf(
                    'Parent account %s (%s) has been linked to your AttendChain student profile (%s) by a faculty administrator.',
                    $parentUser->name,
                    $parentUser->email,
                    $student->student_number
                ),
                metadata: [
                    'sub_event' => 'parent_student_linked_by_admin',
                    'parent_user_id' => (int) $parentUser->id,
                    'parent_email' => $parentUser->email,
                    'student_id' => (int) $student->id,
                    'note' => $sanitizedNote,
                ],
                requestId: $requestId,
            );
        }

        return [
            'linked' => true,
            'parent_user_id' => (int) $parentUser->id,
            'parent_name' => $parentUser->name,
            'parent_email' => $parentUser->email,
            'student_id' => (int) $student->id,
            'student_number' => $student->student_number,
            'student_name' => $student->name,
            'note' => $sanitizedNote,
            'linked_at' => $this->formatUtcIso($linkedAt),
            'student' => [
                'id' => (int) $student->id,
                'student_number' => $student->student_number,
                'name' => $student->name,
                'email' => $student->user?->email,
            ],
            'notifications' => $notifications,
        ];
    }

    /**
     * Retrieve parent-student links scoped strictly to the actor's role (or inter-module service query).
     *
     * @return array<string, mixed>
     */
    public function listParentLinksForUser(
        ?User $actor,
        ?int $parentUserId = null,
        ?int $studentId = null,
        bool $isInternalService = false
    ): array {
        $role = $isInternalService
            ? 'internal_service'
            : ($actor !== null ? $this->userAccessGateway->resolveRole($actor) : 'guest');

        if ($role === 'parent' && $actor !== null) {
            return $this->buildParentLinksPayload($actor, 'parent');
        }

        if ($role === 'student' && $actor !== null) {
            $student = $actor->student()
                ->with(['parents:id,name,email,status', 'cohort.programme.faculty'])
                ->first();

            if ($student === null) {
                return [
                    'scope' => 'student',
                    'student_id' => null,
                    'linked_parents' => [],
                    'invitations' => collect(),
                ];
            }

            return $this->buildStudentLinksPayload($student, 'student');
        }

        if (in_array($role, ['faculty_admin', 'admin', 'internal_service'], true)) {
            $hasParentFilter = $parentUserId !== null && $parentUserId > 0;
            $hasStudentFilter = $studentId !== null && $studentId > 0;

            if ($hasParentFilter && $hasStudentFilter) {
                $parent = User::query()->find($parentUserId);
                $matchedChild = $parent !== null
                    ? $parent->children()
                        ->with(['user:id,name,email,status', 'cohort.programme.faculty'])
                        ->where('students.id', $studentId)
                        ->first()
                    : null;

                $links = [];
                $linkedStudentIds = [];
                $linkedStudents = [];
                $linkedParents = [];

                if ($parent !== null && $matchedChild !== null) {
                    $linkedAt = $this->formatUtcIso($matchedChild->pivot?->created_at ?? null);
                    $links[] = [
                        'parent_user_id' => (int) $parent->id,
                        'parent_name' => $parent->name,
                        'parent_email' => $parent->email,
                        'student_id' => (int) $matchedChild->id,
                        'student_number' => $matchedChild->student_number,
                        'student_name' => $matchedChild->name,
                        'programme_code' => $matchedChild->cohort?->programme?->code,
                        'faculty_code' => $matchedChild->cohort?->programme?->faculty?->code,
                        'linked_at' => $linkedAt,
                    ];
                    $linkedStudentIds[] = (int) $matchedChild->id;
                    $linkedStudents[] = $this->formatLinkedStudentItem($matchedChild);
                    $linkedParents[] = [
                        'parent_user_id' => (int) $parent->id,
                        'name' => $parent->name,
                        'email' => $parent->email,
                        'status' => $parent->status?->value,
                        'linked_at' => $linkedAt,
                    ];
                }

                return [
                    'scope' => $role,
                    'parent_user_id' => $parentUserId,
                    'student_id' => $studentId,
                    'total_links' => count($links),
                    'links' => $links,
                    'linked_student_ids' => $linkedStudentIds,
                    'linked_students' => $linkedStudents,
                    'linked_parents' => $linkedParents,
                ];
            }

            if ($hasParentFilter) {
                $parent = User::query()->find($parentUserId);
                if ($parent === null) {
                    return [
                        'scope' => $role,
                        'parent_user_id' => $parentUserId,
                        'linked_student_ids' => [],
                        'linked_students' => [],
                    ];
                }

                return $this->buildParentLinksPayload($parent, $role);
            }

            if ($hasStudentFilter) {
                $student = Student::query()
                    ->with(['parents:id,name,email,status', 'cohort.programme.faculty'])
                    ->find($studentId);

                if ($student === null) {
                    return [
                        'scope' => $role,
                        'student_id' => $studentId,
                        'linked_parents' => [],
                        'invitations' => collect(),
                    ];
                }

                return $this->buildStudentLinksPayload($student, $role);
            }

            $parentsWithChildren = User::query()
                ->where('role', 'parent')
                ->whereHas('children')
                ->with(['children.user:id,name,email,status', 'children.cohort.programme.faculty'])
                ->orderBy('id')
                ->get();

            $links = [];
            foreach ($parentsWithChildren as $parent) {
                foreach ($parent->children as $child) {
                    $links[] = [
                        'parent_user_id' => (int) $parent->id,
                        'parent_name' => $parent->name,
                        'parent_email' => $parent->email,
                        'student_id' => (int) $child->id,
                        'student_number' => $child->student_number,
                        'student_name' => $child->name,
                        'programme_code' => $child->cohort?->programme?->code,
                        'faculty_code' => $child->cohort?->programme?->faculty?->code,
                        'linked_at' => $this->formatUtcIso($child->pivot?->created_at ?? null),
                    ];
                }
            }

            return [
                'scope' => $role,
                'total_links' => count($links),
                'links' => $links,
                'pending_invitations_count' => ParentLinkInvitation::query()->activePending()->count(),
            ];
        }

        return [
            'scope' => $role,
            'linked_students' => [],
            'linked_parents' => [],
        ];
    }

    /**
     * Verify whether a specific parent user is actively linked to a specific student.
     *
     * @return array<string, mixed>
     */
    public function verifyParentLink(int $parentUserId, int $studentId): array
    {
        $parent = User::query()->find($parentUserId);
        $student = Student::query()->find($studentId);

        $linked = false;
        if ($parent !== null && $student !== null && $this->userAccessGateway->resolveRole($parent) === 'parent') {
            $linked = $parent->children()->where('students.id', $student->id)->exists();
        }

        return [
            'linked' => $linked,
            'parent_user_id' => $parentUserId,
            'student_id' => $studentId,
            'parent_exists' => $parent !== null,
            'student_exists' => $student !== null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildParentLinksPayload(User $parent, string $scope): array
    {
        $students = $parent->children()
            ->with(['user:id,name,email,status', 'cohort.programme.faculty'])
            ->orderBy('students.id')
            ->get();

        $linkedStudentIds = $students
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();

        $linkedStudents = $students->map(
            fn (Student $student): array => $this->formatLinkedStudentItem($student)
        )->values()->all();

        return [
            'scope' => $scope,
            'parent_user_id' => (int) $parent->id,
            'parent_email' => $parent->email,
            'linked_student_ids' => $linkedStudentIds,
            'linked_students' => $linkedStudents,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildStudentLinksPayload(Student $student, string $scope): array
    {
        $linkedParents = $student->parents
            ->map(fn (User $parent): array => [
                'parent_user_id' => (int) $parent->id,
                'name' => $parent->name,
                'email' => $parent->email,
                'status' => $parent->status?->value,
                'linked_at' => $this->formatUtcIso($parent->pivot?->created_at ?? null),
            ])
            ->values()
            ->all();

        $invitations = ParentLinkInvitation::query()
            ->with(['student.user', 'creator'])
            ->where('student_id', $student->id)
            ->latest('id')
            ->limit(25)
            ->get();

        return [
            'scope' => $scope,
            'student_id' => (int) $student->id,
            'student_number' => $student->student_number,
            'student_name' => $student->name,
            'linked_parents' => $linkedParents,
            'invitations' => $invitations,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatLinkedStudentItem(Student $student): array
    {
        return [
            'student_id' => (int) $student->id,
            'student_number' => $student->student_number,
            'name' => $student->name,
            'email' => $student->user?->email,
            'cohort_id' => $student->cohort_id,
            'intake_code' => $student->cohort?->intake_code,
            'programme_code' => $student->cohort?->programme?->code,
            'faculty_code' => $student->cohort?->programme?->faculty?->code,
            'linked_at' => $this->formatUtcIso($student->pivot?->created_at ?? null),
        ];
    }

    private function formatUtcIso(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value)->utc()->format('Y-m-d\TH:i:s\Z');
        }

        try {
            return Carbon::parse((string) $value)->utc()->format('Y-m-d\TH:i:s\Z');
        } catch (Throwable) {
            return null;
        }
    }

    private function findUserByEmailQuietly(?string $email): ?User
    {
        if ($email === null || trim($email) === '') {
            return null;
        }

        try {
            return User::query()
                ->whereRaw('LOWER(email) = ?', [strtolower(trim($email))])
                ->first();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    private function dispatchLinkConfirmation(
        int $recipientUserId,
        int $studentId,
        string $subject,
        string $message,
        array $metadata,
        ?string $requestId
    ): array {
        try {
            return $this->notificationClient->dispatchNotification(
                recipientUserId: $recipientUserId,
                eventType: NotificationRecord::EVENT_ENROLLMENT,
                subject: $subject,
                message: $message,
                metadata: $metadata,
                studentId: $studentId,
                requestId: $requestId,
                channel: NotificationRecord::CHANNEL_BOTH,
            );
        } catch (Throwable $exception) {
            return [
                'dispatched' => false,
                'error' => $exception->getMessage(),
            ];
        }
    }
}
