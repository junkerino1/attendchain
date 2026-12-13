<?php

namespace Tests\Feature;

use App\Models\NotificationRecord;
use App\Models\LeaveRequest;
use App\Services\Attendance\AttendanceLifecycleService;
use App\Services\Attendance\AttendanceSampleDataService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Feature\Attendance\AttendanceTestCase;

class Module45VerifiedAttendanceTest extends AttendanceTestCase
{
    public function test_parent_sees_an_excused_only_subject_and_record_without_a_rate_or_penalty(): void
    {
        $this->parentAttendanceFixtures(['2026-12-06' => 'excused']);
        $parent = $this->user('parent');
        $this->row('parent_student', ['parent_user_id' => $parent->id, 'student_id' => $this->student->student->id]);
        $this->actingAs($parent)->getJson('/api/parent/students/'.$this->student->student->id.'/overview')->assertOk()
            ->assertJsonPath('data.data.course_attendance.0.excused_count', 1)
            ->assertJsonPath('data.data.course_attendance.0.total_sessions', 0)
            ->assertJsonPath('data.data.course_attendance.0.attendance_percentage', null)
            ->assertJsonPath('data.data.recent_sessions.0.attendance_status', 'excused')
            ->assertJsonPath('data.data.overall_attendance_percentage', null)
            ->assertJsonPath('data.data.is_below_threshold', null);
    }

    public function test_parent_excused_count_is_visible_and_does_not_change_the_attendance_rate(): void
    {
        $this->parentAttendanceFixtures(['2026-12-06' => 'present', '2026-12-07' => 'absent', '2026-12-08' => 'excused']);
        $parent = $this->user('parent');
        $this->row('parent_student', ['parent_user_id' => $parent->id, 'student_id' => $this->student->student->id]);
        $this->actingAs($parent)->getJson('/api/parent/students/'.$this->student->student->id.'/overview')->assertOk()
            ->assertJsonPath('data.data.course_attendance.0.present_count', 1)
            ->assertJsonPath('data.data.course_attendance.0.absent_count', 1)
            ->assertJsonPath('data.data.course_attendance.0.excused_count', 1)
            ->assertJsonPath('data.data.course_attendance.0.total_sessions', 2)
            ->assertJsonPath('data.data.overall_attendance_percentage', 50)
            ->assertJsonPath('data.data.recent_sessions.0.attendance_status', 'excused');
    }

    private function parentAttendanceFixtures(array $outcomes): void
    {
        config(['attendchain.integration.mode' => 'auto', 'attendchain.integration.demo_fixtures' => false,
            'attendchain.integration.modules.attendance.enabled' => false]);
        Mail::fake();
        $life = app(AttendanceLifecycleService::class);
        foreach ($outcomes as $date => $outcome) {
            $session = $date === '2026-12-06' ? $this->session : $this->session->replicate();
            $session->forceFill(['session_date' => $date, 'starts_at' => "$date 10:00:00", 'ends_at' => "$date 12:00:00"])->save();
            CarbonImmutable::setTestNow("$date 02:00:00 UTC");
            if ($outcome === 'excused') {
                LeaveRequest::create(['reference_code' => uniqid('PARENT-E'), 'student_id' => $this->student->student->id,
                    'academic_term_id' => $this->termId, 'leave_type' => 'medical', 'start_date' => $date, 'end_date' => $date,
                    'total_days' => 1, 'reason' => 'Approved leave for parent attendance fixture.', 'status' => 'approved']);
            }
            app(\App\Services\Attendance\AttendanceService::class)->open($this->tutor, $session);
            if ($outcome === 'present') {
                $life->manual($this->tutor, $session, $this->student->student->id, 'present', 'Tutor confirmed the student attended.');
            }
            CarbonImmutable::setTestNow("$date 04:05:00 UTC");
            $life->close($this->tutor, $session, 'Finalise parent attendance fixture.');
            if ($outcome !== 'excused') $life->verify($this->tutor, $session);
        }
    }

    public function test_verified_roster_drives_reports_parent_history_and_alerts_in_the_shared_backend(): void
    {
        config(['attendchain.integration.mode' => 'auto', 'attendchain.integration.demo_fixtures' => false,
            'attendchain.integration.modules.attendance.enabled' => false, 'attendchain.mail.mailer' => 'array']);
        Mail::fake();
        $admin = $this->user('admin');
        $this->row('admins', ['user_id' => $admin->id, 'faculty_id' => $this->facultyId, 'staff_number' => 'M45']);
        $parent = $this->user('parent');
        $studentId = $this->student->student->id;
        $this->row('parent_student', ['parent_user_id' => $parent->id, 'student_id' => $studentId]);
        $overview = '/api/parent/students/'.$studentId.'/overview';
        $this->open();
        CarbonImmutable::setTestNow('2026-12-06 04:05:00 UTC');
        $attendance = app(AttendanceLifecycleService::class);
        $attendance->close($this->tutor, $this->session, 'Class ended.');
        $this->actingAs($admin)->getJson('/api/analytics/turn-up-rates')->assertOk()->assertJsonPath('data.data.data_status', 'empty');
        $this->actingAs($parent)->getJson($overview)->assertOk()->assertJsonCount(0, 'data.data.recent_sessions');
        $attendance->verify($this->tutor, $this->session);
        $this->actingAs($admin)->getJson('/api/analytics/turn-up-rates')->assertOk()->assertJsonPath('data.data.summary.total_absent', 1);
        $this->actingAs($parent)->getJson($overview)->assertOk()->assertJsonPath('data.data.recent_sessions.0.attendance_status', 'absent')
            ->assertJsonPath('data.data.is_below_threshold', true);
        $this->actingAs($admin)->postJson('/api/analytics/low-attendance/notify')->assertSuccessful();
        $this->assertTrue(NotificationRecord::where('student_id', $studentId)->where('recipient_user_id', $parent->id)->exists());

    }

    public function test_generated_module2_demonstration_is_excluded_even_after_verification(): void
    {
        config(['attendchain.integration.mode' => 'auto', 'attendchain.integration.demo_fixtures' => false,
            'attendchain.integration.modules.attendance.enabled' => false]);
        Mail::fake();
        foreach (['classes', 'student_group', 'class_groups'] as $table) {
            DB::table($table)->update(['created_at' => '2026-01-01', 'updated_at' => '2026-01-01']);
        }
        CarbonImmutable::setTestNow('2026-12-06 12:00:00 UTC');
        $samples = app(AttendanceSampleDataService::class);
        $plan = $samples->plan($this->termId)['summary'];
        $samples->generate($this->termId, 1, null, null, (string) Str::uuid(), $plan['target'], $plan['plan_hash'], true);
        $this->assertDatabaseCount('attendance_records', 1);
        $admin = $this->user('admin');
        $this->row('admins', ['user_id' => $admin->id, 'faculty_id' => $this->facultyId, 'staff_number' => 'M45']);
        $this->actingAs($admin)->getJson('/api/analytics/turn-up-rates')->assertOk()->assertJsonPath('data.data.data_status', 'empty');
        $this->postJson('/api/analytics/low-attendance/notify', ['force' => true])->assertSuccessful();
        $this->assertDatabaseCount('notifications', 0);
    }
}
