<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace Tests\Feature\Attendance;

use App\Models\AttendanceWindow;
use App\Models\ClassSession;
use App\Models\User;
use App\Services\Attendance\AttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

abstract class AttendanceTestCase extends TestCase
{
    public const MOBILE_PHONE_UA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';

    protected bool $fixtureDatabaseReady = false;

    protected User $tutor;

    protected User $student;

    protected ClassSession $session;

    protected int $groupId;

    protected int $termId;

    protected int $facultyId;

    protected function setUp(): void
    {
        parent::setUp();
        // Explicit isolated connection: never migrate the developer's configured database.
        $this->configureDatabase();
        config(['cache.default' => 'array', 'logging.default' => 'stderr',
            'app.key' => 'base64:'.base64_encode(random_bytes(32)), 'services.api_jwt_secret' => bin2hex(random_bytes(32)),
            'attendance.qr_jwt_secret' => bin2hex(random_bytes(32)),
            'attendchain.integration.mode' => 'stub', 'attendance.academic_time_semantics' => 'malaysia_wall_clock',
            'attendance.policy_http_enabled' => false, 'attendance.leave_http_enabled' => false,
            // Real delivery is exercised only by the explicit mocked outbox tests.
            'attendance.audit_delivery_enabled' => false, 'audit_user.auto_audit.enabled' => false,
            'attendance.opening_enabled' => true]);
        Artisan::call('migrate', ['--database' => 'm2_test', '--force' => true]);
        // All fixture rows are rolled back. This also permits repeatable MySQL verification.
        DB::beginTransaction();
        $this->fixtureDatabaseReady = true;
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-06 02:00:00', 'UTC'));
        $this->facultyId = $this->row('faculties', ['code' => 'M2', 'name' => 'Computing']);
        $programme = $this->row('programmes', ['faculty_id' => $this->facultyId, 'code' => 'M2P', 'name' => 'Programme']);
        $cohort = $this->row('cohorts', ['programme_id' => $programme, 'intake_code' => '2026']);
        $level = $this->row('academic_levels', ['programme_id' => $programme, 'year_number' => 1, 'semester_number' => 1]);
        $this->termId = $this->row('academic_terms', ['code' => 'M2TERM', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31']);
        $this->groupId = $this->row('academic_groups', ['cohort_id' => $cohort, 'academic_level_id' => $level,
            'academic_term_id' => $this->termId, 'group_number' => 1]);
        $this->tutor = $this->user('tutor');
        $tutorId = $this->row('tutors', ['user_id' => $this->tutor->id, 'faculty_id' => $this->facultyId, 'staff_number' => 'M2T']);
        $this->student = $this->user('student');
        $studentId = $this->row('students', ['user_id' => $this->student->id, 'cohort_id' => $cohort, 'student_number' => 'M2S']);
        $this->row('student_group', ['student_id' => $studentId, 'academic_group_id' => $this->groupId, 'academic_term_id' => $this->termId]);
        $course = $this->row('courses', ['faculty_id' => $this->facultyId, 'code' => 'M2COURSE', 'name' => 'Course']);
        $offering = $this->row('course_offerings', ['course_id' => $course, 'academic_term_id' => $this->termId, 'offering_code' => 'M2OFF']);
        $class = $this->row('classes', ['course_offering_id' => $offering, 'tutor_id' => $tutorId, 'class_code' => 'M2C',
            'class_type' => 'lecture', 'duration_minutes' => 120, 'required_venue_type' => 'hall']);
        $this->row('class_groups', ['class_id' => $class, 'academic_group_id' => $this->groupId]);
        $venue = $this->row('venues', ['code' => 'M2V', 'venue_type' => 'hall', 'capacity' => 100, 'access_type' => 'all']);
        $timetable = $this->row('timetables', ['academic_term_id' => $this->termId, 'version' => 1, 'status' => 'published']);
        $slot = $this->row('timetable_slots', ['timetable_id' => $timetable, 'class_id' => $class,
            'venue_id' => $venue, 'day_of_week' => 7, 'start_time' => '10:00', 'end_time' => '12:00']);
        $this->session = ClassSession::create(['timetable_slot_id' => $slot, 'session_date' => '2026-12-06',
            'starts_at' => '2026-12-06 10:00:00', 'ends_at' => '2026-12-06 12:00:00', 'status' => 'scheduled']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        if ($this->fixtureDatabaseReady && DB::connection('m2_test')->transactionLevel() > 0) {
            DB::connection('m2_test')->rollBack();
        }
        if ($this->fixtureDatabaseReady) {
            DB::purge('m2_test');
        }
        parent::tearDown();
    }

    protected function configureDatabase(): void
    {
        config(['database.default' => 'm2_test', 'database.connections.m2_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true,
        ]]);
    }

    protected function row(string $table, array $values): int
    {
        return DB::table($table)->insertGetId($values);
    }

    protected function user(string $role): User
    {
        $user = new User;
        $user->forceFill(['name' => 'M2 '.$role, 'email' => uniqid('m2', true).'@example.test', 'role' => $role, 'status' => 'active'])->save();

        return $user;
    }

    protected function open(): AttendanceWindow
    {
        return app(AttendanceService::class)->open($this->tutor, $this->session);
    }

    protected function api(string $path = ''): string
    {
        return '/api/attendance/sessions'.$path;
    }

    protected function mobileHeaders(array $extra = []): array
    {
        return array_merge([
            'User-Agent' => self::MOBILE_PHONE_UA,
            'Sec-CH-UA-Mobile' => '?1',
            'Sec-CH-UA-Platform' => '"iOS"',
        ], $extra);
    }
}
