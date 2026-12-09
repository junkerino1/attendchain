<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Phase 5 independent completion regressions. */

namespace Tests\Feature\Attendance;

use App\Models\AttendanceRecord;
use App\Models\AttendanceRecordChange;
use App\Models\AttendanceWindow;
use App\Models\ClassSession;
use App\Services\Attendance\AcademicSessionTimeResolver;
use App\Services\Attendance\AttendanceAuditDeliveryService;
use App\Services\Attendance\AttendanceHistory;
use App\Services\Attendance\AttendanceReportingService;
use App\Services\Attendance\AttendanceSampleDataService;
use App\Services\Attendance\AttendanceSampleSqlExporter;
use App\Services\Attendance\Strategies\QrCheckInStrategy;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AttendanceCompletionTest extends AttendanceTestCase
{
    protected function historicalEvidence(): void
    {
        foreach (['classes', 'student_group', 'class_groups'] as $table) {
            DB::table($table)->update(['created_at' => '2026-01-01', 'updated_at' => '2026-01-01']);
        }
    }

    protected function generated(): array
    {
        $this->historicalEvidence();
        CarbonImmutable::setTestNow('2026-12-06 12:00:00 UTC');
        $service = app(AttendanceSampleDataService::class);
        $p = $service->plan($this->termId)['summary'];

        return $service->generate($this->termId, 1, null, null, (string) Str::uuid(), $p['target'], $p['plan_hash'], true);
    }

    public function test_dynamic_progress_advances_without_code_changes(): void
    {
        $this->historicalEvidence();
        DB::table('academic_terms')->where('id', $this->termId)->update(['start_date' => '2026-10-05', 'end_date' => '2027-01-24']);
        $samples = app(AttendanceSampleDataService::class);
        $clock = DB::getDriverName() === 'mysql' ? CarbonImmutable::parse(DB::selectOne('SELECT UTC_TIMESTAMP() utc_now')->utc_now, 'UTC') : CarbonImmutable::now('UTC');
        $expected = max(0, $samples->week('2026-10-05', min($clock->setTimezone('Asia/Kuala_Lumpur')->toDateString(), '2027-01-24')));
        $this->assertSame($expected, $samples->plan($this->termId)['summary']['current_academic_week']);
        // SQLite uses the controlled clock; MariaDB deliberately uses the actual server clock.
        $p = $samples->plan($this->termId, 1, null, '2026-11-01')['summary'];
        $this->assertSame(4, $p['current_academic_week']);
        $this->assertFalse($p['reference_is_real_time']);
        $this->assertSame(16, $p['term_weeks']);
    }

    public function test_unchanged_historical_membership_is_required(): void
    {
        CarbonImmutable::setTestNow('2026-12-06 12:00:00 UTC');
        DB::table('student_group')->update(['created_at' => '2030-01-01 00:00:00', 'updated_at' => '2030-01-01 00:00:00']);
        $p = app(AttendanceSampleDataService::class)->plan($this->termId)['summary'];
        $this->assertSame(0, $p['records']);
        $this->assertSame([$this->session->id], $p['skipped']['historical_eligibility_not_established']);
    }

    public function test_dynamic_command_resolves_single_current_published_term(): void
    {
        $this->historicalEvidence();
        $this->artisan('attendance:sample-data', ['--connection' => 'm2_test'])->assertSuccessful();
        $this->assertSame(0, AttendanceWindow::count());
    }

    public function test_out_of_term_session_is_never_seeded(): void
    {
        $this->historicalEvidence();
        DB::table('academic_terms')->where('id', $this->termId)->update(['end_date' => '2026-12-05']);
        $p = app(AttendanceSampleDataService::class)->plan($this->termId)['summary'];
        $this->assertSame(0, $p['records']);
        $this->assertSame([$this->session->id], $p['skipped']['outside_term']);
    }

    public function test_records_endpoint_is_scoped_filtered_paginated_and_sort_validated(): void
    {
        $this->generated();
        $url = '/api/attendance/records?verification_status=verified&class_id='.$this->session->timetableSlot->class_id;
        $this->actingAs($this->tutor)->getJson($url.'&per_page=1&sort=student&direction=asc')->assertOk()
            ->assertJsonPath('data.pagination.total', 1)->assertJsonCount(1, 'data.records');
        $this->getJson($url.'&search=DOESNOTEXIST')->assertOk()->assertJsonCount(0, 'data.records');
        $this->getJson($url.'&sort=id%20desc')->assertUnprocessable();
        $this->actingAs($this->student)->getJson('/api/attendance/records?student_id=999999')->assertForbidden();
        $this->actingAs($this->user('tutor'))->getJson('/api/attendance/records')->assertOk()->assertJsonCount(0, 'data.records');
    }

    public function test_session_history_includes_window_events_but_denies_student_and_unrelated_tutor(): void
    {
        $this->generated();
        $url = '/api/attendance/sessions/'.$this->session->id.'/changes';
        $this->actingAs($this->tutor)->getJson($url)->assertOk()->assertJsonPath('data.pagination.total', 4);
        $this->actingAs($this->student)->getJson($url)->assertForbidden();
        $this->actingAs($this->user('tutor'))->getJson($url)->assertForbidden();
    }

    public function test_roster_pending_filter_and_unknown_query_sort_cannot_expand_scope(): void
    {
        $this->generated();
        $url = '/api/attendance/sessions/'.$this->session->id.'/roster';
        $this->actingAs($this->tutor)->getJson($url.'?verification_status=pending')->assertOk()->assertJsonCount(0, 'data.records');
        $this->getJson($url.'?verification_status=verified')->assertOk()->assertJsonCount(1, 'data.records');
        $this->getJson($url.'?sort=invalid')->assertUnprocessable();
    }

    public function test_punctuality_and_risk_are_verification_aware_actual_metrics(): void
    {
        $this->generated();
        $reports = app(AttendanceReportingService::class);
        $summary = $reports->summary($this->student, false, ['class_id' => $this->session->timetableSlot->class_id]);
        $this->assertEquals(100, $summary['records'][0]['punctuality_percentage']);
        $this->assertFalse($summary['records'][0]['low_attendance']);
        $r = AttendanceRecord::first();
        $r->forceFill(['outcome' => 'absent'])->save();
        $summary = $reports->summary($this->student, false, []);
        $this->assertNull($summary['records'][0]['punctuality_percentage']);
        $this->assertTrue($summary['records'][0]['low_attendance']);
        $r->forceFill(['verification_status' => 'pending'])->save();
        $summary = $reports->summary($this->student, false, []);
        $this->assertNull($summary['records'][0]['attendance_percentage']);
        $this->assertFalse($summary['records'][0]['low_attendance']);
    }

    public function test_later_real_action_on_demo_window_never_enters_external_delivery(): void
    {
        $this->generated();
        $event = app(AttendanceHistory::class)->record(AttendanceWindow::first(), AttendanceRecord::first(), $this->tutor,
            'attendance.corrected', null, ['changed' => true], 'Isolated correction history.');
        config(['attendance.audit_delivery_enabled' => true]);
        $this->assertSame('synthetic_disabled', app(AttendanceAuditDeliveryService::class)->deliver($event));
        $this->assertSame(0, $event->fresh()->attempts);
    }

    public function test_sql_export_is_m2_only_without_credentials_or_user_details(): void
    {
        $this->generated();
        $sql = app(AttendanceSampleSqlExporter::class)->sql();
        $this->assertStringContainsString('INSERT INTO `attendance_records`', $sql);
        $this->assertStringContainsString('START TRANSACTION;', $sql);
        $this->assertStringNotContainsString('INSERT INTO `users`', $sql);
        $this->assertStringNotContainsString($this->student->email, $sql);
        $this->assertStringNotContainsString('DROP TABLE', $sql);
        $this->assertStringNotContainsString('DELETE FROM', $sql);
        $this->assertSame(1, AttendanceRecord::count());
    }

    public function test_maintenance_rejects_target_mismatch_without_writes(): void
    {
        $this->artisan('attendance:maintain', ['--connection' => 'm2_test', '--target' => 'wrong'])->assertFailed();
        $this->assertSame(0, AttendanceWindow::count());
    }

    public function test_m2_maintenance_is_idempotent_and_never_creates_unopened_attendance(): void
    {
        $this->open();
        CarbonImmutable::setTestNow('2026-12-07 02:00:00 UTC');
        $target = app(AttendanceSampleDataService::class)->target();
        $this->artisan('attendance:maintain', ['--connection' => 'm2_test', '--target' => $target])->assertSuccessful();
        $this->assertSame('absent', AttendanceRecord::first()->outcome->value);
        $history = AttendanceRecordChange::count();
        $this->artisan('attendance:maintain', ['--connection' => 'm2_test', '--target' => $target])->assertSuccessful();
        $this->assertSame($history, AttendanceRecordChange::count());
        $this->assertSame(1, AttendanceWindow::count());
    }

    public function test_missing_clock_values_fail_validation_instead_of_using_now(): void
    {
        $session = new ClassSession;
        $session->setRawAttributes(['starts_at' => null, 'ends_at' => null]);
        $this->expectException(ValidationException::class);
        app(AcademicSessionTimeResolver::class)->resolve($session);
    }

    public function test_expired_window_rejects_valid_pin_before_scheduler_runs(): void
    {
        $window = $this->open();
        $pin = $window->pin_ciphertext;
        $qr = app(QrCheckInStrategy::class)->issue($window, CarbonImmutable::now('UTC'))['credential'];
        CarbonImmutable::setTestNow('2026-12-06 04:00:00 UTC');
        $this->actingAs($this->student)->postJson('/api/attendance/sessions/'.$this->session->id.'/check-ins',
            ['method' => 'qr', 'credential' => $qr], $this->mobileHeaders())->assertConflict()
            ->assertJsonPath('data.code', 'ATTENDANCE_CLOSED');
        $this->actingAs($this->student)->postJson('/api/attendance/sessions/'.$this->session->id.'/check-ins',
            ['method' => 'pin', 'credential' => $pin], $this->mobileHeaders())->assertUnprocessable()
            ->assertJsonPath('data.code', 'QR_JWT_REQUIRED');
        $this->assertNull(AttendanceRecord::first()->outcome);
    }

    public function test_sql_export_is_executable_and_does_not_disable_foreign_keys(): void
    {
        $this->generated();
        $sql = app(AttendanceSampleSqlExporter::class)->sql();
        $this->assertStringNotContainsString('FOREIGN_KEY_CHECKS', $sql);
        $inserts = preg_grep('/^INSERT INTO /', explode("\n", $sql));
        $this->assertCount(6, $inserts);
        if (DB::getDriverName() === 'mysql') {
            // A duplicate import must fail rather than silently overwrite the existing demonstration.
            try {
                DB::unprepared(array_values($inserts)[0]);
                $this->fail('Duplicate SQL insert unexpectedly succeeded.');
            } catch (QueryException $exception) {
                $this->assertSame('23000', $exception->errorInfo[0]);
            }
            // Only synthetic fixtures in the already guarded local m2_test transaction.
            foreach (['attendance_record_changes', 'attendance_records', 'attendance_windows'] as $table) {
                DB::table($table)->delete();
            }
            foreach ($inserts as $insert) {
                DB::unprepared($insert);
            }
            $this->assertSame(1, AttendanceWindow::count());
            $this->assertSame(1, AttendanceRecord::count());
            $this->assertSame(4, AttendanceRecordChange::count());
            if (false) {
            }
        }
    }

    public function test_persistence_error_boundary_never_exposes_sql_or_bindings(): void
    {
        $reports = $this->createMock(AttendanceReportingService::class);
        $reports->method('summary')->willThrowException(new QueryException('mysql', 'PRIVATE_SQL_BINDING_MARKER', [], new \PDOException('PRIVATE_DRIVER_MARKER')));
        $this->app->instance(AttendanceReportingService::class, $reports);
        $response = $this->actingAs($this->student)->getJson('/api/attendance/analytics-summary')->assertStatus(503);
        $response->assertJsonPath('data', null);
        $this->assertStringNotContainsString('PRIVATE_', $response->getContent());
    }
}
