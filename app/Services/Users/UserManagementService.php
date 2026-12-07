<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking
 * Description: Orchestrates role-based user provisioning (Factory Method), profile updates, account status governance,
 *              role resolution, and login auditing with Module 5 Login Alert and Module 6 blockchain audit integration.
 */

namespace App\Services\Users;

use App\Contracts\Integration\UserAccessGatewayInterface;
use App\DTOs\Users\ProvisionedUserAccount;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\NotificationRecord;
use App\Models\ParentLinkInvitation;
use App\Models\Student;
use App\Models\User;
use App\Patterns\Facade\AuditManagementFacade;
use App\Patterns\FactoryMethod\UserProvisioning\AbstractUserAccountCreator;
use App\Patterns\FactoryMethod\UserProvisioning\AdminAccountCreator;
use App\Patterns\FactoryMethod\UserProvisioning\ParentAccountCreator;
use App\Patterns\FactoryMethod\UserProvisioning\StudentAccountCreator;
use App\Patterns\FactoryMethod\UserProvisioning\TutorAccountCreator;
use App\Services\Integration\AcademicCatalogServiceClient;
use App\Services\Integration\NotificationServiceClient;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class UserManagementService
{
    private const MAX_EXPORT_ROWS = 5000;

    private const EXPORT_CHUNK_SIZE = 250;
    public function __construct(
        private readonly StudentAccountCreator $studentCreator,
        private readonly TutorAccountCreator $tutorCreator,
        private readonly ParentAccountCreator $parentCreator,
        private readonly AdminAccountCreator $adminCreator,
        private readonly AcademicCatalogServiceClient $catalogClient,
        private readonly AuditManagementFacade $auditFacade,
        private readonly NotificationServiceClient $notificationClient,
        private readonly UserAccessGatewayInterface $userAccessGateway,
    ) {
    }

    /**
     * Paginated list of users with optional role, status, and search filters using Eloquent ORM.
     *
     * @param  array<string, mixed>  $filters
     */
    public function listUsers(array $filters = []): LengthAwarePaginator
    {
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 15)));

        return $this->buildFilteredUserQuery($filters)
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * Compute aggregated user account, authentication linkage, and parent-student linking statistics.
     *
     * @return array<string, mixed>
     */
    public function getUserStats(): array
    {
        $totalUsers = 0;
        $byRole = [
            'admin' => 0,
            'tutor' => 0,
            'student' => 0,
            'parent' => 0,
        ];
        $unassignedCount = 0;

        $byStatus = [
            'active' => 0,
            'pending' => 0,
            'suspended' => 0,
        ];

        $googleLinkedCount = 0;
        $apiTokenEnabledCount = 0;
        $activeLast7DaysCount = 0;
        $sevenDaysAgo = now()->subDays(7);

        User::query()
            ->select([
                'id',
                'role',
                'status',
                'google_sub',
                'api_token_hash',
                'last_login_at',
            ])
            ->chunkById(1000, function (Collection $chunk) use (
                &$totalUsers,
                &$byRole,
                &$unassignedCount,
                &$byStatus,
                &$googleLinkedCount,
                &$apiTokenEnabledCount,
                &$activeLast7DaysCount,
                $sevenDaysAgo
            ): void {
                /** @var User $user */
                foreach ($chunk as $user) {
                    $totalUsers++;

                    $rawRole = $user->getRawOriginal('role');
                    $roleString = is_string($rawRole) ? strtolower(trim($rawRole)) : '';
                    if ($roleString === 'faculty_admin') {
                        $roleString = 'admin';
                    }

                    if (array_key_exists($roleString, $byRole)) {
                        $byRole[$roleString]++;
                    } else {
                        $unassignedCount++;
                    }

                    $rawStatus = $user->getRawOriginal('status');
                    $statusString = is_string($rawStatus) && trim($rawStatus) !== ''
                        ? strtolower(trim($rawStatus))
                        : UserStatus::Pending->value;
                    $byStatus[$statusString] = ($byStatus[$statusString] ?? 0) + 1;

                    if (! empty($user->google_sub)) {
                        $googleLinkedCount++;
                    }

                    if (! empty($user->api_token_hash)) {
                        $apiTokenEnabledCount++;
                    }

                    if ($user->last_login_at !== null && $user->last_login_at->greaterThanOrEqualTo($sevenDaysAgo)) {
                        $activeLast7DaysCount++;
                    }
                }
            });

        if ($unassignedCount > 0) {
            $byRole['unassigned'] = $unassignedCount;
        }

        $parentStudentLinksCount = Schema::hasTable('parent_student')
            ? (int) DB::table('parent_student')->count()
            : 0;

        $pendingParentInvitationsCount = Schema::hasTable('parent_link_invitations')
            ? (int) ParentLinkInvitation::query()->activePending()->count()
            : 0;

        return [
            'total_users' => $totalUsers,
            'by_role' => $byRole,
            'by_status' => $byStatus,
            'google_linked_count' => $googleLinkedCount,
            'api_token_enabled_count' => $apiTokenEnabledCount,
            'active_last_7_days_count' => $activeLast7DaysCount,
            'parent_student_links_count' => $parentStudentLinksCount,
            'pending_parent_invitations_count' => $pendingParentInvitationsCount,
        ];
    }

    /**
     * Retrieve role, status, academic catalog, and lightweight picker options for user provisioning & linking.
     *
     * @return array<string, mixed>
     */
    public function getProvisioningOptions(?string $bearerToken = null, ?string $requestId = null): array
    {
        $faculties = $this->catalogClient->listFaculties($requestId, $bearerToken);
        $cohorts = $this->catalogClient->listCohorts($bearerToken);

        $students = Student::query()
            ->with(['user:id,name,email,status'])
            ->where(static function (Builder $query): void {
                $query->whereNull('user_id')
                    ->orWhereHas('user', static function (Builder $userQuery): void {
                        $userQuery->where('status', UserStatus::Active->value);
                    });
            })
            ->orderBy('student_number')
            ->orderBy('id')
            ->limit(300)
            ->get(['id', 'user_id', 'student_number', 'cohort_id'])
            ->map(static fn (Student $student): array => [
                'id' => (int) $student->id,
                'user_id' => $student->user_id !== null ? (int) $student->user_id : null,
                'student_number' => (string) $student->student_number,
                'name' => (string) ($student->user?->name ?? $student->student_number),
                'email' => $student->user?->email,
                'cohort_id' => $student->cohort_id !== null ? (int) $student->cohort_id : null,
            ])
            ->values()
            ->all();

        $parents = User::query()
            ->where('role', UserRole::Parent->value)
            ->orderBy('name')
            ->orderBy('id')
            ->limit(300)
            ->get(['id', 'name', 'email', 'status'])
            ->map(static fn (User $parent): array => [
                'id' => (int) $parent->id,
                'name' => (string) $parent->name,
                'email' => (string) $parent->email,
                'status' => $parent->status instanceof UserStatus
                    ? $parent->status->value
                    : (string) ($parent->getRawOriginal('status') ?? ''),
            ])
            ->values()
            ->all();

        return [
            'roles' => ['admin', 'tutor', 'student', 'parent'],
            'statuses' => ['active', 'pending', 'suspended'],
            'faculties' => $faculties,
            'cohorts' => $cohorts,
            'students' => $students,
            'parents' => $parents,
        ];
    }

    /**
     * Stream filtered users as UTF-8 CSV (capped at 5,000 rows) with CSV formula injection neutralization.
     *
     * @param  array<string, mixed>  $filters
     */
    public function exportUsersCsv(array $filters, User $actor, ?string $requestId = null): StreamedResponse
    {
        $filename = 'attendchain-users-'.now()->utc()->format('Ymd-His').'.csv';

        $columns = [
            'id',
            'name',
            'email',
            'role',
            'status',
            'google_linked',
            'has_api_token',
            'institutional_number',
            'faculty_code',
            'last_login_at',
            'created_at',
        ];

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($requestId !== null && trim($requestId) !== '') {
            $headers['X-Request-Id'] = trim($requestId);
        }

        return response()->stream(function () use ($filters, $columns): void {
            $handle = fopen('php://output', 'wb');
            if ($handle === false) {
                return;
            }

            try {
                fputcsv($handle, $columns, ',', '"', '');

                $exported = 0;
                $lastId = null;

                while ($exported < self::MAX_EXPORT_ROWS) {
                    $batchSize = min(self::EXPORT_CHUNK_SIZE, self::MAX_EXPORT_ROWS - $exported);

                    $query = $this->buildFilteredUserQuery($filters);
                    if ($lastId !== null) {
                        $query->where('id', '<', $lastId);
                    }

                    $rows = $query
                        ->orderByDesc('id')
                        ->limit($batchSize)
                        ->get();

                    if ($rows->isEmpty()) {
                        break;
                    }

                    /** @var User $user */
                    foreach ($rows as $user) {
                        $rawRole = $user->role instanceof UserRole
                            ? $user->role->value
                            : (string) ($user->getRawOriginal('role') ?? '');
                        $canonicalRole = $rawRole === 'admin'
                            ? 'faculty_admin'
                            : ($rawRole !== '' ? $rawRole : 'guest');
                        $statusValue = $user->status instanceof UserStatus
                            ? $user->status->value
                            : (string) ($user->getRawOriginal('status') ?? '');

                        [$institutionalNumber, $facultyCode] = match ($rawRole) {
                            UserRole::Student->value => [
                                $user->student?->student_number,
                                $user->student?->cohort?->programme?->faculty?->code,
                            ],
                            UserRole::Tutor->value => [
                                $user->tutor?->staff_number,
                                $user->tutor?->faculty?->code,
                            ],
                            UserRole::Admin->value => [
                                $user->admin?->staff_number,
                                $user->admin?->faculty?->code,
                            ],
                            default => [null, null],
                        };

                        fputcsv($handle, [
                            $this->sanitizeCsvCell((int) $user->id),
                            $this->sanitizeCsvCell($user->name),
                            $this->sanitizeCsvCell($user->email),
                            $this->sanitizeCsvCell($canonicalRole),
                            $this->sanitizeCsvCell($statusValue),
                            $this->sanitizeCsvCell(! empty($user->google_sub)),
                            $this->sanitizeCsvCell(! empty($user->api_token_hash)),
                            $this->sanitizeCsvCell($institutionalNumber),
                            $this->sanitizeCsvCell($facultyCode),
                            $this->sanitizeCsvCell($user->last_login_at?->utc()->format('Y-m-d\TH:i:s\Z')),
                            $this->sanitizeCsvCell($user->created_at?->utc()->format('Y-m-d\TH:i:s\Z')),
                        ], ',', '"', '');

                        $exported++;
                        $lastId = (int) $user->id;
                    }

                    if ($rows->count() < $batchSize) {
                        break;
                    }
                }
            } finally {
                fclose($handle);
            }
        }, 200, $headers);
    }

    /**
     * Bulk-update lifecycle status for multiple users inside a transaction and record one blockchain audit event.
     *
     * @param  array<int, int|string>  $userIds
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    public function bulkUpdateStatus(
        User $actor,
        array $userIds,
        string $status,
        ?string $reason = null,
        array $meta = []
    ): array {
        $normalizedIds = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, $userIds),
            static fn (int $id): bool => $id > 0
        )));

        if ($normalizedIds === []) {
            throw ValidationException::withMessages([
                'user_ids' => ['At least one valid user ID must be provided.'],
            ]);
        }

        $targetStatus = UserStatus::tryFrom(strtolower(trim($status)));
        if ($targetStatus === null) {
            throw ValidationException::withMessages([
                'status' => ['Status must be one of: active, pending, suspended.'],
            ]);
        }

        if ($targetStatus !== UserStatus::Active && in_array((int) $actor->id, $normalizedIds, true)) {
            throw ValidationException::withMessages([
                'user_ids' => ['Administrators cannot suspend or deactivate their own active account.'],
            ]);
        }

        [$updatedIds, $unchangedIds] = DB::transaction(static function () use ($normalizedIds, $targetStatus): array {
            $users = User::query()
                ->whereIn('id', $normalizedIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $updated = [];
            $unchanged = [];

            /** @var User $user */
            foreach ($users as $user) {
                $currentStatus = $user->status instanceof UserStatus
                    ? $user->status->value
                    : (string) $user->getRawOriginal('status');

                if ($currentStatus === $targetStatus->value) {
                    $unchanged[] = (int) $user->id;
                    continue;
                }

                $user->forceFill([
                    'status' => $targetStatus,
                ])->save();

                $updated[] = (int) $user->id;
            }

            return [$updated, $unchanged];
        });

        $sanitizedReason = $reason !== null && trim(strip_tags($reason)) !== ''
            ? mb_substr(trim(strip_tags($reason)), 0, 255)
            : null;

        $this->auditFacade->recordAuditEvent(
            actor: $actor,
            module: 'user_management',
            eventType: 'user.bulk_status_updated',
            action: sprintf(
                'Bulk updated status to %s for %d user(s) (%d unchanged)',
                $targetStatus->value,
                count($updatedIds),
                count($unchangedIds)
            ),
            payload: [
                'updated_ids' => $updatedIds,
                'unchanged_ids' => $unchangedIds,
                'target_status' => $targetStatus->value,
                'reason' => $sanitizedReason,
            ],
            ipAddress: isset($meta['ip']) && is_string($meta['ip']) ? $meta['ip'] : null,
            userAgent: isset($meta['ua']) && is_string($meta['ua']) ? $meta['ua'] : null,
            requestId: isset($meta['request_id']) && is_string($meta['request_id']) ? $meta['request_id'] : null,
            anchorOnBlockchain: true,
            generateAiSummary: true,
        );

        return [
            'updated_count' => count($updatedIds),
            'unchanged_count' => count($unchangedIds),
            'target_status' => $targetStatus->value,
            'updated_user_ids' => $updatedIds,
            'unchanged_user_ids' => $unchangedIds,
        ];
    }

    /**
     * Provision a new user account and role profile via the Factory Method pattern,
     * verifying academic references through Module 1 and logging the action to Module 6.
     *
     * @param  array<string, mixed>  $payload
     */
    public function provisionUser(
        User $adminActor,
        array $payload,
        ?string $ip = null,
        ?string $ua = null,
        ?string $requestId = null,
        ?string $callerBearerToken = null
    ): ProvisionedUserAccount {
        $role = $this->normalizeRoleFilter((string) ($payload['role'] ?? ''));
        if ($role === null) {
            throw ValidationException::withMessages([
                'role' => ['Unsupported role specified. Must be one of: student, tutor, parent, admin, faculty_admin.'],
            ]);
        }

        $this->verifyAcademicCatalogReferences($role, $payload, $requestId, $callerBearerToken);

        $creator = $this->resolveCreator($role);
        $provisioned = $creator->provision($payload);

        $this->auditFacade->recordAuditEvent(
            actor: $adminActor,
            module: 'users',
            eventType: 'user_provisioned',
            action: sprintf('Provisioned %s account for %s', $provisioned->role->value, $provisioned->user->email),
            payload: [
                'target_user_id' => $provisioned->user->id,
                'target_email' => $provisioned->user->email,
                'role' => $provisioned->role->value,
                'canonical_role' => $provisioned->canonicalRole(),
                'status' => $provisioned->user->status?->value,
                'profile_summary' => $provisioned->profileSummary,
                'catalog_source' => $this->catalogClient->lastSource(),
            ],
            ipAddress: $ip,
            userAgent: $ua,
            requestId: $requestId,
            anchorOnBlockchain: true,
            generateAiSummary: true,
        );

        return $provisioned;
    }

    /**
     * Update only non-privileged profile fields (name, profile_picture_url), strictly blocking
     * mass-assignment escalation on role, status, google_sub, or API token hashes.
     *
     * @param  array<string, mixed>  $payload
     */
    public function updateProfile(
        User $actor,
        User $target,
        array $payload,
        ?string $ip = null,
        ?string $ua = null,
        ?string $requestId = null
    ): User {
        $before = [
            'name' => $target->name,
            'profile_picture_url' => $target->profile_picture_url,
        ];

        $safeUpdates = [];

        if (array_key_exists('name', $payload)) {
            $cleanName = trim(strip_tags((string) $payload['name']));
            if ($cleanName === '' || mb_strlen($cleanName) < 2) {
                throw ValidationException::withMessages([
                    'name' => ['Name must contain at least 2 valid characters.'],
                ]);
            }
            $safeUpdates['name'] = $cleanName;
        }

        if (array_key_exists('profile_picture_url', $payload)) {
            $rawAvatarUrl = $payload['profile_picture_url'] !== null
                ? trim((string) $payload['profile_picture_url'])
                : null;
            $safeUpdates['profile_picture_url'] = app(ProfilePictureUrlResolver::class)
                ->normalizeForStorage($rawAvatarUrl);
        }

        if ($safeUpdates !== []) {
            $target->fill($safeUpdates);
            $target->save();
        }

        $after = [
            'name' => $target->name,
            'profile_picture_url' => $target->profile_picture_url,
        ];

        $this->auditFacade->recordAuditEvent(
            actor: $actor,
            module: 'users',
            eventType: 'user_profile_updated',
            action: sprintf('Updated profile for user %s', $target->email),
            payload: [
                'target_user_id' => $target->id,
                'target_email' => $target->email,
                'changed_fields' => array_keys($safeUpdates),
                'before' => $before,
                'after' => $after,
            ],
            ipAddress: $ip,
            userAgent: $ua,
            requestId: $requestId,
            anchorOnBlockchain: true,
            generateAiSummary: true,
        );

        return $target->fresh([
            'student.cohort.programme.faculty',
            'student.parents:id,name,email,status',
            'tutor.faculty',
            'admin.faculty',
            'children.user:id,name,email,status',
            'children.cohort.programme.faculty',
        ]) ?? $target;
    }

    /**
     * Update a user's account status (pending, active, suspended), preventing admin self-suspension.
     */
    public function updateStatus(
        User $adminActor,
        User $target,
        UserStatus $newStatus,
        ?string $reason = null,
        ?string $ip = null,
        ?string $ua = null,
        ?string $requestId = null
    ): User {
        if ((int) $adminActor->id === (int) $target->id && $newStatus !== UserStatus::Active) {
            throw new DomainException('Administrators cannot suspend or deactivate their own active account.', 409);
        }

        $previousStatus = $target->status instanceof UserStatus
            ? $target->status->value
            : (string) $target->getRawOriginal('status');

        $target->forceFill([
            'status' => $newStatus,
        ])->save();

        $sanitizedReason = $reason !== null ? trim(strip_tags($reason)) : null;

        $this->auditFacade->recordAuditEvent(
            actor: $adminActor,
            module: 'users',
            eventType: 'user_status_changed',
            action: sprintf('Changed account status for %s from %s to %s', $target->email, $previousStatus, $newStatus->value),
            payload: [
                'target_user_id' => $target->id,
                'target_email' => $target->email,
                'previous_status' => $previousStatus,
                'new_status' => $newStatus->value,
                'reason' => $sanitizedReason,
            ],
            ipAddress: $ip,
            userAgent: $ua,
            requestId: $requestId,
            anchorOnBlockchain: true,
            generateAiSummary: true,
        );

        return $target->fresh([
            'student.cohort.programme.faculty',
            'tutor.faculty',
            'admin.faculty',
            'children',
        ]) ?? $target;
    }

    /**
     * Record a login audit event, anchor it via Module 6, and trigger a Module 5 Login Alert notification.
     *
     * @return array<string, mixed>
     */
    public function recordLoginEvent(
        User $user,
        string $ip,
        ?string $ua = null,
        ?string $requestId = null
    ): array {
        $loginAt = now();

        $user->forceFill([
            'last_login_at' => $loginAt,
        ])->save();

        $canonicalRole = $this->userAccessGateway->resolveRole($user);
        $sanitizedUa = $ua !== null && trim($ua) !== '' ? mb_substr(trim($ua), 0, 500) : 'unknown';

        $auditLog = $this->auditFacade->recordAuditEvent(
            actor: $user,
            module: 'users',
            eventType: 'user_login',
            action: sprintf('User %s logged into AttendChain', $user->email),
            payload: [
                'user_id' => $user->id,
                'email' => $user->email,
                'canonical_role' => $canonicalRole,
                'login_at' => $loginAt->toIso8601String(),
            ],
            ipAddress: $ip,
            userAgent: $sanitizedUa,
            requestId: $requestId,
            anchorOnBlockchain: true,
            generateAiSummary: true,
        );

        $studentId = $user->student()->value('id');

        try {
            $alertResult = $this->notificationClient->dispatchNotification(
                recipientUserId: (int) $user->id,
                eventType: NotificationRecord::EVENT_LOGIN_ALERT,
                subject: 'AttendChain Login Security Alert',
                message: sprintf(
                    'A sign-in to your AttendChain account (%s) was recorded at %s from IP address %s.',
                    $user->email,
                    $loginAt->utc()->format('Y-m-d H:i:s \U\T\C'),
                    $ip
                ),
                metadata: [
                    'ip' => $ip,
                    'user_agent' => $sanitizedUa,
                    'login_at' => $loginAt->toIso8601String(),
                    'audit_log_id' => $auditLog->id,
                    'canonical_role' => $canonicalRole,
                ],
                studentId: $studentId !== null ? (int) $studentId : null,
                requestId: $requestId,
                channel: NotificationRecord::CHANNEL_BOTH,
            );
        } catch (Throwable $exception) {
            $alertResult = [
                'dispatched' => false,
                'error' => $exception->getMessage(),
            ];
        }

        return [
            'user_id' => (int) $user->id,
            'email' => $user->email,
            'canonical_role' => $canonicalRole,
            'last_login_at' => $loginAt->toIso8601String(),
            'audit_log_id' => (int) $auditLog->id,
            'login_alert' => $alertResult,
        ];
    }

    /**
     * Resolve canonical and raw role metadata for internal inter-module queries or self/admin lookups.
     *
     * @return array<string, mixed>|null
     */
    public function resolveRolePayload(?int $userId, ?string $email): ?array
    {
        $user = null;

        if ($userId !== null && $userId > 0) {
            $user = User::query()
                ->with(['student:id,user_id,student_number', 'tutor:id,user_id,staff_number', 'admin:id,user_id,staff_number'])
                ->find($userId);
        } elseif ($email !== null && trim($email) !== '') {
            $user = User::query()
                ->with(['student:id,user_id,student_number', 'tutor:id,user_id,staff_number', 'admin:id,user_id,staff_number'])
                ->where('email', strtolower(trim($email)))
                ->first();
        }

        if ($user === null) {
            return null;
        }

        $rawRole = $user->role instanceof UserRole
            ? $user->role->value
            : (string) ($user->getRawOriginal('role') ?? '');
        $status = $user->status instanceof UserStatus
            ? $user->status->value
            : (string) ($user->getRawOriginal('status') ?? '');

        return [
            'user_id' => (int) $user->id,
            'email' => $user->email,
            'name' => $user->name,
            'role' => $this->userAccessGateway->resolveRole($user),
            'canonical_role' => $this->userAccessGateway->resolveRole($user),
            'raw_role' => $rawRole !== '' ? $rawRole : null,
            'status' => $status !== '' ? $status : null,
            'student_id' => $user->student?->id,
            'tutor_id' => $user->tutor?->id,
            'admin_id' => $user->admin?->id,
        ];
    }

    /**
     * Generate a CSPRNG 64-hex personal API bearer token, persisting only its SHA-256 hash
     * and recording the rotation event in Module 6 without ever logging the plaintext secret.
     *
     * @return array<string, mixed>
     */
    public function rotateApiToken(
        User $user,
        ?string $ip = null,
        ?string $ua = null,
        ?string $requestId = null
    ): array {
        $rawPrevious = $user->getRawOriginal('api_token_hash');
        $hadPrevious = $rawPrevious !== null && $rawPrevious !== '';

        $plainToken = bin2hex(random_bytes(32));
        $tokenPrefix = substr($plainToken, 0, 8);
        $maskedPrefix = $tokenPrefix.'...';

        $user->forceFill([
            'api_token_hash' => hash('sha256', $plainToken),
        ])->save();

        $rotatedAt = now()->utc();

        $auditLog = $this->auditFacade->recordAuditEvent(
            actor: $user,
            module: 'users',
            eventType: 'api_token_rotated',
            action: sprintf('Rotated API bearer token for %s', $user->email),
            payload: [
                'user_id' => $user->id,
                'token_prefix' => $tokenPrefix,
                'masked_prefix' => $maskedPrefix,
                'replaced_existing' => $hadPrevious,
            ],
            ipAddress: $ip,
            userAgent: $ua,
            requestId: $requestId,
            anchorOnBlockchain: true,
            generateAiSummary: true,
        );

        return [
            'user_id' => (int) $user->id,
            'token_type' => 'Bearer',
            'access_token' => $plainToken,
            'token_prefix' => $tokenPrefix,
            'rotated_at' => $rotatedAt->format('Y-m-d\TH:i:s\Z'),
            'audit_log_id' => (int) $auditLog->id,
        ];
    }

    /**
     * Revoke the user's active opaque API bearer token hash and record the event in Module 6.
     *
     * @return array<string, mixed>
     */
    public function revokeApiToken(
        User $user,
        ?string $ip = null,
        ?string $ua = null,
        ?string $requestId = null
    ): array {
        $rawTokenHash = $user->getRawOriginal('api_token_hash');
        $hadToken = $rawTokenHash !== null && $rawTokenHash !== '';

        $user->forceFill([
            'api_token_hash' => null,
        ])->save();

        $revokedAt = now()->utc();

        $auditLog = $this->auditFacade->recordAuditEvent(
            actor: $user,
            module: 'users',
            eventType: 'api_token_revoked',
            action: sprintf('Revoked API bearer token for %s', $user->email),
            payload: [
                'user_id' => $user->id,
                'had_active_token' => $hadToken,
            ],
            ipAddress: $ip,
            userAgent: $ua,
            requestId: $requestId,
            anchorOnBlockchain: true,
            generateAiSummary: true,
        );

        return [
            'user_id' => (int) $user->id,
            'revoked' => true,
            'had_active_token' => $hadToken,
            'revoked_at' => $revokedAt->format('Y-m-d\TH:i:s\Z'),
            'audit_log_id' => (int) $auditLog->id,
        ];
    }

    /**
     * Build a filtered User Eloquent query shared by listUsers() and exportUsersCsv().
     *
     * @param  array<string, mixed>  $filters
     */
    private function buildFilteredUserQuery(array $filters = []): Builder
    {
        $query = User::query()
            ->with([
                'student.cohort.programme.faculty',
                'tutor.faculty',
                'admin.faculty',
            ]);

        if (! empty($filters['role'])) {
            $normalizedRole = $this->normalizeRoleFilter((string) $filters['role']);
            if ($normalizedRole !== null) {
                $query->where('role', $normalizedRole->value);
            }
        }

        if (! empty($filters['status'])) {
            $status = UserStatus::tryFrom(strtolower(trim((string) $filters['status'])));
            if ($status !== null) {
                $query->where('status', $status->value);
            }
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $escaped = addcslashes($search, '%_\\');
            $pattern = '%'.$escaped.'%';

            $query->where(static function (Builder $builder) use ($pattern): void {
                $builder->where('name', 'like', $pattern)
                    ->orWhere('email', 'like', $pattern);
            });
        }

        return $query;
    }

    /**
     * Neutralize spreadsheet CSV formula injection by prefixing risky leading characters with "'".
     */
    private function sanitizeCsvCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        $string = (string) $value;
        if ($string === '') {
            return '';
        }

        $triggerChars = ['=', '+', '-', '@', "\t", "\r"];
        if (in_array($string[0], $triggerChars, true)) {
            return "'".$string;
        }

        $trimmedLeft = ltrim($string, ' ');
        if ($trimmedLeft !== '' && in_array($trimmedLeft[0], $triggerChars, true)) {
            return "'".$string;
        }

        return $string;
    }

    private function resolveCreator(UserRole $role): AbstractUserAccountCreator
    {
        return match ($role) {
            UserRole::Student => $this->studentCreator,
            UserRole::Tutor => $this->tutorCreator,
            UserRole::Parent => $this->parentCreator,
            UserRole::Admin => $this->adminCreator,
        };
    }

    private function normalizeRoleFilter(string $role): ?UserRole
    {
        $normalized = strtolower(trim($role));
        if ($normalized === 'faculty_admin') {
            return UserRole::Admin;
        }

        return UserRole::tryFrom($normalized);
    }

    /**
     * Validate academic catalog foreign references through Module 1's AcademicCatalogServiceClient.
     *
     * @param  array<string, mixed>  $payload
     */
    private function verifyAcademicCatalogReferences(
        UserRole $role,
        array $payload,
        ?string $requestId,
        ?string $callerBearerToken = null
    ): void {
        if ($role === UserRole::Student) {
            $cohortId = filter_var($payload['cohort_id'] ?? null, FILTER_VALIDATE_INT);
            if ($cohortId === false || $cohortId <= 0 || $this->catalogClient->verifyCohortExists((int) $cohortId, $requestId, $callerBearerToken) === null) {
                throw ValidationException::withMessages([
                    'cohort_id' => ['Selected cohort was not found in the academic catalog.'],
                ]);
            }
        }

        if ($role === UserRole::Tutor) {
            $facultyId = filter_var($payload['faculty_id'] ?? null, FILTER_VALIDATE_INT);
            if ($facultyId === false || $facultyId <= 0 || $this->catalogClient->verifyFacultyExists((int) $facultyId, $requestId, $callerBearerToken) === null) {
                throw ValidationException::withMessages([
                    'faculty_id' => ['Selected faculty was not found in the academic catalog.'],
                ]);
            }
        }

        if ($role === UserRole::Admin && isset($payload['faculty_id']) && $payload['faculty_id'] !== '') {
            $facultyId = filter_var($payload['faculty_id'], FILTER_VALIDATE_INT);
            if ($facultyId === false || $facultyId <= 0 || $this->catalogClient->verifyFacultyExists((int) $facultyId, $requestId, $callerBearerToken) === null) {
                throw ValidationException::withMessages([
                    'faculty_id' => ['Selected faculty was not found in the academic catalog.'],
                ]);
            }
        }
    }
}
