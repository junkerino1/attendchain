<?php

namespace App\Console\Commands;

use App\Models\AttendanceRecordChange;
use App\Services\Attendance\AttendanceAuditDeliveryService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class DeliverAttendanceAudits extends Command
{
    protected $signature = 'attendance:deliver-audits {--limit=100 : Maximum due events to process}';

    protected $description = 'Submit committed M2 outbox events and verify M6 blockchain receipts; retry recoverable failures.';

    public function handle(AttendanceAuditDeliveryService $delivery): int
    {
        if (! config('attendance.audit_delivery_enabled', true)) {
            $this->info('M2 audit delivery is disabled. Pending history has been retained.');

            return self::SUCCESS;
        }
        $events = AttendanceRecordChange::pendingDelivery()
            ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', CarbonImmutable::now('UTC')))
            ->where('event_type', 'not like', 'attendance.demo.%')->orderBy('id')
            ->whereNull('before_values->demo')->whereNull('after_values->demo')
            ->whereDoesntHave('window.records', fn ($q) => $q->whereNotNull('academic_snapshot->demo'))
            ->limit(max(1, min(1000, (int) $this->option('limit'))))->get();
        $failed = 0;
        foreach ($events as $event) {
            $result = $delivery->deliver($event);
            $failed += (int) ($result === 'failed');
            $this->line($event->event_id.': '.$result);
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
