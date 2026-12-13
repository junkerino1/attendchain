<?php

namespace Tests\Feature\Attendance;

use App\Models\AttendanceRecord;
use App\Models\AttendanceRecordChange;
use App\Models\ClassSession;
use App\Models\User;
use App\Services\Attendance\AttendanceLifecycleService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

class AttendanceSelectedVerificationTest extends \Illuminate\Foundation\Testing\TestCase
{
    public function createApplication()
    {
        $app = require __DIR__.'/../../../bootstrap/app.php';
        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        return $app;
    }

    private User $tutor;
    private User $student;
    private ClassSession $session;
    private int $termId;
    private int $groupId;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'm2_selection_test', 'database.connections.m2_selection_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true],
            'cache.default' => 'array', 'attendance.academic_time_semantics' => 'malaysia_wall_clock',
            'attendance.opening_enabled' => true, 'attendance.leave_http_enabled' => false,
            'attendance.policy_http_enabled' => false,
            'attendance.audit_delivery_enabled' => false, 'audit_user.auto_audit.enabled' => false,
            'attendance.qr_jwt_secret' => bin2hex(random_bytes(32)), 'attendchain.integration.mode' => 'stub',
            'app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        Artisan::call('migrate', ['--database' => 'm2_selection_test', '--force' => true]);
        DB::beginTransaction();
        CarbonImmutable::setTestNow('2026-12-06 02:00:00 UTC');
        $faculty = $this->row('faculties', ['code' => 'SEL', 'name' => 'Selection test faculty']);
        $programme = $this->row('programmes', ['faculty_id' => $faculty, 'code' => 'SELP', 'name' => 'Programme']);
        $cohort = $this->row('cohorts', ['programme_id' => $programme, 'intake_code' => '2026']);
        $level = $this->row('academic_levels', ['programme_id' => $programme, 'year_number' => 1, 'semester_number' => 1]);
        $this->termId = $this->row('academic_terms', ['code' => 'SELTERM', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31']);
        $this->groupId = $this->row('academic_groups', ['cohort_id' => $cohort, 'academic_level_id' => $level, 'academic_term_id' => $this->termId, 'group_number' => 1]);
        $this->tutor = $this->user('tutor');
        $tutor = $this->row('tutors', ['user_id' => $this->tutor->id, 'faculty_id' => $faculty, 'staff_number' => 'SELT']);
        $this->student = $this->user('student');
        $student = $this->row('students', ['user_id' => $this->student->id, 'cohort_id' => $cohort, 'student_number' => 'SELS']);
        $this->row('student_group', ['student_id' => $student, 'academic_group_id' => $this->groupId, 'academic_term_id' => $this->termId]);
        $course = $this->row('courses', ['faculty_id' => $faculty, 'code' => 'SELCOURSE', 'name' => 'Course']);
        $offering = $this->row('course_offerings', ['course_id' => $course, 'academic_term_id' => $this->termId, 'offering_code' => 'SELOFF']);
        $class = $this->row('classes', ['course_offering_id' => $offering, 'tutor_id' => $tutor, 'class_code' => 'SELC', 'class_type' => 'lecture', 'duration_minutes' => 120, 'required_venue_type' => 'hall']);
        $this->row('class_groups', ['class_id' => $class, 'academic_group_id' => $this->groupId]);
        $venue = $this->row('venues', ['code' => 'SELV', 'venue_type' => 'hall', 'capacity' => 100, 'access_type' => 'all']);
        $timetable = $this->row('timetables', ['academic_term_id' => $this->termId, 'version' => 1, 'status' => 'published']);
        $slot = $this->row('timetable_slots', ['timetable_id' => $timetable, 'class_id' => $class, 'venue_id' => $venue, 'day_of_week' => 7, 'start_time' => '10:00', 'end_time' => '12:00']);
        $this->session = ClassSession::create(['timetable_slot_id' => $slot, 'session_date' => '2026-12-06', 'starts_at' => '2026-12-06 10:00:00', 'ends_at' => '2026-12-06 12:00:00', 'status' => 'scheduled']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        if (DB::connection('m2_selection_test')->transactionLevel() > 0) DB::connection('m2_selection_test')->rollBack();
        DB::purge('m2_selection_test');
        parent::tearDown();
    }

    private function row(string $table, array $values): int { return DB::table($table)->insertGetId($values); }
    private function user(string $role): User
    {
        $user = new User;
        $user->forceFill(['name' => 'Selection '.$role, 'email' => uniqid('selection').'@example.test', 'role' => $role, 'status' => 'active'])->save();
        return $user;
    }
    private function open(): \App\Models\AttendanceWindow { return app(\App\Services\Attendance\AttendanceService::class)->open($this->tutor, $this->session); }
    private function api(string $path): string { return '/api/attendance/sessions'.$path; }
    private function pendingRoster(): array
    {
        foreach ([2, 3] as $number) {
            $user = $this->user('student');
            $student = $this->row('students', ['user_id' => $user->id, 'cohort_id' => $this->student->student->cohort_id, 'student_number' => 'SELECT'.$number]);
            $this->row('student_group', ['student_id' => $student, 'academic_group_id' => $this->groupId, 'academic_term_id' => $this->termId]);
        }
        $window = $this->open();
        CarbonImmutable::setTestNow('2026-12-06 04:00:00 UTC');
        app(AttendanceLifecycleService::class)->close($this->tutor, $this->session, 'Finalise selection test roster.');
        return $window->records()->orderBy('id')->get()->all();
    }

    private function target(AttendanceRecord $record): array
    {
        return ['id' => $record->id, 'version' => $record->version];
    }

    public function test_only_selected_records_are_verified_and_share_one_audit_operation(): void
    {
        [$first, $second, $third] = $this->pendingRoster();
        $this->actingAs($this->tutor)->postJson($this->api('/'.$this->session->id.'/verify'), ['records' => [$this->target($first), $this->target($second)]])
            ->assertOk()->assertJsonCount(2, 'data.records');
        $this->assertSame('verified', $first->fresh()->verification_status->value);
        $this->assertSame('verified', $second->fresh()->verification_status->value);
        $this->assertSame('pending', $third->fresh()->verification_status->value);
        $this->assertSame($third->version, $third->fresh()->version);
        $changes = AttendanceRecordChange::where('event_type', 'attendance.bulk_verified')->get();
        $this->assertCount(2, $changes);
        $this->assertCount(1, $changes->pluck('operation_id')->unique());
        $this->assertSame($this->tutor->id, $first->fresh()->verified_by_user_id);
    }

    public function test_empty_duplicate_or_incomplete_selection_never_verifies_the_entire_roster(): void
    {
        [$first] = $this->pendingRoster();
        $this->actingAs($this->tutor);
        foreach ([[], [$this->target($first), $this->target($first)], [['id' => $first->id]], [['id' => $first->id, 'version' => $first->version, 'unexpected' => true]]] as $selection) {
            $this->postJson($this->api('/'.$this->session->id.'/verify'), ['records' => $selection])->assertUnprocessable();
        }
        $this->assertSame(0, AttendanceRecord::where('verification_status', 'verified')->count());
    }

    public function test_stale_selection_is_atomic_and_does_not_verify_other_selected_students(): void
    {
        [$first, $second] = $this->pendingRoster();
        $this->actingAs($this->tutor)->postJson($this->api('/'.$this->session->id.'/verify'), ['records' => [$this->target($first), ['id' => $second->id, 'version' => $second->version + 1]]])
            ->assertConflict();
        $this->assertSame(0, AttendanceRecord::where('verification_status', 'verified')->count());
        $this->assertSame(0, AttendanceRecordChange::where('event_type', 'attendance.bulk_verified')->count());
    }

    public function test_records_from_another_session_cannot_be_selected(): void
    {
        [$first] = $this->pendingRoster();
        $other = $this->session->replicate();
        $other->forceFill(['session_date' => '2026-12-07', 'starts_at' => '2026-12-07 10:00:00', 'ends_at' => '2026-12-07 12:00:00'])->save();
        CarbonImmutable::setTestNow('2026-12-07 02:00:00 UTC');
        $otherWindow = app(\App\Services\Attendance\AttendanceService::class)->open($this->tutor, $other);
        $foreign = $otherWindow->records()->firstOrFail();
        $this->actingAs($this->tutor)->postJson($this->api('/'.$this->session->id.'/verify'), ['records' => [$this->target($first), $this->target($foreign)]])
            ->assertUnprocessable();
        $this->assertSame('pending', $first->fresh()->verification_status->value);
    }

    public function test_students_and_administrators_cannot_use_selected_verification(): void
    {
        [$first] = $this->pendingRoster();
        foreach ([$this->student, $this->user('parent'), $this->user('admin')] as $actor) {
            $this->actingAs($actor)->postJson($this->api('/'.$this->session->id.'/verify'), ['records' => [$this->target($first)]])->assertForbidden();
        }
        $this->assertSame('pending', $first->fresh()->verification_status->value);
    }

    public function test_existing_whole_roster_api_remains_compatible_without_a_selection_body(): void
    {
        $this->pendingRoster();
        $this->actingAs($this->tutor)->postJson($this->api('/'.$this->session->id.'/verify'), [])->assertOk()->assertJsonCount(3, 'data.records');
        $this->assertSame(3, AttendanceRecord::where('verification_status', 'verified')->count());
    }

    public function test_tutor_can_verify_a_checked_in_student_from_an_open_session_roster(): void
    {
        // The QR attendance window may legitimately open before the academic class starts.
        CarbonImmutable::setTestNow('2026-12-06 01:50:00 UTC');
        $peer = $this->user('student');
        $peerId = $this->row('students', ['user_id' => $peer->id, 'cohort_id' => $this->student->student->cohort_id, 'student_number' => 'ACTIVE-PEER']);
        $this->row('student_group', ['student_id' => $peerId, 'academic_group_id' => $this->groupId, 'academic_term_id' => $this->termId]);
        $window = $this->open();
        $life = app(AttendanceLifecycleService::class);
        $token = $life->credentials($this->tutor, $this->session)['qr']['credential'];
        $record = $life->checkIn($this->student, $this->session, 'qr', $token);
        $this->actingAs($this->tutor)->getJson($this->api('/'.$this->session->id))->assertOk()->assertJsonPath('data.capabilities.verify', true);
        $this->getJson($this->api('/'.$this->session->id.'/roster?checked_in=1'))->assertOk()->assertJsonCount(1, 'data.records');
        $this->postJson($this->api('/'.$this->session->id.'/verify'), ['records' => [$this->target($record)]])->assertOk();
        $this->assertSame('verified', $record->fresh()->verification_status->value);
        $this->assertNull($window->fresh()->finalized_at);
        $this->assertNull($window->records()->where('student_id', $peerId)->sole()->outcome);
        $this->assertSame(0, app(\App\Services\Attendance\AttendanceReportingService::class)->studentOverview($this->student, [])['overall']['total_sessions']);
        $this->postJson($this->api('/'.$this->session->id.'/verify'), [])->assertConflict();
    }

    public function test_term_and_week_filters_select_only_the_requested_academic_week(): void
    {
        $later = $this->session->replicate();
        $later->forceFill(['session_date' => '2026-12-13', 'starts_at' => '2026-12-13 10:00:00', 'ends_at' => '2026-12-13 12:00:00'])->save();
        $this->actingAs($this->tutor)->getJson($this->api('?academic_term_id='.$this->termId.'&academic_week=1'))->assertOk()
            ->assertJsonCount(1, 'data.sessions')->assertJsonPath('data.sessions.0.session_id', $this->session->id);
        $this->getJson($this->api('?academic_term_id='.$this->termId.'&academic_week=2'))->assertOk()
            ->assertJsonCount(1, 'data.sessions')->assertJsonPath('data.sessions.0.session_id', $later->id);
        $this->getJson($this->api('?academic_term_id='.$this->termId))->assertOk()->assertJsonCount(2, 'data.sessions');
        $this->getJson($this->api('?academic_week=2'))->assertUnprocessable();
    }
}
