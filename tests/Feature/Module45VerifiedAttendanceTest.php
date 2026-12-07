<?php

namespace Tests\Feature;

use App\Models\NotificationRecord;
use App\Services\Attendance\AttendanceLifecycleService;
use App\Services\Attendance\AttendanceSampleDataService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Feature\Attendance\AttendanceTestCase;

class Module45VerifiedAttendanceTest extends AttendanceTestCase
{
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
