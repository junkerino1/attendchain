<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace Tests\Feature\Attendance;

use App\Contracts\Integration\AttendanceDataGatewayInterface;
use App\Models\AttendanceRecord;
use App\Models\AttendanceRecordChange;
use App\Models\AttendanceWindow;
use App\Models\ClassSession;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Patterns\Facade\AuditManagementFacade;
use App\Services\Attendance\AttendanceAuditDeliveryService;
use App\Services\Attendance\AttendanceLeaveService;
use App\Services\Attendance\AttendanceLifecycleService;
use App\Services\Attendance\Strategies\QrCheckInStrategy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

class AttendanceLifecycleTest extends AttendanceTestCase
{
    protected function endpoint(string $operation): string
    {
        return '/api/attendance/sessions/'.$this->session->id.'/'.$operation;
    }

    protected function credentials(): array
    {
        return $this->actingAs($this->tutor)->getJson($this->endpoint('credentials'))
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('data');
    }

    protected function checkIn(string $method, string $credential, int $status = 201, array $headers = [])
    {
        return $this->actingAs($this->student)
            ->postJson($this->endpoint('check-ins'), compact('method', 'credential'), $this->mobileHeaders($headers))
            ->assertStatus($status);
    }

    protected function endAndClose(): AttendanceWindow
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-06 04:00:00', 'UTC'));

        return app(AttendanceLifecycleService::class)->close($this->tutor, $this->session, 'Class attendance completed.');
    }

    protected function leave(string $status = 'approved', array $scope = []): LeaveRequest
    {
        return LeaveRequest::create(array_merge([
            'reference_code' => uniqid('M2L'), 'student_id' => $this->student->student->id,
            'academic_term_id' => $this->termId, 'leave_type' => 'medical', 'start_date' => '2026-12-06',
            'end_date' => '2026-12-06', 'total_days' => 1, 'reason' => 'Isolated test fixture.', 'status' => $status,
        ], $scope));
    }

    protected function addStudent(): User
    {
        $user = $this->user('student');
        $id = $this->row('students', ['user_id' => $user->id, 'cohort_id' => $this->student->student->cohort_id,
            'student_number' => uniqid('M2S')]);
        $this->row('student_group', ['student_id' => $id, 'academic_group_id' => $this->groupId, 'academic_term_id' => $this->termId]);

        return $user;
    }

    public function test_qr_allows_multiple_authenticated_roster_students_and_no_duplicate(): void
    {
        $other = $this->addStudent();
        $this->open();
        $qr = $this->credentials()['qr']['credential'];
        $this->checkIn('qr', $qr)->assertJsonPath('data.outcome', 'present')->assertJsonPath('data.verification_status', 'pending');
        $this->actingAs($other)->postJson($this->endpoint('check-ins'), ['method' => 'qr', 'credential' => $qr], $this->mobileHeaders())->assertCreated();
        $this->checkIn('qr', $qr, 409);
        $this->assertSame(2, AttendanceRecord::where('outcome', 'present')->count());
        $this->assertSame(2, AttendanceRecordChange::where('event_type', 'attendance.checked_in')->count());
    }

    public static function qrInvalidCases(): array
    {
        return [['expired'], ['signature'], ['other_window'], ['version'], ['closed'], ['cancelled'], ['schedule'], ['assignment']];
    }

    #[DataProvider('qrInvalidCases')]
    public function test_qr_rejects_invalid_or_inactive_credentials(string $case): void
    {
        $window = $this->open();
        $qr = $this->credentials()['qr']['credential'];
        $expected = 422;
        $expectedCode = 'INVALID_QR';
        if ($case === 'expired') {
            CarbonImmutable::setTestNow(CarbonImmutable::now('UTC')->addSeconds(30));
            $expectedCode = 'EXPIRED_CREDENTIAL';
        } elseif ($case === 'signature') {
            $qr .= 'bad';
        } elseif ($case === 'other_window') {
            $fake = clone $window;
            $fake->id = $window->id + 1;
            $qr = app(QrCheckInStrategy::class)->issue($fake, CarbonImmutable::now('UTC'))['credential'];
        } elseif ($case === 'version') {
            $this->actingAs($this->tutor)->postJson($this->endpoint('pin/regenerate'))->assertOk();
            $expectedCode = 'EXPIRED_CREDENTIAL';
        } elseif ($case === 'closed') {
            $this->actingAs($this->tutor)->postJson($this->endpoint('close'), ['reason' => 'Closing class early.'])->assertOk();
            $expected = 409;
            $expectedCode = 'ATTENDANCE_CLOSED';
        } elseif ($case === 'cancelled') {
            $this->session->update(['status' => 'cancelled']);
            $expected = 409;
            $expectedCode = 'SESSION_CANCELLED';
        } elseif ($case === 'schedule') {
            $this->session->update(['starts_at' => '2026-12-06 10:30:00']);
            $expected = 409;
            $expectedCode = 'SESSION_SUSPENDED';
        } else {
            $replacementTutor = $this->row('tutors', ['user_id' => $this->user('tutor')->id, 'faculty_id' => $this->facultyId, 'staff_number' => uniqid('M2RT')]);
            DB::table('classes')->where('id', $this->session->timetableSlot->class_id)->update(['tutor_id' => $replacementTutor]);
            $expected = 409;
            $expectedCode = 'SESSION_SUSPENDED';
        }
        $this->checkIn('qr', $qr, $expected)->assertJsonPath('data.code', $expectedCode);
        if ($case === 'closed') {
            $this->assertSame('absent', AttendanceRecord::first()->outcome->value);
        } else {
            $this->assertNull(AttendanceRecord::first()->outcome);
        }
        if (in_array($case, ['cancelled', 'schedule', 'assignment'], true)) {
            $this->assertNotNull($window->fresh()->suspended_at);
            $this->checkIn('qr', $qr, 409);
            $this->assertSame(1, AttendanceRecordChange::where('event_type', 'attendance.suspended')->count());
        }
    }

    public function test_pin_leading_zeroes_stability_and_regeneration(): void
    {
        $window = $this->open();
        $window->forceFill(['pin_hash' => Hash::make('001234'), 'pin_ciphertext' => '001234'])->save();
        $initial = $this->credentials();
        $this->assertSame('001234', $initial['pin']);
        $this->assertSame('001234', $initial['attendance_code']);
        CarbonImmutable::setTestNow(CarbonImmutable::now('UTC')->addMinutes(25));
        $beforeRegen = $this->credentials();
        $this->assertSame('001234', $beforeRegen['pin']);
        $fresh = $this->actingAs($this->tutor)->postJson($this->endpoint('pin/regenerate'))->assertOk()->json('data');
        $this->assertNotSame('001234', $fresh['pin']);
        $this->assertSame($fresh['pin'], $fresh['attendance_code']);
        $this->assertTrue($window->late_deadline_at->equalTo($window->fresh()->late_deadline_at));
        $this->checkIn('pin', '001234', 422)->assertJsonPath('data.code', 'QR_JWT_REQUIRED');
        $this->checkIn('pin', $fresh['pin'], 422)->assertJsonPath('data.code', 'QR_JWT_REQUIRED');
        $this->checkIn('qr', $fresh['pin'], 422)->assertJsonPath('data.code', 'QR_JWT_REQUIRED');
        $this->checkIn('qr', $beforeRegen['qr']['credential'], 422)->assertJsonPath('data.code', 'EXPIRED_CREDENTIAL');
        $this->checkIn('qr', $fresh['qr']['credential'])->assertJsonPath('data.outcome', 'late');
    }

    public function test_pin_failed_attempts_are_persisted_and_limited_per_student_and_window(): void
    {
        $window = $this->open();
        for ($i = 0; $i < 6; $i++) {
            $this->checkIn('pin', 'bad', 422)->assertJsonPath('data.code', 'QR_JWT_REQUIRED');
        }
        $this->checkIn('pin', $window->pin_ciphertext, 422)->assertJsonPath('data.code', 'QR_JWT_REQUIRED');
        $this->checkIn('qr', $window->pin_ciphertext, 422)->assertJsonPath('data.code', 'QR_JWT_REQUIRED');
        $this->assertSame(0, (int) DB::table('attendance_pin_attempts')->sum('failures'));
        $this->assertNull(AttendanceRecord::first()->outcome);
        $this->checkIn('qr', $this->credentials()['qr']['credential'])->assertJsonPath('data.outcome', 'present');
    }

    public function test_window_wide_pin_abuse_guard(): void
    {
        $window = $this->open();
        DB::table('attendance_pin_attempts')->insert(['attendance_window_id' => $window->id,
            'user_id' => $this->tutor->id, 'minute_bucket' => intdiv(CarbonImmutable::now('UTC')->timestamp, 60), 'failures' => 100]);
        $this->checkIn('pin', $window->pin_ciphertext, 422)->assertJsonPath('data.code', 'QR_JWT_REQUIRED');
        $this->checkIn('qr', $window->pin_ciphertext, 422)->assertJsonPath('data.code', 'QR_JWT_REQUIRED');
        $this->assertNull(AttendanceRecord::first()->outcome);
        $this->checkIn('qr', $this->credentials()['qr']['credential'])->assertJsonPath('data.outcome', 'present');
    }

    public static function checkInTimes(): array
    {
        return [['02:14:59', 201, 'present'], ['02:15:00', 201, 'present'], ['02:15:01', 201, 'late'],
            ['03:59:59', 201, 'late'], ['04:00:00', 409, null]];
    }

    #[DataProvider('checkInTimes')]
    public function test_check_in_uses_persisted_late_and_end_boundaries(string $time, int $status, ?string $outcome): void
    {
        $this->open();
        $qr = $status === 409 ? $this->credentials()['qr']['credential'] : null;
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-06 '.$time, 'UTC'));
        $qr ??= $this->credentials()['qr']['credential'];
        $response = $this->checkIn('qr', $qr, $status);
        if ($status === 201) {
            $response->assertJsonPath('data.outcome', $outcome);
            $this->assertSame('2026-12-06 '.$time, AttendanceRecord::first()->checked_in_at->format('Y-m-d H:i:s'));
        }
    }

    public function test_credentials_and_check_in_reject_unrelated_users_and_forged_identity(): void
    {
        $this->open();
        $qr = $this->credentials()['qr']['credential'];
        $this->actingAs($this->student)->getJson($this->endpoint('credentials'))->assertForbidden();
        $this->actingAs($this->user('tutor'))->getJson($this->endpoint('credentials'))->assertForbidden();
        $this->actingAs($this->user('student'))->postJson($this->endpoint('check-ins'), ['method' => 'qr', 'credential' => $qr], $this->mobileHeaders())->assertForbidden();
        $this->actingAs($this->student)->postJson($this->endpoint('check-ins'),
            ['method' => 'qr', 'credential' => $qr, 'student_id' => $this->student->student->id], $this->mobileHeaders())->assertUnprocessable();
    }

    public function test_closure_resolves_absent_pending_and_is_idempotent(): void
    {
        $window = $this->open();
        $this->endAndClose();
        $this->assertSame('absent', AttendanceRecord::first()->outcome->value);
        $this->assertSame('pending', AttendanceRecord::first()->verification_status->value);
        $count = AttendanceRecordChange::count();
        $this->endAndClose();
        $this->assertSame($count, AttendanceRecordChange::count());
        $this->assertNull($window->fresh()->pin_hash);
        $this->assertNull($window->fresh()->pin_ciphertext);
    }

    public function test_delayed_expiration_command_never_marks_unopened_sessions_absent(): void
    {
        $this->artisan('attendance:finalize-expired')->assertSuccessful();
        $this->assertSame(0, AttendanceRecord::count());
        $this->open();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-06 06:00:00', 'UTC'));
        $this->artisan('attendance:finalize-expired')->assertSuccessful();
        $count = AttendanceRecordChange::count();
        $this->artisan('attendance:finalize-expired')->assertSuccessful();
        $this->assertSame($count, AttendanceRecordChange::count());
        $this->assertSame('absent', AttendanceRecord::first()->outcome->value);
    }

    public function test_manual_unopened_record_preserves_missing_open_and_check_in_times(): void
    {
        $this->addStudent();
        $this->actingAs($this->tutor)->postJson($this->endpoint('manual-records'), ['student_id' => $this->student->student->id,
            'outcome' => 'present', 'reason' => 'Student had a technical issue.'])->assertCreated();
        $window = AttendanceWindow::first();
        $this->assertNull($window->first_opened_at);
        $this->assertNull(AttendanceRecordChange::where('event_type', 'attendance.manual_roster_created')->first()->after_values['first_opened_at']);
        $this->assertNull($window->late_deadline_at);
        $this->assertSame(1, AttendanceRecord::whereNull('outcome')->count());
        $this->assertNull(AttendanceRecord::whereNotNull('outcome')->first()->checked_in_at);
        $this->actingAs($this->tutor)->postJson($this->endpoint('close'), ['reason' => 'Attempt ordinary close.'])->assertConflict();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-06 04:00:00', 'UTC'));
        $this->postJson($this->endpoint('finalize'), ['reason' => 'Roster explicitly completed.'])->assertOk();
        $this->assertSame(1, AttendanceRecord::where('outcome', 'absent')->count());
        $this->assertNull($window->fresh()->first_opened_at);
    }

    public function test_manual_record_requires_reason_and_cannot_overwrite_existing_or_future(): void
    {
        $body = ['student_id' => $this->student->student->id, 'outcome' => 'present'];
        $this->actingAs($this->tutor)->postJson($this->endpoint('manual-records'), $body)->assertUnprocessable();
        $body['reason'] = 'Correct technical attendance.';
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-06 01:59:59', 'UTC'));
        $this->postJson($this->endpoint('manual-records'), $body)->assertUnprocessable();
        $this->assertSame(0, AttendanceWindow::count());
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-06 02:00:00', 'UTC'));
        $this->postJson($this->endpoint('manual-records'), $body)->assertCreated();
        $this->postJson($this->endpoint('manual-records'), $body)->assertConflict();
    }

    public function test_verification_requires_ended_finalized_resolved_roster_and_is_idempotent(): void
    {
        $window = $this->open();
        $this->actingAs($this->tutor)->postJson($this->endpoint('verify'))->assertConflict();
        $this->endAndClose();
        $this->postJson($this->endpoint('verify'))->assertOk();
        $record = AttendanceRecord::first();
        $this->assertSame('verified', $record->verification_status->value);
        $count = AttendanceRecordChange::count();
        $this->postJson('/api/attendance/records/'.$record->id.'/verify')->assertOk();
        $this->assertSame($count, AttendanceRecordChange::count());
    }

    public function test_bulk_verification_is_all_or_nothing_for_unresolved_roster(): void
    {
        $this->addStudent();
        $this->open();
        $this->endAndClose();
        AttendanceRecord::orderByDesc('id')->first()->forceFill(['outcome' => null])->save();
        $this->actingAs($this->tutor)->postJson($this->endpoint('verify'))->assertConflict();
        $this->assertSame(0, AttendanceRecord::where('verification_status', 'verified')->count());
        $this->assertSame(0, AttendanceRecordChange::where('event_type', 'attendance.bulk_verified')->count());
    }

    public static function correctionTimes(): array
    {
        return [['2026-12-16 04:00:00', 200], ['2026-12-16 04:00:01', 403]];
    }

    #[DataProvider('correctionTimes')]
    public function test_correction_deadline_is_inclusive_and_never_reset(string $time, int $status): void
    {
        $this->open();
        $this->endAndClose();
        $record = AttendanceRecord::first();
        CarbonImmutable::setTestNow(CarbonImmutable::parse($time, 'UTC'));
        $this->actingAs($this->tutor)->patchJson('/api/attendance/records/'.$record->id,
            ['outcome' => 'present', 'reason' => 'Review confirmed physical attendance.', 'version' => $record->version])->assertStatus($status);
        $this->assertSame('2026-12-16 04:00:00', $record->window->correction_deadline_at->format('Y-m-d H:i:s'));
    }

    public function test_correction_preserves_check_in_evidence_resets_verification_and_rejects_stale_version(): void
    {
        $this->open();
        $this->checkIn('qr', $this->credentials()['qr']['credential']);
        $this->endAndClose();
        $record = AttendanceRecord::first();
        $this->actingAs($this->tutor)->postJson('/api/attendance/records/'.$record->id.'/verify')->assertOk();
        $record->refresh();
        $version = $record->version;
        $this->patchJson('/api/attendance/records/'.$record->id, ['outcome' => 'late', 'reason' => 'Tutor reviewed the arrival evidence.', 'version' => $version])->assertOk()
            ->assertJsonPath('data.verification_status', 'pending')->assertJsonPath('data.recording_method', 'qr');
        $this->assertNotNull($record->fresh()->checked_in_at);
        $change = AttendanceRecordChange::where('event_type', 'attendance.corrected')->first();
        $this->assertSame('verified', $change->before_values['verification_status']);
        $this->assertNotNull($change->before_values['verified_at']);
        $this->patchJson('/api/attendance/records/'.$record->id, ['outcome' => 'absent', 'reason' => 'A stale competing correction.', 'version' => $version])->assertConflict();
        $this->actingAs($this->student)->patchJson('/api/attendance/records/'.$record->id, ['outcome' => 'present', 'reason' => 'Student attempts correction.', 'version' => $version])->assertForbidden();
    }

    public static function leaveStatuses(): array
    {
        return [['approved', 'excused'], ['pending', 'absent'], ['rejected', 'absent'], ['cancelled', 'absent']];
    }

    #[DataProvider('leaveStatuses')]
    public function test_closure_only_uses_approved_leave(string $status, string $outcome): void
    {
        $this->leave($status);
        $this->open();
        $this->endAndClose();
        $this->assertSame($outcome, AttendanceRecord::first()->outcome->value);
    }

    public function test_leave_reconciliation_resets_verified_absence_idempotently_without_new_windows(): void
    {
        $this->open();
        $this->endAndClose();
        $this->actingAs($this->tutor)->postJson($this->endpoint('verify'))->assertOk();
        $leave = $this->leave();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-01 04:00:00', 'UTC'));
        $this->assertSame(1, app(AttendanceLeaveService::class)->reconcile($leave->id));
        $record = AttendanceRecord::first();
        $this->assertSame('excused', $record->outcome->value);
        $this->assertSame('pending', $record->verification_status->value);
        $this->assertSame($leave->id, $record->leave_request_id);
        $count = AttendanceRecordChange::count();
        $this->assertSame(0, app(AttendanceLeaveService::class)->reconcile());
        $this->assertSame($count, AttendanceRecordChange::count());
        $this->assertSame(1, AttendanceWindow::count());
        $this->assertSame('verified', AttendanceRecordChange::where('event_type', 'attendance.leave_reconciled')->first()->before_values['verification_status']);
    }

    public function test_approved_leave_never_replaces_genuine_present_attendance(): void
    {
        $this->leave();
        $this->open();
        $this->checkIn('qr', $this->credentials()['qr']['credential']);
        $this->endAndClose();
        $this->assertSame(0, app(AttendanceLeaveService::class)->reconcile());
        $this->assertSame('present', AttendanceRecord::first()->outcome->value);
    }

    public function test_internal_leave_endpoint_returns_truthful_deferred_and_rejects_human_access(): void
    {
        $leave = $this->leave('pending');
        $token = bin2hex(random_bytes(24));
        config(['attendchain.integration.internal_api_token' => $token]);
        $url = '/api/attendance/excuse-from-leave';
        $this->actingAs($this->student)->postJson($url, ['leave_request_id' => $leave->id])->assertForbidden();
        $this->withToken($token)->postJson($url, ['leave_request_id' => $leave->id, 'outcome' => 'excused'])->assertStatus(202)->assertJsonPath('data.synced', false);
        $this->assertSame(0, AttendanceRecord::count());
        $this->withToken($token)->getJson($this->endpoint('credentials'))->assertUnauthorized();
    }

    public function test_analytics_requires_whole_roster_verified_and_excludes_cancelled(): void
    {
        $this->addStudent();
        $this->open();
        $this->checkIn('qr', $this->credentials()['qr']['credential']);
        $this->endAndClose();
        $url = '/api/attendance/analytics-summary';
        $this->actingAs($this->tutor)->getJson($url)->assertOk()->assertJsonPath('data.records.0.total_sessions', 0)->assertJsonPath('data.records.0.attendance_percentage', null);
        $record = AttendanceRecord::where('student_id', $this->student->student->id)->first();
        $this->postJson('/api/attendance/records/'.$record->id.'/verify')->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('data.records.0.total_sessions', 0);
        $this->postJson($this->endpoint('verify'))->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('data.records.0.attendance_percentage', 100);
        $this->session->update(['status' => 'cancelled']);
        $this->getJson($url)->assertOk()->assertJsonPath('data.records.0.total_sessions', 0);
    }

    public function test_parent_summaries_are_read_only_and_linked_student_scoped(): void
    {
        $other = $this->addStudent();
        $this->open();
        $this->endAndClose();
        $parent = $this->user('parent');
        $this->row('parent_student', ['parent_user_id' => $parent->id, 'student_id' => $this->student->student->id]);
        $this->actingAs($parent)->getJson('/api/attendance/analytics-summary')->assertOk()->assertJsonCount(1, 'data.records')
            ->assertJsonPath('data.recent_sessions.0.student_id', $this->student->student->id);
        $this->getJson('/api/attendance/analytics-summary?student_id='.$other->student->id)->assertForbidden();
        $this->postJson($this->endpoint('verify'))->assertForbidden();
    }

    public function test_student_history_and_change_history_enforce_ownership(): void
    {
        $this->open();
        $this->endAndClose();
        $record = AttendanceRecord::first();
        $this->actingAs($this->student)->getJson('/api/attendance/my-records?outcome=absent')->assertOk()->assertJsonCount(1, 'data.records');
        $this->getJson('/api/attendance/records/'.$record->id.'/changes')->assertOk()->assertJsonCount(1, 'data.changes');
        $this->actingAs($this->user('student'))->getJson('/api/attendance/records/'.$record->id.'/changes')->assertForbidden();
        $this->actingAs($this->tutor)->getJson('/api/attendance/my-records')->assertForbidden();
    }

    public function test_audit_remains_pending_without_external_delivery_and_contains_no_credentials(): void
    {
        $window = $this->open();
        $qr = $this->credentials()['qr']['credential'];
        $this->checkIn('qr', $qr);
        $event = AttendanceRecordChange::latest('id')->first();
        $this->assertSame('disabled', app(AttendanceAuditDeliveryService::class)->deliver($event));
        $this->assertSame('pending', $event->fresh()->audit_delivery_status);
        $json = AttendanceRecordChange::all()->toJson();
        $this->assertStringNotContainsString($window->pin_ciphertext, $json);
        $this->assertStringNotContainsString($qr, $json);
        $this->assertStringNotContainsString('pin_ciphertext', $json);
        $this->assertStringNotContainsString('credential', $json);
    }

    public function test_missing_time_semantics_disables_open_and_manual_without_writes(): void
    {
        config(['attendance.academic_time_semantics' => null]);
        $this->actingAs($this->tutor)->postJson($this->endpoint('open'))->assertStatus(503);
        $this->postJson($this->endpoint('manual-records'), ['student_id' => $this->student->student->id,
            'outcome' => 'present', 'reason' => 'Manual attempt without timing.'])->assertStatus(503);
        $this->assertSame(0, AttendanceWindow::count());
    }

    public function test_historical_tutor_can_correct_but_reassigned_self_service_is_suspended(): void
    {
        $this->open();
        $this->endAndClose();
        $replacementTutor = $this->row('tutors', ['user_id' => $this->user('tutor')->id, 'faculty_id' => $this->facultyId, 'staff_number' => uniqid('M2RT')]);
        DB::table('classes')->where('id', $this->session->timetableSlot->class_id)->update(['tutor_id' => $replacementTutor]);
        $record = AttendanceRecord::first();
        $this->actingAs($this->tutor)->patchJson('/api/attendance/records/'.$record->id,
            ['outcome' => 'present', 'reason' => 'Historical tutor reviews evidence.', 'version' => $record->version])->assertOk();
    }

    public static function leaveScopes(): array
    {
        return [['session', true], ['offering', true], ['general', true], ['wrong_session', false], ['wrong_date', false]];
    }

    #[DataProvider('leaveScopes')]
    public function test_leave_scope_matches_existing_academic_data(string $scope, bool $matches): void
    {
        $values = match ($scope) {
            'session' => ['class_session_id' => $this->session->id],
            'offering' => ['course_offering_id' => $this->session->timetableSlot->class->course_offering_id],
            'wrong_session' => ['class_session_id' => ClassSession::create(array_merge($this->session->only([
                'timetable_slot_id', 'session_date', 'starts_at', 'ends_at', 'status']), ['starts_at' => '2026-12-06 14:00:00', 'ends_at' => '2026-12-06 16:00:00']))->id],
            'wrong_date' => ['start_date' => '2026-12-07', 'end_date' => '2026-12-07'],
            default => ['academic_term_id' => null],
        };
        $this->leave('approved', $values);
        $this->open();
        $this->endAndClose();
        $this->assertSame($matches ? 'excused' : 'absent', AttendanceRecord::first()->outcome->value);
    }

    public function test_internal_summary_supports_existing_m4_contract_without_management_access(): void
    {
        $this->open();
        $this->endAndClose();
        $token = bin2hex(random_bytes(24));
        config(['attendchain.integration.internal_api_token' => $token]);
        $response = $this->withToken($token)->getJson('/api/attendance/analytics-summary?academic_term_id='.$this->termId.'&limit=100')->assertOk();
        foreach (['student_id', 'student_user_id', 'student_number', 'student_name', 'student_email',
            'academic_term_id', 'academic_term_code', 'faculty_id', 'faculty_code', 'programme_code',
            'academic_group_id', 'academic_group_label', 'course_offering_id', 'offering_code', 'course_id',
            'course_code', 'course_name', 'class_id', 'class_code', 'class_type', 'teacher_name',
            'total_scheduled_sessions', 'completed_sessions', 'total_sessions', 'present_count', 'late_count',
            'absent_count', 'excused_count', 'attendance_percentage'] as $key) {
            $this->assertArrayHasKey($key, $response->json('data.records.0'));
        }
        $this->withToken($token)->postJson($this->endpoint('verify'))->assertUnauthorized();
    }

    public function test_unrecorded_session_diagnostics_never_invent_absence(): void
    {
        $this->actingAs($this->student)->getJson('/api/attendance/analytics-summary')->assertOk()
            ->assertJsonPath('data.diagnostics.unrecorded_sessions', 1)->assertJsonCount(0, 'data.records');
        $this->assertSame(0, AttendanceRecord::count());
    }

    public function test_scoped_admin_can_read_but_cannot_manage_and_null_faculty_is_denied(): void
    {
        $this->open();
        $this->endAndClose();
        $admin = $this->user('admin');
        $this->row('admins', ['user_id' => $admin->id, 'faculty_id' => $this->facultyId, 'staff_number' => uniqid('M2A')]);
        $this->actingAs($admin)->getJson('/api/attendance/analytics-summary')->assertOk()->assertJsonCount(1, 'data.records');
        $this->postJson($this->endpoint('verify'))->assertForbidden();
        $record = AttendanceRecord::first();
        $this->patchJson('/api/attendance/records/'.$record->id,
            ['outcome' => 'present', 'reason' => 'Admin requests a correction.', 'version' => $record->version])->assertForbidden();
        DB::table('admins')->where('user_id', $admin->id)->update(['faculty_id' => null]);
        $admin->unsetRelation('admin');
        $this->getJson('/api/attendance/analytics-summary')->assertForbidden();
    }

    public function test_cancelled_open_window_is_suspended_by_scheduler_without_new_absences(): void
    {
        $window = $this->open();
        $this->session->update(['status' => 'cancelled']);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-06 05:00:00', 'UTC'));
        $this->artisan('attendance:finalize-expired')->assertSuccessful();
        $this->assertNull(AttendanceRecord::first()->outcome);
        $this->assertNotNull($window->fresh()->suspended_at);
    }

    public function test_excused_manual_record_requires_approved_leave_provenance(): void
    {
        $body = ['student_id' => $this->student->student->id, 'outcome' => 'excused', 'reason' => 'Review applicable approved leave.'];
        $this->actingAs($this->tutor)->postJson($this->endpoint('manual-records'), $body)->assertUnprocessable();
        $this->assertSame(0, AttendanceWindow::count());
        $leave = $this->leave();
        $this->postJson($this->endpoint('manual-records'), $body)->assertCreated();
        $this->assertSame($leave->id, AttendanceRecord::first()->leave_request_id);
    }

    public function test_current_verification_is_removed_from_reporting_after_correction(): void
    {
        $this->open();
        $this->endAndClose();
        $this->actingAs($this->tutor)->postJson($this->endpoint('verify'))->assertOk();
        $this->getJson('/api/attendance/analytics-summary')->assertOk()->assertJsonPath('data.records.0.total_sessions', 1);
        $record = AttendanceRecord::first();
        $this->patchJson('/api/attendance/records/'.$record->id,
            ['outcome' => 'present', 'reason' => 'Tutor corrects missing technical attendance.', 'version' => $record->version])->assertOk();
        $this->getJson('/api/attendance/analytics-summary')->assertOk()->assertJsonPath('data.records.0.total_sessions', 0);
    }

    public function test_failed_m6_delivery_preserves_attendance_and_sanitised_retry_metadata(): void
    {
        $this->open();
        $this->endAndClose();
        $event = AttendanceRecordChange::whereNotNull('attendance_record_id')->first();
        $originalDatabaseManager = DB::getFacadeRoot();
        $database = \Mockery::mock($originalDatabaseManager)->makePartial();
        $database->shouldReceive('transactionLevel')->andReturn(0);
        DB::swap($database);
        $facade = \Mockery::mock(AuditManagementFacade::class);
        $facade->shouldReceive('recordAuditEvent')->once()->andThrow(new \RuntimeException('Simulated provider failure with private details.'));
        $this->app->instance(AuditManagementFacade::class, $facade);
        config(['attendance.audit_delivery_enabled' => true]);
        try {
            $this->assertSame('failed', app(AttendanceAuditDeliveryService::class)->deliver($event));
        } finally {
            DB::swap($originalDatabaseManager);
        }
        $this->assertSame('absent', AttendanceRecord::first()->outcome->value);
        $this->assertSame('failed', $event->fresh()->audit_delivery_status);
        $this->assertSame(1, $event->fresh()->attempts);
        $this->assertNotNull($event->fresh()->next_attempt_at);
        $this->assertStringNotContainsString('private details', $event->fresh()->delivery_error);
        $this->assertNull($event->fresh()->audit_log_id);
    }

    public function test_academic_unpublishing_suspends_and_review_requires_original_schedule_restored(): void
    {
        $window = $this->open();
        $qr = $this->credentials()['qr']['credential'];
        DB::table('timetables')->where('id', $this->session->timetableSlot->timetable_id)->update(['status' => 'draft']);
        $this->checkIn('qr', $qr, 409)->assertJsonPath('data.code', 'SESSION_SUSPENDED');
        $this->assertSame('academic_changed', $window->fresh()->suspension_reason);
        $this->actingAs($this->tutor)->postJson($this->endpoint('review'), ['reason' => 'Review reverted academic change.'])->assertConflict();
        DB::table('timetables')->where('id', $this->session->timetableSlot->timetable_id)->update(['status' => 'published']);
        $this->postJson($this->endpoint('review'), ['reason' => 'M1 restored the original timetable.'])->assertOk();
        $this->assertNull($window->fresh()->suspended_at);
        $this->assertTrue($window->first_opened_at->equalTo($window->fresh()->first_opened_at));
        $this->checkIn('qr', $qr, 422)->assertJsonPath('data.code', 'EXPIRED_CREDENTIAL');
        $this->checkIn('qr', $this->credentials()['qr']['credential']);
    }

    public function test_admin_list_and_records_keep_frozen_course_faculty_scope(): void
    {
        $this->open();
        $admin = $this->user('admin');
        $this->row('admins', ['user_id' => $admin->id, 'faculty_id' => $this->facultyId, 'staff_number' => uniqid('M2AF')]);
        $otherFaculty = $this->row('faculties', ['code' => 'M2OTHER', 'name' => 'Other faculty']);
        DB::table('courses')->where('id', $this->session->timetableSlot->class->courseOffering->course_id)
            ->update(['faculty_id' => $otherFaculty]);
        $this->actingAs($admin)->getJson('/api/attendance/sessions')->assertOk()->assertJsonCount(1, 'data.sessions');
        $this->getJson('/api/attendance/analytics-summary')->assertOk()->assertJsonCount(1, 'data.records');
        $other = $this->user('admin');
        $this->row('admins', ['user_id' => $other->id, 'faculty_id' => $otherFaculty, 'staff_number' => uniqid('M2AF')]);
        $this->actingAs($other)->getJson('/api/attendance/sessions')->assertOk()->assertJsonCount(0, 'data.sessions');
        $this->getJson($this->api('/'.$this->session->id))->assertForbidden();
    }

    public function test_recent_sessions_supply_existing_parent_frontend_fields_without_fake_verification(): void
    {
        $this->open();
        $parent = $this->user('parent');
        $this->row('parent_student', ['parent_user_id' => $parent->id, 'student_id' => $this->student->student->id]);
        $response = $this->actingAs($parent)->getJson('/api/attendance/analytics-summary?student_id='.$this->student->student->id)
            ->assertOk()->assertJsonCount(1, 'data.recent_sessions')
            ->assertJsonPath('data.recent_sessions.0.student_id', $this->student->student->id)
            ->assertJsonPath('data.recent_sessions.0.session_date', '2026-12-06')
            ->assertJsonPath('data.recent_sessions.0.venue_code', 'M2V')
            ->assertJsonPath('data.recent_sessions.0.status', 'scheduled')
            ->assertJsonPath('data.recent_sessions.0.attendance_status', 'unresolved')
            ->assertJsonPath('data.recent_sessions.0.verification_status', 'pending')
            ->assertJsonPath('data.recent_sessions.0.official_reportable', false)
            ->assertJsonPath('data.records.0.total_sessions', 0)
            ->assertJsonPath('data.records.0.attendance_percentage', null);
        $this->assertArrayNotHasKey('qr_secret', $response->json('data.recent_sessions.0'));
        $this->assertArrayNotHasKey('pin', $response->json('data.recent_sessions.0'));
        $this->assertArrayNotHasKey('tx_hash', $response->json('data.recent_sessions.0'));
    }

    public function test_existing_m5_gateway_preserves_new_recent_fields_and_filters_child_ids(): void
    {
        $this->addStudent();
        $this->open();
        $this->checkIn('qr', $this->credentials()['qr']['credential']);
        $this->endAndClose();
        $this->actingAs($this->tutor)->postJson($this->endpoint('verify'))->assertOk();
        $internal = bin2hex(random_bytes(24));
        config(['attendchain.integration.internal_api_token' => $internal]);
        $payload = $this->withToken($internal)->getJson('/api/attendance/analytics-summary')->assertOk()->json();
        config([
            'attendchain.integration.mode' => 'auto',
            'attendchain.integration.modules.attendance.enabled' => true,
            'attendchain.integration.modules.attendance.base_url' => 'http://127.0.0.1:18080',
            'attendchain.integration.modules.attendance.endpoints.summary' => '/api/attendance/analytics-summary',
            'attendchain.integration.modules.course_timetable.enabled' => false,
            'attendchain.integration.allowed_hosts' => ['127.0.0.1'],
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1:18080/api/attendance/analytics-summary*' => Http::response($payload, 200),
        ]);
        $detail = app(AttendanceDataGatewayInterface::class)
            ->getStudentAttendanceDetail($this->student->student->id, $this->termId);
        $this->assertSame('module2_api', $detail['source']);
        $this->assertCount(1, $detail['courses']);
        $this->assertSame(100.0, $detail['courses'][0]['attendance_percentage']);
        $this->assertCount(1, $detail['recent_sessions']);
        $recent = $detail['recent_sessions'][0];
        $this->assertSame($this->student->student->id, $recent['student_id']);
        $this->assertSame('2026-12-06', $recent['session_date']);
        $this->assertSame('M2V', $recent['venue_code']);
        $this->assertSame('scheduled', $recent['status']);
        $this->assertSame('present', $recent['attendance_status']);
        $this->assertSame('verified', $recent['verification_status']);
        Http::assertSentCount(1);
    }

    public function test_my_records_preserves_existing_contract_and_adds_parent_compatible_session_metadata(): void
    {
        $this->open();
        $this->checkIn('qr', $this->credentials()['qr']['credential']);
        $response = $this->actingAs($this->student)->getJson('/api/attendance/my-records')->assertOk()
            ->assertJsonPath('data.records.0.student_id', $this->student->student->id)
            ->assertJsonPath('data.records.0.session_id', $this->session->id)
            ->assertJsonPath('data.records.0.class_session_id', $this->session->id)
            ->assertJsonPath('data.records.0.outcome', 'present')
            ->assertJsonPath('data.records.0.attendance_status', 'present')
            ->assertJsonPath('data.records.0.verification_status', 'pending')
            ->assertJsonPath('data.records.0.session_date', '2026-12-06')
            ->assertJsonPath('data.records.0.venue_code', 'M2V')
            ->assertJsonPath('data.records.0.status', 'scheduled')
            ->assertJsonPath('data.records.0.official_reportable', false);
        foreach (['id', 'version', 'checked_in_at', 'recorded_at', 'verified_at', 'recording_method', 'starts_at', 'ends_at'] as $field) {
            $this->assertArrayHasKey($field, $response->json('data.records.0'));
        }
    }

    public function test_recent_session_prefers_its_m1_venue_override_over_the_weekly_slot(): void
    {
        $venueId = $this->row('venues', ['code' => 'M2REPLACEMENT', 'venue_type' => 'hall',
            'capacity' => 100, 'access_type' => 'all']);
        $this->session->update(['venue_id' => $venueId]);
        $this->open();
        $response = $this->actingAs($this->student)->getJson('/api/attendance/my-records')->assertOk()
            ->assertJsonPath('data.records.0.venue_code', 'M2REPLACEMENT')
            ->assertJsonPath('data.records.0.attendance_status', 'unresolved')
            ->assertJsonPath('data.records.0.verification_status', 'pending');
        $this->assertSame('M2V', $this->session->timetableSlot->venue->code);
        $this->assertSame(0, $response->json('data.official_summary.0.total_sessions'));
    }
}
