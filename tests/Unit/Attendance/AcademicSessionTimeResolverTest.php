<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace Tests\Unit\Attendance;

use App\Models\ClassSession;
use App\Services\Attendance\AcademicSessionTimeResolver;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AcademicSessionTimeResolverTest extends TestCase
{
    private function schedule(): array
    {
        config(['attendance.academic_time_semantics' => 'malaysia_wall_clock']);
        $session = new ClassSession;
        $session->setRawAttributes(['starts_at' => '2026-12-06 10:00:00', 'ends_at' => '2026-12-06 12:00:00'], true);

        return app(AcademicSessionTimeResolver::class)->resolve($session);
    }

    public static function openingExamples(): array
    {
        return [
            'too early' => ['09:44:00', false, null],
            'earliest' => ['09:45:00', true, '10:15:00'],
            'scheduled start' => ['10:00:00', true, '10:15:00'],
            'late opening' => ['10:20:00', true, '10:35:00'],
            'near end' => ['11:50:00', true, '12:05:00'],
            'at end' => ['12:00:00', false, null],
        ];
    }

    #[DataProvider('openingExamples')]
    public function test_confirmed_opening_boundaries(string $clock, bool $allowed, ?string $deadline): void
    {
        $schedule = $this->schedule();
        $now = CarbonImmutable::parse('2026-12-06 '.$clock, 'Asia/Kuala_Lumpur')->utc();
        $resolver = app(AcademicSessionTimeResolver::class);
        if (! $allowed) {
            $this->expectException(ValidationException::class);
        }
        $resolver->assertOpeningAllowed($schedule, $now);
        if ($allowed) {
            $this->assertSame($deadline, $resolver->lateDeadline($schedule, $now)->setTimezone('Asia/Kuala_Lumpur')->format('H:i:s'));
        }
    }

    public function test_explicit_instant_conversion_and_ten_calendar_days(): void
    {
        $schedule = $this->schedule();
        $this->assertSame('02:00:00', $schedule['starts_at']->format('H:i:s'));
        $this->assertSame('2026-12-16 04:00:00', $schedule['correction_deadline_at']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-06T10:00:00+08:00', app(AcademicSessionTimeResolver::class)->malaysiaDisplay($schedule['starts_at']));
        config(['attendance.academic_time_semantics' => 'utc_instant']);
        $session = new ClassSession;
        $session->setRawAttributes(['starts_at' => '2026-12-06 10:00:00', 'ends_at' => '2026-12-06 12:00:00'], true);
        $utc = app(AcademicSessionTimeResolver::class)->resolve($session);
        $this->assertSame(8, (int) $schedule['starts_at']->diffInHours($utc['starts_at']));
        $this->assertSame('UTC', config('app.timezone'));
    }
}
