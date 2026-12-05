<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking
 * Description: Manages cryptographically random, SHA-256 hashed single-use parent-student link invitations,
 *              transactional redemption, link revocation, inter-module link verification, and Module 5/6 integration.
 */

namespace App\Services\Users;

use App\Contracts\Integration\UserAccessGatewayInterface;
use App\Models\NotificationRecord;
use App\Models\ParentLinkInvitation;
use App\Models\Student;
use App\Models\User;
use App\Patterns\Facade\AuditManagementFacade;
use App\Services\Integration\NotificationServiceClient;
use DomainException;
use Illuminate\Support\Facades\DB;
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
            if ($parentUserId !== null && $parentUserId > 0) {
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

            if ($studentId !== null && $studentId > 0) {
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

        $linkedStudents = $students->map(static fn (Student $student): array => [
            'student_id' => (int) $student->id,
            'student_number' => $student->student_number,
            'name' => $student->name,
            'email' => $student->user?->email,
            'cohort_id' => $student->cohort_id,
            'intake_code' => $student->cohort?->intake_code,
            'programme_code' => $student->cohort?->programme?->code,
            'faculty_code' => $student->cohort?->programme?->faculty?->code,
        ])->values()->all();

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
            ->map(static fn (User $parent): array => [
                'parent_user_id' => (int) $parent->id,
                'name' => $parent->name,
                'email' => $parent->email,
                'status' => $parent->status?->value,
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
