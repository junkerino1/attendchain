<?php

/** Author: LIM SHEREEN (2509846) | Isolated Phase 7 central credential and complete report regression tests. */

namespace Tests\Feature\Attendance;

use App\Models\AttendanceRecord;
use App\Models\AttendanceRecordChange;
use App\Models\AttendanceWindow;
use App\Models\ClassSession;
use App\Models\TeachingClass;
use App\Services\Attendance\AttendanceCheckInGuard;
use App\Services\Attendance\AttendanceLifecycleService;
use App\Services\Attendance\AttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class AttendanceCentralCheckInTest extends AttendanceTestCase
{
    protected function central(string $method, string $credential, int $status = 201)
    {
        return $this->actingAs($this->student)->postJson('/api/attendance/check-ins', compact('method', 'credential'))->assertStatus($status);
    }

    protected function creds(ClassSession $session): array
    {
        return app(AttendanceLifecycleService::class)->credentials($this->tutor, $session);
    }

    protected function second(string $pin = '012345'): AttendanceWindow
    {
        $copy = ClassSession::create(['timetable_slot_id' => $this->session->timetable_slot_id, 'session_date' => '2026-12-06', 'starts_at' => '2026-12-06 10:00:00', 'ends_at' => '2026-12-06 12:00:00', 'status' => 'scheduled']);
        $w = app(AttendanceService::class)->open($this->tutor, $copy);
        $this->setPin($w, $pin);

        return $w;
    }

    protected function setPin(AttendanceWindow $w, string $pin): void
    {
        $w->forceFill(['pin_hash' => Hash::make($pin), 'pin_ciphertext' => $pin])->save();
    }

    public function test_qr_resolves_signed_window_and_reuses_pending_recording_with_no_duplicate(): void
    {
        $this->open();
        $c = $this->creds($this->session);
        $this->central('qr', $c['qr']['credential'])->assertJsonPath('data.session.course_code', 'M2COURSE')->assertJsonPath('data.record.outcome', 'present')->assertJsonPath('data.record.verification_status', 'pending');
        $this->central('qr', $c['qr']['credential'], 409);
        $this->assertSame(1, AttendanceRecordChange::where('event_type', 'attendance.checked_in')->count());
    }

    public function test_pin_selects_matching_eligible_window_with_leading_zeros(): void
    {
        $w = $this->open();
        $this->setPin($w, '000123');
        $other = $this->second();
        $this->central('pin', '000123')->assertJsonPath('data.record.class_session_id', $this->session->id);
        $this->assertNull($other->records()->first()->outcome);
    }

    public function test_ambiguous_pin_records_nothing_and_unrelated_rosters_do_not_match(): void
    {
        $w = $this->open();
        $this->setPin($w, '012345');
        $other = $this->second();
        $this->central('pin', '012345', 409)->assertJsonPath('message', "This PIN matches more than one eligible attendance session. Please scan your tutor's QR code instead.");
        $this->assertSame(0, AttendanceRecord::whereNotNull('outcome')->count());
        DB::table('attendance_records')->where('attendance_window_id', $other->id)->delete();
        $outsider = $this->user('student');
        $sid = $this->row('students', ['user_id' => $outsider->id, 'cohort_id' => $this->student->student->cohort_id, 'student_number' => 'M2DIFFERENT']);
        $membership = $this->row('student_group', ['student_id' => $sid, 'academic_group_id' => $this->groupId, 'academic_term_id' => $this->termId]);
        $row = (array) DB::table('attendance_records')->where('attendance_window_id', $w->id)->first();
        unset($row['id']);
        $row['attendance_window_id'] = $other->id;
        $row['class_session_id'] = $other->class_session_id;
        $row['student_id'] = $sid;
        $row['student_group_id'] = $membership;
        DB::table('attendance_records')->insert($row);
        $this->actingAs($outsider)->postJson('/api/attendance/check-ins', ['method' => 'pin', 'credential' => '012345'])->assertCreated()->assertJsonPath('data.record.class_session_id', $other->class_session_id);
        $this->central('pin', '012345')->assertJsonPath('data.record.class_session_id', $this->session->id);
    }

    public function test_no_candidates_invalid_and_malformed_pin_share_one_global_attempt_per_submission(): void
    {
        foreach (['123456', 'abcdef', '12345', '000001', '000002'] as $pin) {
            $this->central('pin', $pin, 422);
        }
        $this->central('pin', '000003', 429);
        $this->assertSame(5, (int) DB::table('attendance_check_in_guards')->where('guard_key', 'like', 'student:%')->sum('failures'));
    }

    public function test_cross_endpoint_limits_and_candidate_comparisons_are_not_counted_multiple_times(): void
    {
        $w = $this->open();
        $this->setPin($w, '012345');
        $this->second('654321');
        for ($i = 0; $i < 3; $i++) {
            $this->central('pin', '999999', 422);
        }
        for ($i = 0; $i < 2; $i++) {
            $this->actingAs($this->student)->postJson($this->api('/'.$this->session->id.'/check-ins'), ['method' => 'pin', 'credential' => '999999'])->assertStatus(422);
        }
        $this->central('pin', '012345', 429);
        $this->actingAs($this->student)->postJson($this->api('/'.$this->session->id.'/check-ins'), ['method' => 'pin', 'credential' => '012345'])->assertStatus(429);
        $this->assertSame(5, (int) DB::table('attendance_check_in_guards')->where('guard_key', 'like', 'student:%')->sum('failures'));
        $this->assertSame(2, (int) DB::table('attendance_pin_attempts')->sum('failures'));
    }

    public function test_tampered_expired_and_regenerated_credentials_do_not_record(): void
    {
        $this->open();
        $old = $this->creds($this->session);
        $this->central('qr', $old['qr']['credential'].'x', 422);
        $new = app(AttendanceLifecycleService::class)->credentials($this->tutor, $this->session, true);
        $this->central('qr', $old['qr']['credential'], 422);
        $this->central('pin', $old['pin'], 422);
        CarbonImmutable::setTestNow('2026-12-06 02:01:00 UTC');
        $this->central('qr', $new['qr']['credential'], 422);
        $this->assertSame(0, AttendanceRecord::whereNotNull('outcome')->count());
    }

    public function test_closed_cancelled_suspended_and_ended_sessions_are_rejected(): void
    {
        $w = $this->open();
        $c = $this->creds($this->session);
        $w->forceFill(['suspended_at' => CarbonImmutable::now('UTC')])->save();
        $this->central('qr', $c['qr']['credential'], 409);
        $this->central('pin', $c['pin'], 422);
        $w->forceFill(['suspended_at' => null])->save();
        $this->session->update(['status' => 'cancelled']);
        $this->central('qr', $c['qr']['credential'], 409);
    }

    public function test_late_and_session_specific_endpoint_still_use_original_rules(): void
    {
        $w = $this->open();
        $c = $this->creds($this->session);
        CarbonImmutable::setTestNow('2026-12-06 02:16:00 UTC');
        $this->central('pin', $c['pin'])->assertJsonPath('data.record.outcome', 'late');
        $other = $this->second('112233');
        $this->actingAs($this->student)->postJson('/api/attendance/sessions/'.$other->class_session_id.'/check-ins', ['method' => 'pin', 'credential' => '112233'])->assertCreated()->assertJsonPath('data.outcome', 'present');
    }

    public function test_existing_absent_or_excused_records_are_not_replaced_by_check_in(): void
    {
        $w = $this->open();
        $c = $this->creds($this->session);
        foreach (['absent', 'excused'] as $outcome) {
            DB::table('attendance_records')->where('attendance_window_id', $w->id)->update(['outcome' => $outcome]);
            $this->central('pin', $c['pin'], 409);
        }
        $this->assertSame(0, AttendanceRecordChange::where('event_type', 'attendance.checked_in')->count());
    }

    public function test_identity_injection_wrong_roles_and_outside_frozen_roster_are_rejected(): void
    {
        $this->actingAs($this->student)->postJson('/api/attendance/check-ins', ['method' => 'pin', 'credential' => '012345', 'student_id' => 99, 'class_session_id' => 1])->assertUnprocessable();
        $this->actingAs($this->tutor)->postJson('/api/attendance/check-ins', ['method' => 'pin', 'credential' => '012345'])->assertForbidden();
        $w = $this->open();
        $c = $this->creds($this->session);
        DB::table('attendance_records')->where('attendance_window_id', $w->id)->delete();
        $this->central('qr', $c['qr']['credential'], 403);
    }

    public function test_overview_aggregates_full_verified_counts_and_neutral_missing_weeks(): void
    {
        $this->open();
        $c = $this->creds($this->session);
        $this->central('pin', $c['pin']);
        CarbonImmutable::setTestNow('2026-12-06 04:00:00 UTC');
        $life = app(AttendanceLifecycleService::class);
        $life->close($this->tutor, $this->session, 'Completed fixture attendance.');
        $this->actingAs($this->student)->getJson('/api/attendance/my-overview')->assertOk()->assertJsonPath('data.overall.attendance_percentage', null);
        $life->verify($this->tutor, $this->session);
        $this->getJson('/api/attendance/my-overview?per_page=1')->assertOk()->assertJsonPath('data.overall.attendance_percentage', 100)->assertJsonPath('data.overall.total_sessions', 1)->assertJsonPath('data.weekly.0.attendance_percentage', 100)->assertJsonPath('data.weekly.1.attendance_percentage', null);
        $this->getJson('/api/attendance/my-overview?student_id=999')->assertForbidden();
    }

    public function test_overview_includes_subjects_without_records_without_fabricated_percentages(): void
    {
        $this->actingAs($this->student)->getJson('/api/attendance/my-overview')->assertOk()->assertJsonPath('data.overall.attendance_percentage', null)->assertJsonCount(1, 'data.subjects')->assertJsonPath('data.subjects.0.attendance_percentage', null);
    }

    public function test_new_pin_endpoint_fails_closed_before_migration_without_breaking_legacy_qr(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->assertTrue(app(AttendanceCheckInGuard::class)->available());

            return;
        }
        $this->open();
        $c = $this->creds($this->session);
        Schema::drop('attendance_check_in_guards');
        $this->central('pin', $c['pin'], 503);
        $this->central('qr', $c['qr']['credential']);
    }

    public function test_expiry_and_closure_do_not_become_successful_central_check_ins(): void
    {
        $this->open();
        $c = $this->creds($this->session);
        app(AttendanceLifecycleService::class)->close($this->tutor, $this->session, 'Explicit fixture closure.');
        $this->central('qr', $c['qr']['credential'], 422);
        $this->central('pin', $c['pin'], 422);
        $this->assertSame(0, AttendanceRecordChange::where('event_type', 'attendance.checked_in')->count());
    }

    public function test_report_uses_weighted_counts_across_classes_and_excludes_cancelled_rosters(): void
    {
        $w = $this->open();
        $this->central('pin', $this->creds($this->session)['pin']);
        $other = $this->second();
        $copy = TeachingClass::find($this->session->timetableSlot->class_id)->replicate();
        $copy->class_code = 'M2C2';
        $copy->save();
        $slot = $this->session->timetableSlot->replicate();
        $slot->class_id = $copy->id;
        $slot->save();
        DB::table('class_sessions')->where('id', $other->class_session_id)->update(['timetable_slot_id' => $slot->id]);
        DB::table('attendance_records')->where('attendance_window_id', $other->id)->update(['outcome' => 'absent', 'verification_status' => 'verified']);
        DB::table('attendance_records')->where('attendance_window_id', $w->id)->update(['verification_status' => 'verified']);
        DB::table('attendance_windows')->whereIn('id', [$w->id, $other->id])->update(['state' => 'closed', 'finalized_at' => '2026-12-06 04:00:00']);
        CarbonImmutable::setTestNow('2026-12-06 04:00:00 UTC');
        $this->actingAs($this->student)->getJson('/api/attendance/my-overview')->assertOk()->assertJsonPath('data.overall.attendance_percentage', 50)->assertJsonPath('data.overall.total_sessions', 2)->assertJsonCount(1, 'data.subjects')->assertJsonPath('data.subjects.0.total_sessions', 2);
        DB::table('class_sessions')->where('id', $other->class_session_id)->update(['status' => 'cancelled']);
        $this->getJson('/api/attendance/my-overview')->assertOk()->assertJsonPath('data.overall.attendance_percentage', 100);
    }

    public function test_own_detail_authorisation_and_configured_threshold(): void
    {
        $w = $this->open();
        $id = $w->records()->first()->id;
        $this->actingAs($this->student)->getJson('/api/attendance/records/'.$id)->assertOk()->assertJsonPath('data.id', $id);
        $outsider = $this->user('student');
        $this->row('students', ['user_id' => $outsider->id, 'cohort_id' => $this->student->student->cohort_id, 'student_number' => 'M2OUT']);
        $this->actingAs($outsider)->getJson('/api/attendance/records/'.$id)->assertForbidden();
        config(['attendchain.analytics.default_min_attendance_percentage' => 85]);
        $this->actingAs($this->student)->getJson('/api/attendance/my-overview')->assertOk()->assertJsonPath('data.overall.threshold', 85);
    }
}
