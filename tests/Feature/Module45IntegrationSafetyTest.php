<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 & Module 5 - Integration Safety Feature Tests
 * Description: Verifies unavailable/empty/demo/live attendance distinction, tutor class-level
 *              scoping, accurate late-arrival vs low-attendance alert copy, mail failure
 *              recovery, and cooldown logging safety boundaries.
 */

namespace Tests\Feature;

use App\Models\CourseOffering;
use App\Models\LowAttendanceAlertLog;
use App\Models\NotificationRecord;
use App\Models\Student;
use App\Models\TeachingClass;
use App\Models\Tutor;
use App\Models\User;
use App\Services\Notifications\NotificationDispatchService;
use Database\Seeders\AttendChainModule4And5Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class Module45IntegrationSafetyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.api_jwt_secret' => str_repeat('b', 64), 'attendchain.integration.mode' => 'auto', 'attendchain.integration.modules.attendance.enabled' => false, 'attendchain.integration.modules.leave.enabled' => false, 'attendchain.integration.modules.course_timetable.enabled' => false, 'attendchain.integration.demo_fixtures' => false, 'attendchain.mail.mailer' => 'array']);
        $this->seed(AttendChainModule4And5Seeder::class);
    }

    public function test_unavailable_empty_and_demo_attendance_are_distinguished_and_demo_alerts_are_blocked(): void
    {
        $admin = User::where('email', 'admin@tarc.edu.my')->firstOrFail();
        $this->actingAs($admin)->getJson('/api/analytics/turn-up-rates')->assertOk()->assertJsonPath('data.data.data_status', 'empty');
        config(['attendchain.integration.mode' => 'stub']);
        $this->actingAs($admin)->getJson('/api/analytics/turn-up-rates')->assertOk()->assertJsonPath('data.data.data_status', 'unavailable');
        $this->actingAs($admin)->postJson('/api/analytics/low-attendance/notify')->assertStatus(409);
        config(['attendchain.integration.demo_fixtures' => true]);
        $this->actingAs($admin)->getJson('/api/analytics/turn-up-rates')->assertOk()->assertJsonPath('data.data.data_status', 'demo');
        $this->actingAs($admin)->postJson('/api/analytics/low-attendance/notify')->assertStatus(409);
        $this->actingAs($admin)->postJson('/api/notifications/dispatch', [
            'recipient_user_id' => $admin->id, 'event_type' => 'low_attendance',
            'subject' => 'Warning', 'message' => 'Attendance warning',
        ])->assertStatus(409);
        config(['attendchain.integration.mode' => 'auto', 'attendchain.integration.modules.attendance.enabled' => true]);
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response(['records' => []])]);
        $this->actingAs($admin)->getJson('/api/analytics/turn-up-rates')->assertOk()->assertJsonPath('data.data.data_status', 'empty');
    }

    public function test_tutor_only_sees_assigned_classes_and_empty_scoped_leave_report(): void
    {
        config(['attendchain.integration.demo_fixtures' => true]);
        $class = TeachingClass::firstOrFail();
        $other = Tutor::create(['faculty_id' => $class->tutor->faculty_id, 'staff_number' => 'TEST-OTHER']);
        $class->update(['tutor_id' => $other->id]);
        $tutor = User::where('email', 'tutor.ong@tarc.edu.my')->firstOrFail();
        $response = $this->actingAs($tutor)->getJson('/api/analytics/turn-up-rates')->assertOk();
        $this->assertNotContains($class->id, array_column($response->json('data.data.rows'), 'class_id'));
        $this->actingAs($tutor)->getJson('/api/analytics/leave-replacement-trends')->assertOk()->assertJsonPath('data.data.data_status', 'empty');
    }

    public function test_late_only_and_low_attendance_messages_are_accurate_and_cooldown_is_enforced(): void
    {
        Mail::fake();
        $student = Student::where('student_number', '25WMR09801')->firstOrFail();
        $offering = CourseOffering::whereHas('course', fn ($q) => $q->where('code', 'BMIT3173'))->firstOrFail();
        $service = app(NotificationDispatchService::class);
        $first = $service->dispatchLowAttendanceAlert($student, $offering, 90, 4, 1);
        $this->assertStringContainsString('Late Arrival Warning', $first['dispatched'][0]->subject);
        $this->assertStringContainsString('meets the', $first['dispatched'][0]->message);
        $this->assertStringNotContainsString('is below', $first['dispatched'][0]->message);
        $this->assertTrue($service->dispatchLowAttendanceAlert($student, $offering, 70, 0, 3)['skipped_cooldown']);
        $forced = $service->dispatchLowAttendanceAlert($student, $offering, 70, 0, 3, true);
        $this->assertStringContainsString('Low Attendance Warning', $forced['dispatched'][0]->subject);
        $this->assertStringContainsString('is below', $forced['dispatched'][0]->message);
        $this->assertGreaterThan(0, LowAttendanceAlertLog::count());
    }

    public function test_mail_failure_is_recorded_and_retry_succeeds(): void
    {
        $parent = User::where('email', 'parent.lim@tarc.edu.my')->firstOrFail();
        $originalMailer = Mail::getFacadeRoot();
        Mail::shouldReceive('mailer')->once()->andThrow(new \RuntimeException('Transport failed'));
        $service = app(NotificationDispatchService::class);
        $failed = $service->dispatchToUser($parent, NotificationRecord::EVENT_LEAVE_DECISION, 'Leave update', 'Approved');
        $this->assertSame(NotificationRecord::STATUS_FAILED, $failed->status);
        $this->assertStringContainsString('Transport failed', $failed->error_message);
        Mail::swap($originalMailer);
        Mail::fake();
        $retried = $service->retryNotification($failed);
        $this->assertSame(NotificationRecord::STATUS_SENT, $retried->status);
        $this->assertNull($retried->error_message);
    }

    public function test_failed_parent_only_delivery_does_not_start_cooldown(): void
    {
        $student = Student::where('student_number', '25WMR09801')->firstOrFail();
        $student->update(['user_id' => null]);
        $offering = CourseOffering::whereHas('course', fn ($q) => $q->where('code', 'BMIT3173'))->firstOrFail();
        Mail::shouldReceive('mailer')->andThrow(new \RuntimeException('Transport failed'));
        $result = app(NotificationDispatchService::class)->dispatchLowAttendanceAlert($student, $offering, 70, 0, 3);
        $this->assertNotEmpty($result['dispatched']);
        $this->assertSame(NotificationRecord::STATUS_FAILED, $result['dispatched'][0]->status);
        $this->assertSame(0, LowAttendanceAlertLog::count());
    }
}
