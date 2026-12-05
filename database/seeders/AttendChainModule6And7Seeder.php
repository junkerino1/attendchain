<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 (Blockchain Audit, Logging & AI Management) & Module 7 (User Module & Parent-Student Linking)
 * Description: Idempotent Eloquent seeder populating TAR UMT Module 6 SHA-256 hash-chained
 *              blockchain-anchored audit logs and verification records, plus Module 7 admin
 *              profile, parent-student links, and SHA-256 hashed parent linking invitations.
 */

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\AuditVerification;
use App\Models\Cohort;
use App\Models\Faculty;
use App\Models\Log;
use App\Models\ParentLinkInvitation;
use App\Models\Programme;
use App\Models\Student;
use App\Models\User;
use App\Patterns\Adapter\Blockchain\Adaptees\EmbeddedHashChainEngine;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class AttendChainModule6And7Seeder extends Seeder
{
    public const DEMO_PENDING_INVITATION_CODE = 'ATT-DEMO20269804';
    public const DEMO_ACCEPTED_INVITATION_CODE = 'ATT-LINK20269801';

    private const GENESIS_ZERO_HASH = '0000000000000000000000000000000000000000000000000000000000000000';
    private const BLOCKCHAIN_SERVICE = 'attendchain-local-blockchain';
    private const ORIGIN_SERVICE = 'attendchain-audit-module6';

    public function run(): void
    {
        $actors = $this->ensureBaselineUsersAndProfiles();
        $students = $this->ensureBaselineStudents($actors);

        $this->seedParentLinks($actors, $students);
        $this->seedParentLinkInvitations($actors, $students);
        $this->seedBlockchainAuditLogs($actors);
    }

    /**
     * Aligns idempotently with AttendChainModule4And5Seeder demo accounts and admin profile.
     *
     * @return array<string, User>
     */
    private function ensureBaselineUsersAndProfiles(): array
    {
        $password = Hash::make('password');

        $definitions = [
            'admin' => [
                'email' => 'admin@tarc.edu.my',
                'name' => 'Dr. Siti Faculty Admin',
                'role' => 'admin',
            ],
            'tutor_ong' => [
                'email' => 'tutor.ong@tarc.edu.my',
                'name' => 'Mr. Ong Wei Ming (Tutor)',
                'role' => 'tutor',
            ],
            'parent_lim' => [
                'email' => 'parent.lim@tarc.edu.my',
                'name' => 'Mr. Lim Kok Seng (Parent)',
                'role' => 'parent',
            ],
            'parent_tan' => [
                'email' => 'parent.tan@tarc.edu.my',
                'name' => 'Mdm. Tan Mei Ling (Parent)',
                'role' => 'parent',
            ],
            'student_wei' => [
                'email' => 'student.wei@tarc.edu.my',
                'name' => 'Lim Jia Wei',
                'role' => 'student',
            ],
            'student_hui' => [
                'email' => 'student.hui@tarc.edu.my',
                'name' => 'Lim Jia Hui',
                'role' => 'student',
            ],
            'student_tan' => [
                'email' => 'student.tan@tarc.edu.my',
                'name' => 'Tan Zhi Hao',
                'role' => 'student',
            ],
        ];

        $users = [];

        foreach ($definitions as $key => $def) {
            $user = User::query()->firstOrCreate(
                ['email' => $def['email']],
                [
                    'name' => $def['name'],
                    'password' => $password,
                ]
            );

            $user->forceFill([
                'name' => $def['name'],
                'role' => $def['role'],
                'status' => 'active',
            ])->save();

            $users[$key] = $user;
        }

        $focs = Faculty::query()->firstOrCreate(
            ['code' => 'FOCS'],
            ['name' => 'Faculty of Computing and Information Technology']
        );

        if (Schema::hasTable('admins')) {
            $users['admin']->admin()->updateOrCreate(
                ['staff_number' => 'ADM-0001'],
                ['faculty_id' => $focs->id]
            );
        }

        return $users;
    }

    /**
     * Ensures baseline FOCS RSD students exist even when running this seeder standalone.
     *
     * @param  array<string, User>  $actors
     * @return array<string, Student>
     */
    private function ensureBaselineStudents(array $actors): array
    {
        $focs = Faculty::query()->firstOrCreate(
            ['code' => 'FOCS'],
            ['name' => 'Faculty of Computing and Information Technology']
        );

        $programme = Programme::query()->firstOrCreate(
            ['code' => 'RSD'],
            [
                'faculty_id' => $focs->id,
                'name' => 'Bachelor of Information Technology (Software Systems Development)',
            ]
        );

        $cohort = Cohort::query()->firstOrCreate([
            'programme_id' => $programme->id,
            'intake_code' => '202506',
        ]);

        return [
            'wei' => Student::query()->updateOrCreate(
                ['student_number' => '25WMR09801'],
                ['user_id' => $actors['student_wei']->id, 'cohort_id' => $cohort->id]
            ),
            'hui' => Student::query()->updateOrCreate(
                ['student_number' => '25WMR09802'],
                ['user_id' => $actors['student_hui']->id, 'cohort_id' => $cohort->id]
            ),
            'tan' => Student::query()->updateOrCreate(
                ['student_number' => '25WMR09803'],
                ['user_id' => $actors['student_tan']->id, 'cohort_id' => $cohort->id]
            ),
            'unlinked' => Student::query()->updateOrCreate(
                ['student_number' => '25WMR09804'],
                ['user_id' => null, 'cohort_id' => $cohort->id]
            ),
        ];
    }

    /**
     * Ensures canonical Module 7 parent-student authorization links exist.
     *
     * @param  array<string, User>  $actors
     * @param  array<string, Student>  $students
     */
    private function seedParentLinks(array $actors, array $students): void
    {
        if (! Schema::hasTable('parent_student')) {
            return;
        }

        $actors['parent_lim']->children()->syncWithoutDetaching([
            $students['wei']->id,
            $students['hui']->id,
        ]);

        $actors['parent_tan']->children()->syncWithoutDetaching([
            $students['tan']->id,
        ]);
    }

    /**
     * Seeds Module 7 parent-student linking invitations using SHA-256 hashed codes.
     * Plain demo code (ATT-DEMO20269804) is never persisted in plaintext.
     *
     * @param  array<string, User>  $actors
     * @param  array<string, Student>  $students
     */
    private function seedParentLinkInvitations(array $actors, array $students): void
    {
        if (! Schema::hasTable('parent_link_invitations')) {
            return;
        }

        $now = Carbon::now();

        $pendingCode = strtoupper(trim(self::DEMO_PENDING_INVITATION_CODE));
        $acceptedCode = strtoupper(trim(self::DEMO_ACCEPTED_INVITATION_CODE));

        ParentLinkInvitation::query()->firstOrCreate(
            ['code_hash' => hash('sha256', $pendingCode)],
            [
                'student_id' => $students['unlinked']->id,
                'created_by_user_id' => $actors['admin']->id,
                'parent_email' => strtolower($actors['parent_tan']->email),
                'code_prefix' => substr($pendingCode, 0, 8),
                'status' => ParentLinkInvitation::STATUS_PENDING,
                'expires_at' => $now->copy()->addDays(14),
                'accepted_by_parent_user_id' => null,
                'accepted_at' => null,
                'revoked_at' => null,
            ]
        );

        ParentLinkInvitation::query()->firstOrCreate(
            ['code_hash' => hash('sha256', $acceptedCode)],
            [
                'student_id' => $students['wei']->id,
                'created_by_user_id' => $actors['admin']->id,
                'parent_email' => strtolower($actors['parent_lim']->email),
                'code_prefix' => substr($acceptedCode, 0, 8),
                'status' => ParentLinkInvitation::STATUS_ACCEPTED,
                'expires_at' => $now->copy()->addDays(7),
                'accepted_by_parent_user_id' => $actors['parent_lim']->id,
                'accepted_at' => $now->copy()->subDays(2),
                'revoked_at' => null,
            ]
        );
    }

    /**
     * Seeds Module 6 SHA-256 hash-chained, blockchain-anchored audit logs and verification records.
     * Hashes match AuditHashChainService::computePayloadHash() verbatim so live verification passes.
     *
     * @param  array<string, User>  $actors
     */
    private function seedBlockchainAuditLogs(array $actors): void
    {
        if (! Schema::hasTable('logs')) {
            return;
        }

        $hasAuditVerifications = Schema::hasTable('audit_verifications');
        $configuredDriver = strtolower((string) config('audit_user.blockchain.driver', 'embedded'));
        $httpLedger = in_array($configuredDriver, ['http', 'local_api'], true)
            && class_exists(\App\Patterns\Adapter\Blockchain\LocalBlockchainApiAdapter::class)
                ? app(\App\Patterns\Adapter\Blockchain\LocalBlockchainApiAdapter::class)
                : null;
        $embeddedEngine = class_exists(EmbeddedHashChainEngine::class)
            ? new EmbeddedHashChainEngine()
            : null;

        $seedEvents = [
            [
                'request_id' => 'm6-seed-0001',
                'verify_request_id' => 'm6-verify-0001',
                'actor_key' => 'admin',
                'actor_role' => 'faculty_admin',
                'module' => 'users',
                'event_type' => 'user_provisioned',
                'action' => 'Provisioned active tutor account for tutor.ong@tarc.edu.my (STF-1042)',
                'summarize_message' => 'Faculty Admin Dr. Siti provisioned an active tutor profile for Mr. Ong Wei Ming (STF-1042) under FOCS.',
                'action_payload' => [
                    'assigned_role' => 'tutor',
                    'faculty_code' => 'FOCS',
                    'seed_ref' => 'M6-SEED-001',
                    'staff_number' => 'STF-1042',
                    'status' => 'active',
                    'target_email' => 'tutor.ong@tarc.edu.my',
                ],
                'ip' => '127.0.0.1',
                'ua' => 'AttendChain-Seeder/1.0 (FacultyAdminPortal)',
                'timestamp_utc' => '2026-11-15T08:30:00Z',
                'mined_at' => '2026-11-15T08:30:01.000Z',
            ],
            [
                'request_id' => 'm6-seed-0002',
                'verify_request_id' => 'm6-verify-0002',
                'actor_key' => 'admin',
                'actor_role' => 'faculty_admin',
                'module' => 'timetables',
                'event_type' => 'timetable_published',
                'action' => 'Published FOCS RSD Term 2026-10 timetable version 1',
                'summarize_message' => 'Faculty Admin published FOCS RSD Term 2026-10 timetable v1 covering BMIT3173 and BMCS2013.',
                'action_payload' => [
                    'faculty_code' => 'FOCS',
                    'programme_code' => 'RSD',
                    'seed_ref' => 'M6-SEED-002',
                    'status' => 'published',
                    'term_code' => '2026-10',
                    'timetable_version' => 1,
                ],
                'ip' => '127.0.0.1',
                'ua' => 'AttendChain-Seeder/1.0 (FacultyAdminPortal)',
                'timestamp_utc' => '2026-11-15T09:00:00Z',
                'mined_at' => '2026-11-15T09:00:01.000Z',
            ],
            [
                'request_id' => 'm6-seed-0003',
                'verify_request_id' => 'm6-verify-0003',
                'actor_key' => 'tutor_ong',
                'actor_role' => 'tutor',
                'module' => 'attendance',
                'event_type' => 'attendance_recorded',
                'action' => 'Finalized attendance for BMIT3173-202610 class P1 at DK-B204',
                'summarize_message' => 'Tutor Mr. Ong Wei Ming finalized attendance for BMIT3173-202610 practical P1 at DK-B204 (3 present, 1 absent).',
                'action_payload' => [
                    'absent_count' => 1,
                    'class_code' => 'P1',
                    'offering_code' => 'BMIT3173-202610',
                    'present_count' => 3,
                    'seed_ref' => 'M6-SEED-003',
                    'venue_code' => 'DK-B204',
                ],
                'ip' => '10.20.14.22',
                'ua' => 'AttendChain-TutorApp/1.0 (macOS)',
                'timestamp_utc' => '2026-11-16T11:05:00Z',
                'mined_at' => '2026-11-16T11:05:01.000Z',
            ],
            [
                'request_id' => 'm6-seed-0004',
                'verify_request_id' => 'm6-verify-0004',
                'actor_key' => 'admin',
                'actor_role' => 'faculty_admin',
                'module' => 'leave',
                'event_type' => 'leave_approved',
                'action' => 'Approved medical leave request for student 25WMR09801',
                'summarize_message' => 'Faculty Admin approved a 1-day medical leave application for student Lim Jia Wei (25WMR09801).',
                'action_payload' => [
                    'days_approved' => 1,
                    'decision' => 'approved',
                    'leave_type' => 'medical',
                    'seed_ref' => 'M6-SEED-004',
                    'student_number' => '25WMR09801',
                ],
                'ip' => '127.0.0.1',
                'ua' => 'AttendChain-Seeder/1.0 (FacultyAdminPortal)',
                'timestamp_utc' => '2026-11-17T14:20:00Z',
                'mined_at' => '2026-11-17T14:20:01.000Z',
            ],
            [
                'request_id' => 'm6-seed-0005',
                'verify_request_id' => 'm6-verify-0005',
                'actor_key' => 'admin',
                'actor_role' => 'faculty_admin',
                'module' => 'users',
                'event_type' => 'parent_link_invitation_created',
                'action' => 'Created parent link invitation (ATT-DEMO****) for student 25WMR09804',
                'summarize_message' => 'Faculty Admin generated a SHA-256 hashed parent link invitation (ATT-DEMO****) for student 25WMR09804 targeting parent.tan@tarc.edu.my.',
                'action_payload' => [
                    'code_prefix' => substr(self::DEMO_PENDING_INVITATION_CODE, 0, 8),
                    'restricted_parent_email' => 'parent.tan@tarc.edu.my',
                    'seed_ref' => 'M6-SEED-005',
                    'student_number' => '25WMR09804',
                ],
                'ip' => '127.0.0.1',
                'ua' => 'AttendChain-Seeder/1.0 (FacultyAdminPortal)',
                'timestamp_utc' => '2026-11-18T10:15:00Z',
                'mined_at' => '2026-11-18T10:15:01.000Z',
            ],
        ];

        $previousBlockHash = $this->computeLocalNodeGenesisHash();

        foreach ($seedEvents as $index => $event) {
            $actor = $actors[$event['actor_key']];
            $existingLog = Log::query()->where('request_id', $event['request_id'])->first();

            if ($existingLog !== null) {
                $previousBlockHash = (string) ($existingLog->blockchain_tx_hash ?: $previousBlockHash);

                if ($hasAuditVerifications) {
                    $this->ensureVerificationRecord($existingLog, $actors['admin'], $event['verify_request_id']);
                }

                continue;
            }

            $previousPayloadHash = $this->resolveLatestPayloadHash();
            $canonicalPayload = $this->canonicalize($event['action_payload']);
            $timestamp = Carbon::parse($event['timestamp_utc'])->utc();
            $timestampIso = $timestamp->format('Y-m-d\TH:i:s\Z');

            $payloadHash = $this->computeAuditPayloadHash(
                userId: (int) $actor->id,
                module: $event['module'],
                eventType: $event['event_type'],
                action: $event['action'],
                payload: $canonicalPayload,
                timestampUtc: $timestampIso,
                previousHash: $previousPayloadHash,
            );

            $anchorMeta = [
                'module' => $event['module'],
                'event_type' => $event['event_type'],
                'actor_id' => (int) $actor->id,
                'actor_role' => $event['actor_role'],
                'previous_hash' => $previousPayloadHash,
                'request_id' => $event['request_id'],
                'emitted_at' => $timestampIso,
            ];

            $blockchainTxHash = null;
            $blockchainBlockIndex = null;
            $blockchainProvider = null;

            if ($httpLedger !== null) {
                try {
                    $receipt = $httpLedger->anchorHash($payloadHash, $anchorMeta);
                    if ($receipt->anchored && $receipt->txHash !== '') {
                        $blockchainTxHash = $receipt->txHash;
                        $blockchainBlockIndex = $receipt->blockIndex;
                        $blockchainProvider = $receipt->provider;
                    }
                } catch (\Throwable) {
                    // Node.js blockchain offline during seed; fall back to embedded ledger so rows stay verifiable.
                    $httpLedger = null;
                }
            }

            if ($blockchainTxHash === null && $embeddedEngine !== null) {
                $block = $embeddedEngine->appendBlockEntry($payloadHash, $anchorMeta);
                $blockchainTxHash = (string) $block['block_hash'];
                $blockchainBlockIndex = (int) $block['index'];
                $blockchainProvider = 'embedded_hash_chain';
            }

            if ($blockchainTxHash === null) {
                $blockchainBlockIndex = $index + 1;
                $blockchainTxHash = $this->computeLocalNodeBlockHash(
                    blockIndex: $blockchainBlockIndex,
                    previousBlockHash: $previousBlockHash,
                    recordDigest: $payloadHash,
                    prevRef: $previousPayloadHash,
                    originService: self::ORIGIN_SERVICE,
                    recordMeta: [
                        'module' => $event['module'],
                        'event_type' => $event['event_type'],
                        'actor_id' => (int) $actor->id,
                        'actor_role' => $event['actor_role'],
                        'request_id' => $event['request_id'],
                    ],
                    minedAt: $event['mined_at'],
                );
                $blockchainProvider = 'local_blockchain_api';
            }

            $verifiedAt = $timestamp->copy()->addSeconds(2);

            $log = Log::query()->create([
                'user_id' => (int) $actor->id,
                'request_id' => $event['request_id'],
                'module' => $event['module'],
                'event_type' => $event['event_type'],
                'actor_role' => $event['actor_role'],
                'action' => $event['action'],
                'action_payload' => $canonicalPayload,
                'summarize_message' => $event['summarize_message'],
                'ip' => $event['ip'],
                'ua' => $event['ua'],
                'timestamp' => $timestamp,
                'payload_hash' => $payloadHash,
                'previous_hash' => $previousPayloadHash,
                'blockchain_tx_hash' => $blockchainTxHash,
                'blockchain_block_index' => $blockchainBlockIndex,
                'blockchain_provider' => $blockchainProvider,
                'verification_status' => Log::VERIFICATION_VERIFIED,
                'verified_at' => $verifiedAt,
                'ai_provider' => 'rule_based',
                'ai_summary_status' => Log::AI_STATUS_GENERATED,
            ]);

            if ($hasAuditVerifications) {
                $this->ensureVerificationRecord($log, $actors['admin'], $event['verify_request_id']);
            }

            $previousBlockHash = $blockchainTxHash;
        }
    }

    /**
     * Ensures an idempotent verified AuditVerification record exists for the seeded Log.
     */
    private function ensureVerificationRecord(Log $log, User $verifier, string $verifyRequestId): void
    {
        AuditVerification::query()->firstOrCreate(
            [
                'log_id' => $log->id,
                'request_id' => $verifyRequestId,
            ],
            [
                'verified_by_user_id' => $verifier->id,
                'computed_hash' => (string) $log->payload_hash,
                'blockchain_hash' => $log->blockchain_tx_hash,
                'previous_hash_valid' => true,
                'blockchain_match' => true,
                'is_valid' => true,
                'discrepancy_reason' => null,
                'provider' => (string) ($log->blockchain_provider ?? 'embedded_hash_chain'),
                'verified_at' => $log->verified_at ?? $log->timestamp ?? Carbon::now(),
            ]
        );
    }

    /**
     * Resolves the latest chained payload_hash from logs so seeded entries extend any existing chain cleanly.
     */
    private function resolveLatestPayloadHash(): string
    {
        $latest = Log::query()
            ->whereNotNull('payload_hash')
            ->orderByDesc('id')
            ->value('payload_hash');

        return is_string($latest) && $latest !== ''
            ? $latest
            : self::GENESIS_ZERO_HASH;
    }

    /**
     * Computes SHA-256 payload digest matching AuditHashChainService::computePayloadHash() verbatim.
     *
     * @param  array<string, mixed>  $payload
     */
    private function computeAuditPayloadHash(
        int $userId,
        string $module,
        string $eventType,
        string $action,
        array $payload,
        string $timestampUtc,
        string $previousHash
    ): string {
        $canonicalPayload = json_encode(
            $this->canonicalize($payload),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION
        ) ?: '{}';

        return hash('sha256', implode('|', [
            'attendchain_audit_v1',
            (string) $userId,
            $module,
            $eventType,
            $action,
            $canonicalPayload,
            $timestampUtc,
            $previousHash,
        ]));
    }

    /**
     * Computes deterministic Genesis block hash matching services/blockchain-node/server.mjs.
     */
    private function computeLocalNodeGenesisHash(): string
    {
        return $this->computeLocalNodeBlockHash(
            blockIndex: 0,
            previousBlockHash: self::GENESIS_ZERO_HASH,
            recordDigest: self::GENESIS_ZERO_HASH,
            prevRef: null,
            originService: self::BLOCKCHAIN_SERVICE,
            recordMeta: [
                'type' => 'genesis',
                'network' => 'attendchain-local-v1',
            ],
            minedAt: '2026-01-01T00:00:00.000Z',
        );
    }

    /**
     * Computes deterministic block hash matching services/blockchain-node/server.mjs computeBlockHash().
     *
     * @param  array<string, mixed>|null  $recordMeta
     */
    private function computeLocalNodeBlockHash(
        int $blockIndex,
        string $previousBlockHash,
        string $recordDigest,
        ?string $prevRef,
        string $originService,
        ?array $recordMeta,
        string $minedAt
    ): string {
        $canonical = json_encode([
            'block_index' => $blockIndex,
            'previous_block_hash' => $previousBlockHash,
            'record_digest' => $recordDigest,
            'prev_ref' => $prevRef,
            'origin_service' => $originService,
            'record_meta' => $recordMeta,
            'mined_at' => $minedAt,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';

        return hash('sha256', $canonical);
    }

    /**
     * Recursively sorts associative array keys to mirror AuditHashChainService::canonicalize().
     *
     * @param  array<mixed>  $input
     * @return array<mixed>
     */
    private function canonicalize(array $input): array
    {
        if (! array_is_list($input)) {
            ksort($input, SORT_STRING);
        }

        foreach ($input as $key => $value) {
            if (is_array($value)) {
                $input[$key] = $this->canonicalize($value);
            }
        }

        return $input;
    }
}
