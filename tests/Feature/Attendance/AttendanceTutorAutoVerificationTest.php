<?php

namespace Tests\Feature\Attendance;

use App\Models\AttendanceRecord;
use App\Models\AttendanceRecordChange;
use App\Services\Attendance\AttendanceLifecycleService;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

class AttendanceTutorAutoVerificationTest extends AttendanceTestCase
{
    public static function outcomes(): array
    {
        return [['present'], ['late'], ['absent']];
    }

    #[DataProvider('outcomes')]
    public function test_manual_and_corrected_outcomes_are_verified_and_audited_in_the_same_action(string $outcome): void
    {
        $this->actingAs($this->tutor)->postJson($this->api('/'.$this->session->id.'/manual-records'), [
            'student_id' => $this->student->student->id, 'outcome' => $outcome, 'reason' => 'Tutor confirmed attendance in class.',
        ])->assertCreated()->assertJsonPath('data.verification_status', 'verified');
        $record = AttendanceRecord::sole();
        $this->assertSame($this->tutor->id, $record->verified_by_user_id);
        $this->assertNotNull($record->verified_at);
        $version = $record->version;
        CarbonImmutable::setTestNow('2026-12-06 02:05:00 UTC');
        $this->patchJson('/api/attendance/records/'.$record->id, ['outcome' => $outcome === 'absent' ? 'present' : 'absent',
            'version' => $version, 'reason' => 'Tutor reviewed and corrected the attendance.',
        ])->assertOk()->assertJsonPath('data.verification_status', 'verified');
        $record->refresh();
        $this->assertSame($version + 1, $record->version);
        $this->assertSame($this->tutor->id, $record->verified_by_user_id);
        $this->assertSame('02:05:00', $record->verified_at->format('H:i:s'));
        $event = AttendanceRecordChange::where('event_type', 'attendance.corrected')->sole();
        $this->assertSame('verified', $event->after_values['verification_status']);
        $this->assertSame($this->tutor->id, $event->after_values['verified_by_user_id']);
        $this->assertNotNull($event->after_values['verified_at']);
        $this->assertSame('pending', $event->audit_delivery_status);
        $this->patchJson('/api/attendance/records/'.$record->id, ['outcome' => 'late', 'version' => $version,
            'reason' => 'Stale tutor change must be rejected.',
        ])->assertConflict();
        $this->assertSame($record->version, $record->fresh()->version);
    }

    public function test_cancel_to_absent_is_immediately_verified_and_reportable_after_finalisation(): void
    {
        $window = $this->open();
        $life = app(AttendanceLifecycleService::class);
        $record = $life->manual($this->tutor, $this->session, $this->student->student->id, 'present', 'Tutor confirmed the student.');
        CarbonImmutable::setTestNow('2026-12-06 04:00:00 UTC');
        $life->close($this->tutor, $this->session, 'Finalise the completed class.');
        $this->actingAs($this->tutor)->postJson('/api/attendance/records/'.$record->id.'/cancel', [
            'version' => $record->version, 'reason' => 'Tutor invalidated this attendance.',
        ])->assertOk()->assertJsonPath('data.outcome', 'absent')->assertJsonPath('data.verification_status', 'verified');
        $this->assertSame($this->tutor->id, $record->fresh()->verified_by_user_id);
        $this->actingAs($this->student)->getJson('/api/attendance/my-overview')->assertOk()
            ->assertJsonPath('data.overall.total_sessions', 1)->assertJsonPath('data.overall.attendance_percentage', 0);
    }

    public function test_open_window_cancellation_is_verified_but_a_new_student_scan_requires_verification(): void
    {
        $this->open();
        $life = app(AttendanceLifecycleService::class);
        $credential = $life->credentials($this->tutor, $this->session)['qr']['credential'];
        $record = $life->checkIn($this->student, $this->session, 'qr', $credential);
        $this->actingAs($this->tutor)->postJson('/api/attendance/records/'.$record->id.'/cancel', [
            'version' => $record->version, 'reason' => 'Clear incorrect scan for student to retry.',
        ])->assertOk()->assertJsonPath('data.outcome', null)->assertJsonPath('data.verification_status', 'verified');
        $this->assertSame($this->tutor->id, $record->fresh()->verified_by_user_id);
        $record = $life->checkIn($this->student, $this->session, 'qr', $credential);
        $this->assertSame('pending', $record->verification_status->value);
        $this->assertNull($record->verified_at);
        $this->assertNull($record->verified_by_user_id);
    }

    public function test_open_window_cancel_with_mark_absent_is_verified(): void
    {
        $this->open();
        $life = app(AttendanceLifecycleService::class);
        $record = $life->manual($this->tutor, $this->session, $this->student->student->id, 'present', 'Tutor confirmed the student.');
        $record = $life->cancel($this->tutor, $record, 'Tutor confirmed student left class.', $record->version, true);
        $this->assertSame('absent', $record->outcome->value);
        $this->assertSame('verified', $record->verification_status->value);
        $this->assertSame($this->tutor->id, $record->verified_by_user_id);
        $this->assertNotNull($record->verified_at);
    }
}
