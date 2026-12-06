<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace App\Services\Attendance;

use App\Models\ClassSession;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class AcademicSessionTimeResolver
{
    /** Interpret original DB clock values, never a Carbon value already cast under global UTC. */
    public function resolve(ClassSession $session): array
    {
        $semantics = config('attendance.academic_time_semantics');
        abort_unless(in_array($semantics, ['utc_instant', 'malaysia_wall_clock'], true), 503,
            'M2 academic timezone interpretation is unconfigured; M1 confirmation is required.');
        foreach (['starts_at', 'ends_at'] as $column) {
            $raw = $session->getRawOriginal($column);
            if (! is_string($raw) || ! CarbonImmutable::hasFormat($raw, 'Y-m-d H:i:s')) {
                throw ValidationException::withMessages(['session' => 'The academic schedule requires valid stored date and time values.']);
            }
        }
        $sourceZone = $semantics === 'utc_instant' ? 'UTC' : 'Asia/Kuala_Lumpur';
        $start = CarbonImmutable::parse($session->getRawOriginal('starts_at'), $sourceZone)->utc();
        $end = CarbonImmutable::parse($session->getRawOriginal('ends_at'), $sourceZone)->utc();
        if ($end->lte($start)) {
            throw ValidationException::withMessages(['session' => 'The academic schedule has an invalid time interval.']);
        }

        return [
            'starts_at' => $start,
            'ends_at' => $end,
            'earliest_open_at' => $start->subMinutes(15),
            // Calendar days are evaluated in Malaysia, then persisted as an unambiguous UTC instant.
            'correction_deadline_at' => $end->setTimezone('Asia/Kuala_Lumpur')->addDays(10)->utc(),
            'schedule_timezone' => $sourceZone,
            'schedule_semantics' => $semantics,
        ];
    }

    public function assertOpeningAllowed(array $schedule, CarbonImmutable $now): void
    {
        if ($now->lt($schedule['earliest_open_at'])) {
            throw ValidationException::withMessages(['session' => 'Attendance can open only from 15 minutes before the scheduled start.']);
        }
        if ($now->gte($schedule['ends_at'])) {
            throw ValidationException::withMessages(['session' => 'Attendance cannot open at or after the scheduled class end.']);
        }
    }

    public function lateDeadline(array $schedule, CarbonImmutable $openedAt): CarbonImmutable
    {
        return ($openedAt->gt($schedule['starts_at']) ? $openedAt : $schedule['starts_at'])->addMinutes(15);
    }

    public function malaysiaDisplay(CarbonImmutable $instant): string
    {
        return $instant->setTimezone('Asia/Kuala_Lumpur')->toIso8601String();
    }
}
