<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: Idempotent Artisan CLI command backfilling pending real Module 2
 *              AttendanceRecordChange rows into immutable, hash-chained Module 6 audit logs.
 */

namespace App\Console\Commands;

use App\Models\AttendanceRecordChange;
use App\Models\Log;
use App\Models\User;
use App\Patterns\Facade\AuditManagementFacade;
use App\Services\Attendance\AttendanceSampleDataService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SyncAttendanceAuditLogsCommand extends Command
{
    protected $signature = 'audit:sync-attendance-changes
        {--limit=100 : Maximum pending attendance changes to sync}
        {--anchor=1 : Anchor synced logs on blockchain (1|0)}
        {--summarize=1 : Generate AI summary (1|0)}
        {--dry-run : Preview rows without writing}';

    protected $description = 'Backfill pending real AttendanceRecordChange rows into Module 6 immutable audit logs.';

    public function handle(AuditManagementFacade $auditFacade): int
    {
        if (! Schema::hasTable('attendance_record_changes') || ! Schema::hasTable('logs')) {
            $this->error('Required tables (attendance_record_changes, logs) do not exist in the active database.');

            return self::FAILURE;
        }

        $limit = max(1, (int) $this->option('limit'));
        $anchor = $this->parseBoolOption($this->option('anchor'), true);
        $summarize = $this->parseBoolOption($this->option('summarize'), true);
        $dryRun = (bool) $this->option('dry-run');

        $processed = 0;
        $synced = 0;
        $linkedExisting = 0;
        $skippedSynthetic = 0;
        $skippedNoActor = 0;
        $failed = 0;

        AttendanceRecordChange::query()
            ->with(['actor', 'window'])
            ->where('audit_delivery_status', 'pending')
            ->orderBy('id')
            ->chunkById(100, function (Collection $changes) use (
                $auditFacade,
                $limit,
                $anchor,
                $summarize,
                $dryRun,
                &$processed,
                &$synced,
                &$linkedExisting,
                &$skippedSynthetic,
                &$skippedNoActor,
                &$failed
            ): bool {
                /** @var AttendanceRecordChange $change */
                foreach ($changes as $change) {
                    if ($processed >= $limit) {
                        return false;
                    }

                    if ($this->isSyntheticChange($change)) {
                        $skippedSynthetic++;
                        continue;
                    }

                    $processed++;
                    $eventId = (string) $change->event_id;

                    $existingLog = Log::query()->where('request_id', $eventId)->first();
                    if ($existingLog !== null) {
                        if ($dryRun) {
                            $this->line(sprintf(
                                '[DRY-RUN] Change #%d (%s) already exists as Log #%d -> would mark delivered.',
                                (int) $change->id,
                                $eventId,
                                (int) $existingLog->id
                            ));
                        } else {
                            $this->markDelivered($change, (int) $existingLog->id);
                        }

                        $linkedExisting++;
                        continue;
                    }

                    $actor = $change->actor;
                    $actorRoleOverride = null;

                    if (! $actor instanceof User) {
                        $actor = $auditFacade->resolveSystemActor();
                        $actorRoleOverride = 'system';
                    }

                    if (! $actor instanceof User) {
                        $this->warn(sprintf(
                            'Skipping Change #%d (%s): no actor_user_id and no active admin fallback found.',
                            (int) $change->id,
                            $eventId
                        ));
                        $skippedNoActor++;
                        continue;
                    }

                    $action = $this->buildActionDescription($change);
                    $payload = $this->buildPayload($change);

                    if ($dryRun) {
                        $this->line(sprintf(
                            '[DRY-RUN] Change #%d (%s) event=%s actor_user_id=%d anchor=%s summarize=%s',
                            (int) $change->id,
                            $eventId,
                            (string) $change->event_type,
                            (int) $actor->id,
                            $anchor ? 'yes' : 'no',
                            $summarize ? 'yes' : 'no'
                        ));
                        $synced++;
                        continue;
                    }

                    try {
                        $log = $auditFacade->recordAuditEvent(
                            actor: $actor,
                            module: 'attendance',
                            eventType: (string) $change->event_type,
                            action: $action,
                            payload: $payload,
                            ipAddress: '127.0.0.1',
                            userAgent: 'AttendChain/CLI-Sync',
                            requestId: $eventId,
                            anchorOnBlockchain: $anchor,
                            generateAiSummary: $summarize,
                            actorRoleOverride: $actorRoleOverride,
                        );

                        $this->markDelivered($change, (int) $log->id);
                        $synced++;
                    } catch (Throwable $exception) {
                        $failed++;
                        $this->warn(sprintf(
                            'Failed to sync Change #%d (%s): %s',
                            (int) $change->id,
                            $eventId,
                            $exception->getMessage()
                        ));
                    }
                }

                return $processed < $limit;
            });

        $this->info(sprintf(
            'Sync %s complete: synced=%d, linked_existing=%d, skipped_synthetic=%d, skipped_no_actor=%d, failed=%d.',
            $dryRun ? 'preview (dry-run)' : 'run',
            $synced,
            $linkedExisting,
            $skippedSynthetic,
            $skippedNoActor,
            $failed
        ));

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function isSyntheticChange(AttendanceRecordChange $change): bool
    {
        if (str_starts_with((string) $change->event_type, 'attendance.demo.')) {
            return true;
        }

        return $change->window?->records()
            ->where('academic_snapshot->demo->generator', AttendanceSampleDataService::GENERATOR)
            ->exists() ?? false;
    }

    private function markDelivered(AttendanceRecordChange $change, int $logId): void
    {
        $change->forceFill([
            'audit_delivery_status' => 'delivered',
            'audit_log_id' => $logId,
            'delivery_error' => null,
            'next_attempt_at' => null,
        ])->save();
    }

    private function buildActionDescription(AttendanceRecordChange $change): string
    {
        $recordPart = $change->attendance_record_id !== null
            ? ', record #'.(int) $change->attendance_record_id
            : '';

        return sprintf(
            'Synced attendance history [%s] (window #%d%s)',
            (string) $change->event_type,
            (int) $change->attendance_window_id,
            $recordPart
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPayload(AttendanceRecordChange $change): array
    {
        return array_filter([
            'sync_source' => 'attendance_record_changes',
            'change_id' => (int) $change->id,
            'event_id' => (string) $change->event_id,
            'operation_id' => (string) $change->operation_id,
            'event_type' => (string) $change->event_type,
            'actor_type' => (string) $change->actor_type,
            'attendance_window_id' => (int) $change->attendance_window_id,
            'attendance_record_id' => $change->attendance_record_id !== null ? (int) $change->attendance_record_id : null,
            'leave_request_id' => $change->leave_request_id !== null ? (int) $change->leave_request_id : null,
            'occurred_at' => $change->occurred_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'before_values' => is_array($change->before_values) ? $change->before_values : null,
            'after_values' => is_array($change->after_values) ? $change->after_values : [],
            'reason' => $change->reason,
        ], static fn (mixed $value): bool => $value !== null);
    }

    private function parseBoolOption(mixed $value, bool $default): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if ($value === null) {
            return $default;
        }

        $parsed = filter_var((string) $value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $parsed ?? $default;
    }
}
