<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Sample-data safety and reporting tests. */

namespace Tests\Feature\Attendance;

use App\Models\AttendanceRecord;
use App\Models\AttendanceRecordChange;
use App\Models\AttendanceWindow;
use App\Models\ClassSession;
use App\Models\LeaveRequest;
use App\Services\Attendance\AttendanceAuditDeliveryService;
use App\Services\Attendance\AttendanceHistory;
use App\Services\Attendance\AttendanceReportingService;
use App\Services\Attendance\AttendanceSampleDataService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AttendanceSampleDataTest extends AttendanceTestCase
{
    protected AttendanceSampleDataService $samples;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-06 12:00:00 UTC');
        $this->samples = app(AttendanceSampleDataService::class);
        foreach (['classes', 'student_group'] as $table) {
            DB::table($table)->update(['created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00']);
        }
    }

    protected function preview(): array
    {
        return $this->samples->plan($this->termId, 1, 4, '2026-12-22');
    }

    protected function generate(?array $plan = null, ?string $run = null): array
    {
        $plan ??= $this->preview();

        return $this->samples->generate($this->termId, 1, 4, '2026-12-22', $run ?? (string) Str::uuid(),
            $plan['summary']['target'], $plan['summary']['plan_hash'], true);
    }

    public function test_weeks_are_term_anchored_and_not_month_or_iso_weeks(): void
    {
        $this->assertSame(1, $this->samples->week('2026-10-05', '2026-10-11'));
        $this->assertSame(2, $this->samples->week('2026-10-05', '2026-10-12'));
        $this->assertSame(4, $this->samples->week('2026-10-05', '2026-11-01'));
        $this->assertSame(0, $this->samples->week('2026-10-05', '2026-10-04'));
    }

    public function test_preview_uses_only_eligible_roster_and_has_no_writes(): void
    {
        $unrelated = $this->user('student');
        $plan = $this->preview();
        $this->assertSame(1, $plan['summary']['records']);
        $this->assertSame(1, $plan['summary']['windows']);
        $this->assertSame($this->student->student->id, $plan['rows'][0]['membership']->student_id);
        $this->assertNotSame($unrelated->id, $this->student->id);
        $this->assertSame(0, AttendanceWindow::count());
    }

    public function test_generated_history_is_system_labelled_and_never_delivered(): void
    {
        $result = $this->generate();
        $record = AttendanceRecord::firstOrFail();
        $this->assertSame($result['run_id'], $record->academic_snapshot['demo']['run_id']);
        $this->assertTrue($record->academic_snapshot['demo']['synthetic']);
        $this->assertSame('manual', $record->recording_method);
        $this->assertNull($record->recorded_by_user_id);
        $this->assertSame(0, AttendanceRecordChange::whereNotNull('actor_user_id')->count());
        $this->assertNull(AttendanceWindow::first()->pin_hash);
        $this->actingAs($this->student)->getJson('/api/attendance/my-records')->assertOk()
            ->assertJsonPath('data.records.0.demonstration.synthetic', true)
            ->assertJsonPath('data.records.0.demonstration.run_id', $result['run_id']);
        $this->actingAs($this->tutor)->getJson('/api/attendance/sessions/'.$this->session->id)->assertOk()
            ->assertJsonPath('data.window.is_demonstration', true);
        config(['attendance.audit_delivery_enabled' => true]);
        $this->assertSame('synthetic_disabled', app(AttendanceAuditDeliveryService::class)->deliver(AttendanceRecordChange::first()));
    }

    public function test_repeat_generation_skips_existing_records_without_duplicate_or_overwrite(): void
    {
        $result = $this->generate();
        $original = AttendanceRecord::first()->getRawOriginal();
        $second = $this->generate(null, $result['run_id']);
        $this->assertSame(0, $second['records']);
        $this->assertSame($original, AttendanceRecord::first()->getRawOriginal());
        $this->assertSame(1, AttendanceWindow::count());
    }

    public function test_stale_preview_is_rejected_and_existing_attendance_is_preserved(): void
    {
        $plan = $this->preview();
        $this->generate($plan);
        $this->expectException(HttpException::class);
        $this->generate($plan);
    }

    public function test_target_mismatch_prevents_all_writes(): void
    {
        $plan = $this->preview();
        try {
            $this->samples->generate($this->termId, 1, 4, '2026-12-22', (string) Str::uuid(), 'wrong', $plan['summary']['plan_hash'], true);
            $this->fail('Target mismatch accepted.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
            $this->assertSame(0, AttendanceRecord::count());
        }
    }

    public function test_demo_confirmation_is_required(): void
    {
        $p = $this->preview()['summary'];
        $this->expectException(HttpException::class);
        $this->samples->generate($this->termId, 1, 4, '2026-12-22', (string) Str::uuid(), $p['target'], $p['plan_hash'], false);
    }

    public function test_unconfirmed_timestamp_semantics_fail_closed(): void
    {
        config(['attendance.academic_time_semantics' => null]);
        $this->expectException(HttpException::class);
        $this->preview();
    }

    public function test_cancelled_and_future_sessions_are_excluded_even_with_future_reference(): void
    {
        DB::table('academic_terms')->where('id', $this->termId)->update(['start_date' => '2099-12-01', 'end_date' => '2099-12-31']);
        $this->session->update(['status' => 'cancelled', 'session_date' => '2099-12-06',
            'starts_at' => '2099-12-06 10:00:00', 'ends_at' => '2099-12-06 12:00:00']);
        ClassSession::create(['timetable_slot_id' => $this->session->timetable_slot_id, 'session_date' => '2099-12-07',
            'starts_at' => '2099-12-07 10:00:00', 'ends_at' => '2099-12-07 12:00:00', 'status' => 'scheduled']);
        $p = $this->samples->plan($this->termId, 1, 4, '2099-12-22')['summary'];
        $this->assertSame(0, $p['records']);
        $this->assertCount(2, $p['skipped']['outside_week_range']);
        $this->assertSame(0, $p['current_academic_week']);
    }

    public function test_excused_requires_real_approved_scoped_leave(): void
    {
        $leave = LeaveRequest::create(['reference_code' => uniqid('M2DEMO'), 'student_id' => $this->student->student->id,
            'academic_term_id' => $this->termId, 'start_date' => '2026-12-06', 'end_date' => '2026-12-06',
            'leave_type' => 'medical', 'total_days' => 1, 'reason' => 'Isolated fixture', 'status' => 'pending']);
        $this->assertNotSame('excused', $this->preview()['rows'][0]['outcome']);
        $leave->update(['status' => 'approved']);
        $this->generate();
        $r = AttendanceRecord::first();
        $this->assertSame('excused', $r->outcome->value);
        $this->assertSame($leave->id, $r->leave_request_id);
        $this->assertNull($r->checked_in_at);
    }

    public function test_timestamps_and_official_percentage_are_derived_from_records(): void
    {
        $this->generate();
        $r = AttendanceRecord::first();
        $w = $r->window;
        $this->assertTrue($w->first_opened_at->gte($w->scheduled_starts_at->subMinutes(15)));
        $this->assertTrue($r->verified_at->gt($r->recorded_at));
        if ($r->outcome->value === 'present') {
            $this->assertTrue($r->checked_in_at->betweenIncluded($w->first_opened_at, $w->late_deadline_at));
        } elseif ($r->outcome->value === 'late') {
            $this->assertTrue($r->checked_in_at->gt($w->late_deadline_at) && $r->checked_in_at->lt($w->closed_at));
        } else {
            $this->assertNull($r->checked_in_at);
        }
        $summary = app(AttendanceReportingService::class)->summary(null, true, ['academic_term_id' => $this->termId]);
        $this->assertSame(1, $summary['records'][0]['total_sessions']);
        $this->assertEquals($r->outcome->value === 'absent' ? 0 : 100, $summary['records'][0]['attendance_percentage']);
    }

    public function test_targeted_withdrawal_preserves_all_history_and_excludes_official_totals(): void
    {
        $run = $this->generate()['run_id'];
        $count = AttendanceRecordChange::count();
        $target = $this->samples->target();
        $this->samples->withdraw($run, $target, false);
        $this->assertNull(AttendanceWindow::first()->suspended_at);
        $this->samples->withdraw($run, $target, true);
        $this->assertSame(1, AttendanceRecord::count());
        $this->assertSame($count + 1, AttendanceRecordChange::count());
        $summary = app(AttendanceReportingService::class)->summary(null, true, ['academic_term_id' => $this->termId]);
        $this->assertSame(0, $summary['records'][0]['total_sessions']);
        $this->samples->withdraw($run, $target, true);
        $this->assertSame($count + 1, AttendanceRecordChange::count());
    }

    public function test_withdrawal_refuses_subsequent_genuine_operational_changes(): void
    {
        $run = $this->generate()['run_id'];
        app(AttendanceHistory::class)->record(AttendanceWindow::first(), null, $this->tutor,
            'attendance.verified', null, ['reviewed' => true]);
        $this->expectException(HttpException::class);
        $this->samples->withdraw($run, $this->samples->target(), true);
    }

    public function test_week_four_has_pending_and_verified_records_without_unverified_official_totals(): void
    {
        DB::table('academic_terms')->where('id', $this->termId)->update(['start_date' => '2026-11-10']);
        foreach ([1, 2, 3] as $n) {
            $id = $this->row('students', ['user_id' => $this->user('student')->id, 'cohort_id' => $this->student->student->cohort_id,
                'student_number' => 'DEMO'.$n]);
            $this->row('student_group', ['student_id' => $id, 'academic_group_id' => $this->groupId, 'academic_term_id' => $this->termId]);
        }
        DB::table('student_group')->update(['created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00']);
        ClassSession::create(['timetable_slot_id' => $this->session->timetable_slot_id, 'session_date' => '2026-12-03',
            'starts_at' => '2026-12-03 10:00:00', 'ends_at' => '2026-12-03 12:00:00', 'status' => 'completed']);
        $p = $this->samples->plan($this->termId, 1, 4, '2026-12-06');
        $this->assertGreaterThan(0, $p['summary']['verification']['pending']);
        $this->assertGreaterThan(0, $p['summary']['verification']['verified']);
        $this->assertSame(8, $p['summary']['records']);
    }

    public function test_cli_preview_requires_explicit_connection_and_does_not_write(): void
    {
        $this->artisan('attendance:sample-data')->assertFailed();
        $this->artisan('attendance:sample-data', ['--connection' => 'm2_test', '--term' => $this->termId,
            '--reference' => '2026-12-22'])->assertSuccessful();
        $this->assertSame(0, AttendanceWindow::count());
    }
}
