<?php

namespace Tests\Feature\Attendance;

use App\Models\AcademicTerm;
use App\Services\Attendance\AttendanceReportingService;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

class AttendanceOverviewWeeksTest extends AttendanceTestCase
{
    public static function termLengths(): array
    {
        return ['seven week semester' => [49, 7], 'fourteen week semester' => [98, 14],
            'partial final week' => [16, 3], 'exact single week' => [7, 1]];
    }

    #[DataProvider('termLengths')]
    public function test_overview_uses_actual_semester_length_and_clips_the_last_week(int $days, int $weekCount): void
    {
        $start = CarbonImmutable::parse('2026-12-01');
        $end = $start->addDays($days - 1);
        AcademicTerm::findOrFail($this->termId)->update(['end_date' => $end->toDateString()]);
        $data = app(AttendanceReportingService::class)->studentOverview($this->student, ['academic_term_id' => $this->termId]);
        $this->assertCount($weekCount, $data['weekly']);
        foreach ($data['weekly'] as $index => $week) {
            $from = $start->addWeeks($index);
            $this->assertSame($index + 1, $week['week']);
            $this->assertSame($from->toDateString(), $week['from']);
            $this->assertSame($from->addDays(6)->min($end)->toDateString(), $week['to']);
            $this->assertNull($week['attendance_percentage']);
        }
        $this->assertSame($end->toDateString(), $data['weekly'][$weekCount - 1]['to']);
    }
}
