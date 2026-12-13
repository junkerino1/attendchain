<?php

namespace Tests\Feature\Attendance;

use App\Models\AttendanceRecord;
use App\Models\AttendanceRecordChange;
use App\Models\LeaveRequest;
use App\Services\Attendance\AttendanceLeaveService;
use App\Services\Attendance\AttendanceLifecycleService;
use Carbon\CarbonImmutable;

class AttendanceExcusedVerificationTest extends AttendanceTestCase
{
    private function leave(string $status = 'approved'): LeaveRequest
    {
        return LeaveRequest::create(['reference_code' => uniqid('EXCUSED'), 'student_id' => $this->student->student->id,
            'academic_term_id' => $this->termId, 'leave_type' => 'medical', 'start_date' => '2026-12-06',
            'end_date' => '2026-12-06', 'total_days' => 1, 'reason' => 'Approved leave fixture.', 'status' => $status]);
    }

    public function test_approved_leave_is_confirmed_automatically_without_a_tutor_verifier(): void
    {
        $this->leave();
        $window = $this->open();
        CarbonImmutable::setTestNow('2026-12-06 04:00:00 UTC');
        app(AttendanceLifecycleService::class)->close($this->tutor, $this->session, 'Close attendance fixture.');
        $record = $window->records()->sole();
        $this->assertSame('excused', $record->outcome->value);
        $this->assertSame('verified', $record->verification_status->value);
        $this->assertNull($record->verified_by_user_id);
        $this->assertNotNull($record->verified_at);
        $this->actingAs($this->tutor)->getJson($this->api('/'.$this->session->id))->assertOk()
            ->assertJsonPath('data.attendance_counts.pending', 0)->assertJsonPath('data.verification_status', 'verified');
        $this->actingAs($this->student)->getJson('/api/attendance/my-overview')->assertOk()
            ->assertJsonPath('data.overall.excused', 1)->assertJsonPath('data.overall.total_sessions', 0)
            ->assertJsonPath('data.overall.attendance_percentage', null);
    }

    public function test_tutor_manual_excuse_and_corrections_are_automatically_verified(): void
    {
        $this->leave();
        $this->open();
        $life = app(AttendanceLifecycleService::class);
        $record = $life->manual($this->tutor, $this->session, $this->student->student->id, 'excused', 'Applicable approved leave.');
        $this->assertSame('verified', $record->verification_status->value);
        $this->assertSame($this->tutor->id, $record->verified_by_user_id);
        $record = $life->correct($this->tutor, $record, 'present', 'Student attended after all.', $record->version);
        $this->assertSame('verified', $record->verification_status->value);
        $this->assertNotNull($record->verified_at);
        $this->assertNull($record->leave_request_id);
        $record = $life->correct($this->tutor, $record, 'excused', 'Restore applicable approved leave.', $record->version);
        $this->assertSame('verified', $record->verification_status->value);
        $this->assertSame($this->tutor->id, $record->verified_by_user_id);
    }

    public function test_legacy_pending_excused_records_are_confirmed_idempotently_after_validating_leave(): void
    {
        $leave = $this->leave();
        $window = $this->open();
        CarbonImmutable::setTestNow('2026-12-06 04:00:00 UTC');
        app(AttendanceLifecycleService::class)->close($this->tutor, $this->session, 'Close attendance fixture.');
        $record = $window->records()->sole();
        $record->forceFill(['verification_status' => 'pending', 'verified_at' => null])->save();
        $this->assertSame(1, app(AttendanceLeaveService::class)->reconcile($leave->id));
        $this->assertSame('verified', $record->fresh()->verification_status->value);
        $this->assertNull($record->fresh()->verified_by_user_id);
        $events = AttendanceRecordChange::count();
        $this->assertSame(0, app(AttendanceLeaveService::class)->reconcile($leave->id));
        $this->assertSame($events, AttendanceRecordChange::count());
    }

    public function test_pending_leave_cannot_be_used_to_bypass_verification(): void
    {
        $this->leave('pending');
        $this->open();
        $this->actingAs($this->tutor)->postJson($this->api('/'.$this->session->id.'/manual-records'), [
            'student_id' => $this->student->student->id, 'outcome' => 'excused', 'reason' => 'Cannot excuse unapproved leave.',
        ])->assertUnprocessable();
        $record = AttendanceRecord::sole();
        $this->assertNull($record->outcome);
        $this->assertSame('pending', $record->verification_status->value);
    }

    public function test_bulk_verification_skips_excused_and_only_verifies_other_students(): void
    {
        $this->leave();
        $other = $this->user('student');
        $student = $this->row('students', ['user_id' => $other->id, 'cohort_id' => $this->student->student->cohort_id, 'student_number' => 'OTHER-EXCUSED']);
        $this->row('student_group', ['student_id' => $student, 'academic_group_id' => $this->groupId, 'academic_term_id' => $this->termId]);
        $window = $this->open();
        CarbonImmutable::setTestNow('2026-12-06 04:00:00 UTC');
        $life = app(AttendanceLifecycleService::class);
        $life->close($this->tutor, $this->session, 'Close mixed roster fixture.');
        $excused = $window->records()->where('student_id', $this->student->student->id)->sole();
        $version = $excused->version;
        $this->actingAs($this->tutor)->getJson($this->api('/'.$this->session->id))->assertOk()->assertJsonPath('data.attendance_counts.pending', 1);
        $life->verify($this->tutor, $this->session);
        $this->assertSame($version, $excused->fresh()->version);
        $this->assertNull($excused->fresh()->verified_by_user_id);
        $this->assertSame($this->tutor->id, $window->records()->where('student_id', $student)->sole()->verified_by_user_id);
        $this->assertSame(0, AttendanceRecordChange::where('attendance_record_id', $excused->id)->whereIn('event_type', ['attendance.verified', 'attendance.bulk_verified'])->count());
    }
}
