<?php

namespace Tests\Feature\Attendance;

use App\Models\LeaveRequest;
use App\Contracts\Integration\AcademicStructureGatewayInterface;
use App\Contracts\Integration\AttendanceDataGatewayInterface;
use App\DTOs\AnalyticsFilter;
use App\Services\Analytics\Strategies\LowAttendanceRiskStrategy;
use App\Services\Analytics\Strategies\TurnUpRateStrategy;
use App\Services\Attendance\AttendanceLifecycleService;
use App\Services\Attendance\AttendanceReportingService;
use Carbon\CarbonImmutable;

class AttendanceLeaveRateTest extends AttendanceTestCase
{
    private function finalise(string $date, string $outcome): void
    {
        if ($date !== '2026-12-06') {
            $copy = $this->session->replicate();
            $copy->forceFill(['session_date' => $date, 'starts_at' => "$date 10:00:00",
                'ends_at' => "$date 12:00:00", 'status' => 'scheduled'])->save();
            $this->session = $copy;
        }
        CarbonImmutable::setTestNow("$date 02:00:00 UTC");
        if ($outcome === 'excused') {
            LeaveRequest::create(['reference_code' => uniqid('RATE'), 'student_id' => $this->student->student->id,
                'academic_term_id' => $this->termId, 'leave_type' => 'medical', 'start_date' => $date,
                'end_date' => $date, 'total_days' => 1, 'reason' => 'Approved leave rate fixture.', 'status' => 'approved']);
        }
        $this->open();
        $life = app(AttendanceLifecycleService::class);
        if (in_array($outcome, ['present', 'late'], true)) {
            $life->manual($this->tutor, $this->session, $this->student->student->id, $outcome, 'Attendance rate fixture.');
        }
        CarbonImmutable::setTestNow("$date 04:00:00 UTC");
        $life->close($this->tutor, $this->session, 'Finalise attendance rate fixture.');
        if ($outcome !== 'excused') {
            $life->verify($this->tutor, $this->session);
        }
    }

    public function test_approved_leave_does_not_change_semester_subject_weekly_or_summary_rates(): void
    {
        $this->finalise('2026-12-06', 'present');
        $this->finalise('2026-12-07', 'absent');
        $this->actingAs($this->student)->getJson('/api/attendance/my-overview')->assertOk()
            ->assertJsonPath('data.overall.attendance_percentage', 50);
        $this->finalise('2026-12-08', 'excused');
        $this->getJson('/api/attendance/my-overview')->assertOk()
            ->assertJsonPath('data.overall.attendance_percentage', 50)
            ->assertJsonPath('data.overall.total_sessions', 2)
            ->assertJsonPath('data.overall.excused', 1)
            ->assertJsonPath('data.subjects.0.attendance_percentage', 50)
            ->assertJsonPath('data.weekly.0.attendance_percentage', 50)
            ->assertJsonPath('data.weekly.1.total_sessions', 0)
            ->assertJsonPath('data.weekly.1.attendance_percentage', null)
            ->assertJsonPath('data.weekly.1.excused', 1);
        $summary = app(AttendanceReportingService::class)->summary($this->student, false, []);
        $row = $summary['records'][0];
        $this->assertEquals(50, $row['attendance_percentage']);
        $this->assertSame(2, $row['total_sessions']);
        $this->assertSame(1, $row['excused_count']);
        [$turnUp, $risk] = $this->analytics($row);
        $this->assertEquals(50, $turnUp->summary['overall_turn_up_rate']);
        $this->assertEquals(50, $risk->rows[0]['attendance_percentage']);
        $this->assertSame(2, $risk->rows[0]['total_sessions']);
    }

    public function test_leave_only_has_no_percentage_or_low_attendance_penalty(): void
    {
        $this->finalise('2026-12-06', 'excused');
        $row = app(AttendanceReportingService::class)->summary($this->student, false, [])['records'][0];
        $this->assertSame(0, $row['total_sessions']);
        $this->assertNull($row['attendance_percentage']);
        $this->assertFalse($row['low_attendance']);
        [$turnUp, $risk] = $this->analytics($row);
        $this->assertNull($turnUp->summary['overall_turn_up_rate']);
        $this->assertSame(0, $risk->summary['total_evaluated']);
        $this->assertSame(0, $risk->summary['at_risk_count']);
    }

    private function analytics(array $row): array
    {
        $structure = \Mockery::mock(AcademicStructureGatewayInterface::class);
        $structure->shouldReceive('getEnrollmentRows')->andReturn(collect());
        $structure->shouldReceive('sourceName')->andReturn('fixture');
        $attendance = \Mockery::mock(AttendanceDataGatewayInterface::class);
        $attendance->shouldReceive('getAttendanceSummaries')->andReturn(['source' => 'module2_api', 'records' => [$row]]);
        $filter = new AnalyticsFilter(academicTermId: $this->termId);

        return [(new TurnUpRateStrategy($structure, $attendance))->calculate($filter),
            (new LowAttendanceRiskStrategy($structure, $attendance))->calculate($filter)];
    }
}
