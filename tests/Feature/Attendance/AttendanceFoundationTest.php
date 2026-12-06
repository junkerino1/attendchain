<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

namespace Tests\Feature\Attendance;

use App\Models\AttendanceRecord;
use App\Models\AttendanceRecordChange;
use App\Models\AttendanceWindow;
use App\Models\ClassSession;
use App\Models\StudentGroup;
use App\Models\User;
use App\Policies\AttendanceRecordPolicy;
use App\Services\ApiJwt;
use App\Services\Attendance\AttendanceEligibilityService;
use App\Services\Attendance\AttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use LogicException;
use Tests\TestCase;

class AttendanceFoundationTest extends TestCase
{
    private bool $fixtureDatabaseReady = false;
    private User $tutor;

    private User $student;

    private ClassSession $session;

    private int $groupId;

    private int $termId;

    private int $facultyId;

    protected function setUp(): void
    {
        parent::setUp();
        // Explicit isolated connection: never migrate the developer's configured database.
        $this->configureDatabase();
        config(['cache.default' => 'array', 'logging.default' => 'stderr',
            'app.key' => 'base64:'.base64_encode(str_repeat('m', 32)),
            'attendchain.integration.mode' => 'stub', 'attendance.academic_time_semantics' => 'malaysia_wall_clock',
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

    private function row(string $table, array $values): int
    {
        return DB::table($table)->insertGetId($values);
    }

    private function user(string $role): User
    {
        $user = new User;
        $user->forceFill(['name' => 'M2 '.$role, 'email' => uniqid('m2', true).'@example.test', 'role' => $role, 'status' => 'active'])->save();

        return $user;
    }

    private function open(): AttendanceWindow
    {
        return app(AttendanceService::class)->open($this->tutor, $this->session);
    }

    private function api(string $path = ''): string
    {
        return '/api/attendance/sessions'.$path;
    }

    public function test_opening_freezes_roster_schedule_pin_and_pending_event(): void
    {
        $window = $this->open();
        $record = $window->records()->firstOrFail();
        $event = $window->changes()->firstOrFail();
        $this->assertSame('2026-12-06 02:15:00', $window->late_deadline_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-16 04:00:00', $window->correction_deadline_at->format('Y-m-d H:i:s'));
        $this->assertSame($this->student->student->id, $record->student_id);
        $this->assertNull($record->outcome);
        $this->assertSame('pending', $record->verification_status->value);
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/D', $window->pin_ciphertext);
        $this->assertTrue(Hash::check($window->pin_ciphertext, $window->pin_hash));
        $this->assertNotSame($window->pin_ciphertext, $window->getRawOriginal('pin_ciphertext'));
        foreach (['pin_hash', 'pin_ciphertext', 'pin_version', 'credential_version'] as $field) {
            $this->assertArrayNotHasKey($field, $window->toArray());
        }
        $this->assertSame('pending', $event->audit_delivery_status);
        $this->assertSame('attendance.opened', $event->event_type);
        $this->assertArrayNotHasKey('pin', $event->after_values);
        $this->assertSame($window->id, $record->window->id);
        $this->assertSame($this->session->id, $record->classSession->id);
        $this->assertSame($this->tutor->id, $window->assignedTutorUser->id);
        $this->assertSame($this->tutor->id, $event->actor->id);
    }

    public function test_duplicate_opening_preserves_first_opening_and_roster(): void
    {
        $first = $this->open();
        $this->actingAs($this->tutor)->postJson($this->api('/'.$this->session->id.'/open'))->assertStatus(409);
        $this->assertSame(1, AttendanceWindow::count());
        $this->assertSame(1, AttendanceRecord::count());
        $this->assertSame(1, AttendanceRecordChange::count());
        $this->assertTrue($first->first_opened_at->equalTo($first->fresh()->first_opened_at));
    }

    public function test_public_opening_stays_disabled_until_phase_two(): void
    {
        config(['attendance.opening_enabled' => false]);
        $this->actingAs($this->tutor)->postJson($this->api('/'.$this->session->id.'/open'))->assertStatus(503);
        $this->assertSame(0, AttendanceWindow::count());
    }

    public function test_failure_persisting_event_rolls_back_window_and_roster(): void
    {
        AttendanceRecordChange::creating(fn () => throw new LogicException('Simulated outbox failure'));
        try {
            $this->open();
            $this->fail('Expected outbox failure.');
        } catch (LogicException $exception) {
            $this->assertSame('Simulated outbox failure', $exception->getMessage());
        } finally {
            AttendanceRecordChange::flushEventListeners();
            AttendanceRecordChange::clearBootedModels();
        }
        $this->assertSame(0, AttendanceWindow::count());
        $this->assertSame(0, AttendanceRecord::count());
    }

    public function test_frozen_roster_survives_group_membership_change(): void
    {
        $window = $this->open();
        $membership = StudentGroup::firstOrFail();
        $otherGroup = $this->row('academic_groups', array_replace(DB::table('academic_groups')->where('id', $this->groupId)->first() ?
            (array) DB::table('academic_groups')->where('id', $this->groupId)->first() : [], ['id' => null, 'group_number' => 2]));
        $membership->update(['academic_group_id' => $otherGroup]);
        $this->assertSame($this->groupId, $window->records()->firstOrFail()->academic_group_id);
        $this->actingAs($this->student)->getJson($this->api('/'.$this->session->id))->assertOk()->assertJsonPath('data.own_record.outcome', null);
    }

    public function test_database_rejects_duplicate_window(): void
    {
        $window = $this->open();
        $data = $window->getRawOriginal();
        unset($data['id']);
        $this->expectException(QueryException::class);
        DB::table('attendance_windows')->insert($data);
    }

    public function test_database_rejects_duplicate_student_session(): void
    {
        $record = $this->open()->records()->firstOrFail();
        $data = $record->getRawOriginal();
        unset($data['id']);
        $this->expectException(QueryException::class);
        DB::table('attendance_records')->insert($data);
    }

    public function test_database_rejects_inconsistent_window_session_pair(): void
    {
        $record = $this->open()->records()->firstOrFail();
        $other = $this->session->replicate();
        $other->session_date = '2026-12-07';
        $other->save();
        $this->expectException(QueryException::class);
        DB::table('attendance_records')->where('id', $record->id)->update(['class_session_id' => $other->id]);
    }

    public function test_event_content_is_immutable_but_delivery_metadata_can_change(): void
    {
        $event = $this->open()->changes()->firstOrFail();
        $event->forceFill(['attempts' => 1])->save();
        $this->assertSame(1, $event->fresh()->attempts);
        $this->expectException(LogicException::class);
        $event->forceFill(['event_type' => 'rewritten'])->save();
    }

    public function test_snapshot_and_first_opening_cannot_be_reset(): void
    {
        $window = $this->open();
        $this->expectException(LogicException::class);
        $window->forceFill(['first_opened_at' => CarbonImmutable::now('UTC')->addMinute()])->save();
    }

    public function test_authentication_and_parent_student_role_boundaries(): void
    {
        $this->getJson($this->api())->assertUnauthorized();
        $this->actingAs($this->user('parent'))->getJson($this->api())->assertForbidden();
        $this->postJson($this->api('/'.$this->session->id.'/open'))->assertForbidden();
        $this->actingAs($this->student)->postJson($this->api('/'.$this->session->id.'/open'))->assertForbidden();
        $this->actingAs($this->student)->getJson($this->api('/'.$this->session->id.'/roster'))->assertForbidden();
    }

    public function test_unrelated_tutor_cannot_view_or_open_session(): void
    {
        $actor = $this->user('tutor');
        $this->actingAs($actor)->getJson($this->api())->assertOk()->assertJsonCount(0, 'data.sessions');
        $this->getJson($this->api('/'.$this->session->id))->assertForbidden();
        $this->postJson($this->api('/'.$this->session->id.'/open'))->assertForbidden();
    }

    public function test_admin_course_faculty_scope_and_unconfirmed_write_denial(): void
    {
        $actor = $this->user('admin');
        $this->row('admins', ['user_id' => $actor->id, 'staff_number' => 'M2A', 'faculty_id' => null]);
        $this->actingAs($actor)->getJson($this->api())->assertForbidden();
        $other = $this->row('faculties', ['code' => 'OTHER', 'name' => 'Other']);
        DB::table('admins')->where('user_id', $actor->id)->update(['faculty_id' => $other]);
        $actor->unsetRelation('admin');
        $this->getJson($this->api('/'.$this->session->id))->assertForbidden();
        DB::table('admins')->where('user_id', $actor->id)->update(['faculty_id' => $this->facultyId]);
        $actor->unsetRelation('admin');
        $this->getJson($this->api('/'.$this->session->id))->assertOk();
        $this->postJson($this->api('/'.$this->session->id.'/open'))->assertForbidden();
        $record = $this->open()->records()->firstOrFail();
        $this->assertFalse(app(AttendanceRecordPolicy::class)->verify($actor, $record));
    }

    public function test_student_cannot_view_another_students_record_or_unenrolled_session(): void
    {
        $record = $this->open()->records()->firstOrFail();
        $other = $this->user('student');
        $this->assertFalse(app(AttendanceRecordPolicy::class)->view($other, $record));
        $this->actingAs($other)->getJson($this->api())->assertOk()->assertJsonCount(0, 'data.sessions');
        $this->getJson($this->api('/'.$this->session->id))->assertForbidden();
    }

    public function test_pagination_validation_and_actor_spoofing_rejection(): void
    {
        $this->actingAs($this->tutor)->getJson($this->api('?per_page=101'))->assertUnprocessable()->assertJsonStructure(['data' => ['errors']]);
        $this->getJson($this->api('?student_id=1'))->assertUnprocessable();
        $this->postJson($this->api('/'.$this->session->id.'/open'), ['opened_at' => '2026-01-01'])->assertUnprocessable();
        $this->getJson($this->api('?per_page=1'))->assertOk()->assertJsonPath('data.pagination.total', 1);
    }

    public function test_draft_cancelled_and_mismatched_terms_are_rejected(): void
    {
        $this->session->load('timetableSlot.timetable');
        $timetable = $this->session->timetableSlot->timetable;
        $timetable->update(['status' => 'draft']);
        $this->actingAs($this->tutor)->postJson($this->api('/'.$this->session->id.'/open'))->assertStatus(409);
        $timetable->update(['status' => 'published']);
        $this->session->update(['status' => 'cancelled']);
        $this->postJson($this->api('/'.$this->session->id.'/open'))->assertStatus(409);
        $this->session->update(['status' => 'scheduled']);
        $otherTerm = $this->row('academic_terms', ['code' => 'OTHER', 'start_date' => '2026-01-01', 'end_date' => '2026-02-01']);
        DB::table('course_offerings')->update(['academic_term_id' => $otherTerm]);
        $this->postJson($this->api('/'.$this->session->id.'/open'))->assertUnprocessable();
    }

    public function test_schedule_change_cancellation_and_expiry_do_not_erase_evidence(): void
    {
        $window = $this->open();
        $service = app(AttendanceService::class);
        $this->session->update(['starts_at' => '2026-12-06 10:30:00']);
        $this->assertSame('schedule_changed', $service->availability($this->session, $window));
        $this->session->update(['status' => 'cancelled']);
        $this->assertSame('cancelled', $service->availability($this->session, $window));
        $this->session->update(['starts_at' => '2026-12-06 10:00:00', 'status' => 'replacement']);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-06 04:00:00', 'UTC'));
        $this->assertSame('expired', $service->availability($this->session, $window));
        $this->assertSame(1, AttendanceRecord::count());
    }

    public function test_empty_roster_fails_without_creating_absences(): void
    {
        StudentGroup::query()->delete();
        $this->actingAs($this->tutor)->postJson($this->api('/'.$this->session->id.'/open'))->assertStatus(409);
        $this->assertSame(0, AttendanceRecord::count());
    }

    public function test_replacement_identity_and_unconfigured_timezone(): void
    {
        $this->session->update(['status' => 'replacement']);
        $this->assertSame($this->student->student->id, app(AttendanceEligibilityService::class)->roster($this->session)->first()->student_id);
        config(['attendance.academic_time_semantics' => null]);
        $this->actingAs($this->tutor)->getJson($this->api())->assertOk()->assertJsonPath('data.sessions.0.attendance_status', 'not_recorded');
        $this->postJson($this->api('/'.$this->session->id.'/open'))->assertStatus(503);
        $this->assertSame(0, AttendanceWindow::count());
    }

    public function test_existing_jwt_authentication_resolves_student_identity(): void
    {
        config(['services.api_jwt_secret' => str_repeat('c', 64)]);
        $token = app(ApiJwt::class)->issue($this->student);
        $this->withToken($token)->getJson($this->api())->assertOk()->assertJsonCount(1, 'data.sessions');
    }

    public function test_student_list_uses_frozen_roster_not_new_membership(): void
    {
        $window = $this->open();
        $newUser = $this->user('student');
        $student = $this->row('students', ['user_id' => $newUser->id,
            'cohort_id' => $this->student->student->cohort_id, 'student_number' => 'M2NEW']);
        $this->row('student_group', ['student_id' => $student, 'academic_group_id' => $this->groupId, 'academic_term_id' => $this->termId]);
        $this->actingAs($newUser)->getJson($this->api())->assertOk()->assertJsonCount(0, 'data.sessions');
        $this->getJson($this->api('/'.$this->session->id))->assertForbidden();
        $this->assertSame(1, $window->records()->count());
    }

    public function test_historical_tutor_can_read_but_unrelated_tutor_cannot_open(): void
    {
        $this->open();
        $newTutor = $this->user('tutor');
        $newTutorId = $this->row('tutors', ['user_id' => $newTutor->id, 'faculty_id' => $this->facultyId, 'staff_number' => 'M2NEW']);
        DB::table('classes')->update(['tutor_id' => $newTutorId]);
        $this->actingAs($this->tutor)->getJson($this->api())->assertOk()->assertJsonCount(1, 'data.sessions');
        $this->getJson($this->api('/'.$this->session->id.'/roster'))->assertOk();
        $this->postJson($this->api('/'.$this->session->id.'/open'))->assertForbidden();
    }

    public function test_guarded_models_do_not_accept_untrusted_mass_assignment(): void
    {
        $this->expectException(MassAssignmentException::class);
        AttendanceWindow::create(['class_session_id' => $this->session->id, 'state' => 'open']);
    }

    public function test_date_to_only_filter_and_unrecorded_roster(): void
    {
        $this->actingAs($this->tutor)->getJson($this->api('?date_to=2026-12-06'))->assertOk()->assertJsonCount(1, 'data.sessions');
        $this->getJson($this->api('/'.$this->session->id.'/roster'))->assertStatus(409);
        $this->assertSame(0, AttendanceRecord::count());
    }

    public function test_roster_response_contains_no_credentials_or_unnecessary_personal_data(): void
    {
        $this->open();
        $response = $this->actingAs($this->tutor)->getJson($this->api('/'.$this->session->id.'/roster'))->assertOk();
        $record = $response->json('data.records.0');
        $this->assertArrayNotHasKey('email', $record);
        $this->assertArrayNotHasKey('academic_snapshot', $record);
        $window = $this->getJson($this->api('/'.$this->session->id))->assertOk()->json('data.window');
        $this->assertArrayNotHasKey('pin_hash', $window);
        $this->assertArrayNotHasKey('pin_ciphertext', $window);
    }

    public function test_partial_roster_failure_rolls_back_every_created_entry(): void
    {
        $another = $this->user('student');
        $student = $this->row('students', ['user_id' => $another->id,
            'cohort_id' => $this->student->student->cohort_id, 'student_number' => 'M2SECOND']);
        $this->row('student_group', ['student_id' => $student, 'academic_group_id' => $this->groupId,
            'academic_term_id' => $this->termId]);
        $count = 0;
        AttendanceRecord::creating(function () use (&$count): void {
            if (++$count === 2) {
                throw new LogicException('Simulated second roster entry failure');
            }
        });
        try {
            $this->open();
            $this->fail('Expected roster failure.');
        } catch (LogicException $exception) {
            $this->assertSame('Simulated second roster entry failure', $exception->getMessage());
        } finally {
            AttendanceRecord::flushEventListeners();
            AttendanceRecord::clearBootedModels();
        }
        $this->assertSame(0, AttendanceWindow::count());
        $this->assertSame(0, AttendanceRecord::count());
        $this->assertSame(0, AttendanceRecordChange::count());
    }
}
