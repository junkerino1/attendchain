<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace Tests\Feature;

use App\Models\AcademicGroup;
use App\Models\AcademicTerm;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Faculty;
use App\Models\Programme;
use App\Models\Student;
use App\Models\Tutor;
use App\Services\Timetable\CourseStaffAssignment;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AcademicSetupApiTest extends TestCase
{
    private string $token;

    /** Bootstrap the actual API without depending on the repository's other test modules. */
    public function createApplication(): Application
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    /** Use the real core migrations in an isolated database; never touch the developer database. */
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'academic_setup_test', 'database.connections.academic_setup_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true,
        ], 'cache.default' => 'array', 'logging.default' => 'stderr']);
        (require database_path('migrations/0001_01_01_000000_create_users_table.php'))->up();
        Schema::table('users', function ($table) {
            $table->string('role');
            $table->string('status');
            $table->string('api_token_hash')->nullable();
        });
        $paths = glob(database_path('migrations/2026_11_12_*.php'));
        sort($paths);
        foreach ($paths as $path) {
            if (preg_match('/_0000(\d{2})_/', basename($path), $match) && (int) $match[1] <= 20) {
                (require $path)->up();
            }
        }
        (require database_path('migrations/2026_11_12_000023_add_course_teacher_eligibility.php'))->up();
        (require database_path('migrations/2026_11_12_000022_create_teacher_preferences_table.php'))->up();
        (require database_path('migrations/2026_11_14_000032_add_faculty_to_courses.php'))->up();
        (require database_path('migrations/2026_12_09_000001_allow_unassigned_class_tutors.php'))->up();
        (require database_path('migrations/2026_12_09_000002_add_course_default_hours.php'))->up();
        foreach (['students', 'tutors'] as $table) {
            Schema::table($table, fn ($blueprint) => $blueprint->dropColumn('name'));
        }
        $this->token = bin2hex(random_bytes(32));
        DB::table('users')->insert(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'unused',
            'role' => 'admin', 'status' => 'active', 'api_token_hash' => hash('sha256', $this->token)]);
        $this->withToken($this->token);
        $faculty = Faculty::create(['code' => 'FOCS', 'name' => 'Computing']);
        AcademicTerm::create(['code' => '202701', 'start_date' => '2027-01-18', 'end_date' => '2027-04-25']);
        AcademicTerm::create(['code' => '202705', 'start_date' => '2027-05-01', 'end_date' => '2027-08-01']);
        foreach (['8787', '9001', '9002'] as $number) {
            $user = DB::table('users')->insertGetId(['name' => 'Tutor '.$number, 'email' => $number.'@example.test',
                'password' => 'unused', 'role' => 'tutor', 'status' => 'active']);
            Tutor::create(['user_id' => $user, 'faculty_id' => $faculty->id, 'staff_number' => $number]);
        }
    }

    /** Create one programme with five groups for the tests' offering/enrolment requests. */
    private function calendarFixture(): array
    {
        (require database_path('migrations/2026_11_12_000021_create_class_sessions_table.php'))->up();
        (require database_path('migrations/2026_11_14_000031_add_class_session_replacements.php'))->up();
        $programme = $this->programme(['group_count' => 2]);
        $this->createCourseWithStaff(['code' => 'CAL101', 'name' => 'Calendar course', 'faculty_code' => 'FOCS',
            'offering' => $this->offering($programme['academic_groups'])])->assertCreated();
        $this->postJson('/api/academic-groups/students', ['academic_group_id' => $programme['academic_groups'][0]['id'],
            'student_numbers' => ['270001']])->assertOk();
        $term = AcademicTerm::where('code', '202701')->sole();
        $timetable = DB::table('timetables')->insertGetId(['academic_term_id' => $term->id, 'version' => 1, 'status' => 'draft']);
        foreach (['HALL', 'REPLACEMENT-HALL'] as $code) {
            $venues[$code] = DB::table('venues')->insertGetId(['faculty_id' => Faculty::first()->id, 'code' => $code,
                'venue_type' => 'hall', 'capacity' => 100, 'access_type' => 'all']);
        }
        foreach (CourseOffering::sole()->classes()->orderBy('id')->get() as $index => $class) {
            $slots[] = DB::table('timetable_slots')->insertGetId(['timetable_id' => $timetable, 'class_id' => $class->id,
                'venue_id' => $venues['HALL'], 'day_of_week' => $index + 1,
                'start_time' => '08:00:00', 'end_time' => '10:00:00', 'is_locked' => false]);
        }
        $userId = DB::table('users')->where('email', 'admin@example.test')->value('id');
        foreach (['2027-01-25', '2027-01-31'] as $date) {
            DB::table('academic_holidays')->insert(['academic_term_id' => $term->id, 'date' => $date,
                'reason' => 'Test public holiday', 'created_by' => $userId]);
        }
        DB::table('academic_holidays')->insert(['academic_term_id' => AcademicTerm::where('code', '202705')->sole()->id,
            'date' => '2027-01-26', 'reason' => 'Different term', 'created_by' => $userId]);
        return [$timetable, $slots, $venues, $userId];
    }

    /** Build a published calendar without invoking teammate submission/approval workflows. */
    private function availabilityFixture(): array
    {
        $this->travelTo(\Carbon\Carbon::parse('2027-01-18 07:00:00'));
        [$id, $slots, $venues, $userId] = $this->calendarFixture();
        (require database_path('migrations/2026_11_14_000203_create_class_replacement_requests_table.php'))->up();
        $this->postJson('/api/timetables/status', ['timetable_id' => $id, 'state' => 'active'])->assertOk();
        $original = DB::table('class_sessions')->where('timetable_slot_id', $slots[0])->where('session_date', '2027-01-18')->sole();
        return [$original, $id, $slots, $venues, $userId];
    }

    public function test_replacement_availability_reuses_constraints_without_changing_the_schedule(): void
    {
        [$original, $id, $slots, $venues] = $this->availabilityFixture();
        $url = '/api/venues/available?class_session_id='.$original->id.'&date=2027-01-18';
        $before = DB::table('class_sessions')->orderBy('id')->get()->toJson();
        $queries = [];
        DB::listen(function ($query) use (&$queries) { $queries[] = $query->sql; });
        $data = $this->getJson($url)->assertOk()->assertJsonPath('data.duration_minutes', 120)->json('data');
        $this->assertCount(2, $data['academic_groups']);
        $this->assertNotEmpty($data['options']);
        $this->assertSame('10:00', $data['options'][0]['start_time']);
        $this->assertSame('18:00', end($data['options'])['start_time']);
        $this->assertSame($before, DB::table('class_sessions')->orderBy('id')->get()->toJson());
        $this->assertSame(0, DB::table('class_replacement_requests')->count());
        $this->assertLessThan(30, count($queries), 'Search should preload its data instead of querying per candidate.');

        // A closure ending at 11:00 permits a candidate starting exactly at 11:00.
        DB::table('venue_unavailabilities')->insert(['venue_id' => $venues['HALL'], 'starts_at' => '2027-01-18 10:00:00',
            'ends_at' => '2027-01-18 11:00:00', 'reason' => 'Maintenance']);
        $options = $this->getJson($url)->assertOk()->json('data.options');
        $this->assertSame([$venues['REPLACEMENT-HALL']], array_column($options[0]['venues'], 'id'));
        $this->assertCount(2, collect($options)->firstWhere('start_time', '11:00')['venues']);

        // One group's tutorial blocks the shared lecture for BOTH groups, regardless of venue.
        DB::table('class_sessions')->where('timetable_slot_id', $slots[1])->where('session_date', '2027-01-19')->update([
            'session_date' => '2027-01-18', 'starts_at' => '2027-01-18 12:00:00', 'ends_at' => '2027-01-18 13:00:00']);
        $times = $this->getJson($url)->assertOk()->json('data.options');
        $this->assertNotContains('11:00', array_column($times, 'start_time'));
        $this->assertNotContains('12:00', array_column($times, 'start_time'));
        // Cancelled bookings free the group. Archived bookings must also stop blocking.
        DB::table('class_sessions')->where('timetable_slot_id', $slots[1])->where('session_date', '2027-01-18')->update(['status' => 'cancelled']);
        $this->assertContains('11:00', array_column($this->getJson($url)->assertOk()->json('data.options'), 'start_time'));
        // Even a matching group/room booking must not block candidates from an archived version.
        $archived = DB::table('timetables')->insertGetId(['academic_term_id' => AcademicTerm::where('code', '202701')->sole()->id,
            'version' => 2, 'status' => 'archived']);
        $archivedSlot = DB::table('timetable_slots')->insertGetId(['timetable_id' => $archived,
            'class_id' => DB::table('timetable_slots')->where('id', $slots[0])->value('class_id'),
            'venue_id' => $venues['REPLACEMENT-HALL'], 'day_of_week' => 1, 'start_time' => '10:00:00', 'end_time' => '12:00:00']);
        DB::table('class_sessions')->insert(['timetable_slot_id' => $archivedSlot, 'session_date' => '2027-01-18',
            'starts_at' => '2027-01-18 10:00:00', 'ends_at' => '2027-01-18 12:00:00', 'status' => 'scheduled']);
        $this->assertContains('11:00', array_column($this->getJson($url)->assertOk()->json('data.options'), 'start_time'));
        $this->getJson('/api/venues/available?class_session_id='.$original->id.'&date=2027-01-25')->assertOk()
            ->assertJsonCount(0, 'data.options')->assertJsonPath('data.reason', 'The selected date is a public holiday.');
        $this->getJson('/api/venues/available?class_session_id='.$original->id.'&date=2027-01-24')->assertOk()->assertJsonCount(0, 'data.options');
    }

    public function test_replacement_availability_uses_occurrence_duration_and_checks_tutor_and_venue(): void
    {
        [$original, $id, $slots, $venues] = $this->availabilityFixture();
        DB::table('class_sessions')->where('id', $original->id)->update(['ends_at' => '2027-01-18 09:00:00']);
        $url = '/api/venues/available?class_session_id='.$original->id.'&date=2027-01-18';
        $this->getJson($url)->assertOk()->assertJsonPath('data.duration_minutes', 60)
            ->assertJsonPath('data.options.0.start_time', '09:00')->assertJsonPath('data.options.0.end_time', '10:00');
        $tutor = Tutor::where('staff_number', '8787')->sole();
        $tutor->tutorAvailabilities()->create(['day_of_week' => 1, 'start_time' => '12:00:00', 'end_time' => '14:00:00']);
        $options = $this->getJson($url)->assertOk()->json('data.options');
        $this->assertSame(['12:00', '12:30', '13:00'], array_column($options, 'start_time'));
        DB::table('venues')->where('id', $venues['HALL'])->update(['access_type' => 'faculty_only']);
        $options = $this->getJson($url)->assertOk()->json('data.options');
        $this->assertSame([$venues['REPLACEMENT-HALL']], array_column($options[0]['venues'], 'id'));
        DB::table('venues')->where('id', $venues['REPLACEMENT-HALL'])->update(['venue_type' => 'lab']);
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data.options');
    }

    public function test_replacement_availability_enforces_ownership_inputs_and_request_state(): void
    {
        [$original, $id, $slots, $venues, $userId] = $this->availabilityFixture();
        $url = '/api/venues/available?class_session_id='.$original->id.'&date=2027-01-18';
        foreach (['/api/venues/available', '/api/venues/available?class_session_id=bad&date=2027-01-18',
            '/api/venues/available?class_session_id='.$original->id.'&date=2027-04-26'] as $invalid) {
            $this->getJson($invalid)->assertUnprocessable();
        }
        $this->getJson('/api/venues/available?class_session_id=999999&date=2027-01-18')->assertNotFound();
        DB::table('users')->where('id', $userId)->update(['role' => 'tutor']);
        Tutor::where('staff_number', '9001')->update(['user_id' => $userId]);
        $this->getJson($url)->assertForbidden();
        Tutor::where('staff_number', '9001')->update(['user_id' => DB::table('users')->where('email', '9001@example.test')->value('id')]);
        Tutor::where('staff_number', '8787')->update(['user_id' => $userId]);
        $this->getJson($url)->assertOk();
        $this->getJson('/api/venues/available?class_session_id='.$original->id.'&date=2027-01-17')->assertUnprocessable();
        DB::table('users')->where('id', $userId)->update(['role' => 'student']);
        $this->getJson($url)->assertForbidden();
        DB::table('users')->where('id', $userId)->update(['role' => 'admin']);
        DB::table('class_sessions')->where('id', $original->id)->update(['status' => 'completed']);
        $this->getJson($url)->assertConflict();
        DB::table('class_sessions')->where('id', $original->id)->update(['status' => 'cancelled']);
        $this->getJson($url)->assertOk();
        DB::table('timetables')->where('id', $id)->update(['status' => 'draft']);
        $this->getJson($url)->assertConflict();
        DB::table('timetables')->where('id', $id)->update(['status' => 'published']);
        DB::table('class_replacement_requests')->insert(['reference_code' => 'PENDING-TEST', 'class_session_id' => $original->id,
            'tutor_id' => Tutor::where('staff_number', '8787')->sole()->id, 'course_offering_id' => CourseOffering::sole()->id,
            'proposed_date' => '2027-01-20', 'proposed_start_time' => '12:00:00', 'proposed_end_time' => '14:00:00',
            'reason' => 'Test request', 'status' => 'pending']);
        $this->getJson($url)->assertConflict();
        $this->withToken('invalid')->getJson($url)->assertUnauthorized();
    }

    public function test_draft_calendar_previews_fourteen_weeks_and_holidays_without_writes(): void
    {
        [$id] = $this->calendarFixture();
        $url = '/api/timetables/'.$id;
        $this->getJson('/api/timetables?term=202701')->assertOk()->assertJsonMissingPath('data.timetables.0.slots');
        $this->getJson($url)->assertOk()->assertJsonPath('data.timetable.view', 'weekly')->assertJsonCount(5, 'data.timetable.slots');
        for ($week = 1; $week <= 14; $week++) {
            $this->getJson($url.'?view=calendar&week='.$week)->assertOk()->assertJsonPath('data.timetable.week', $week)
                ->assertJsonPath('data.timetable.total_weeks', 14)->assertJsonCount(5, 'data.timetable.sessions');
        }
        $this->getJson($url.'?view=calendar&week=2')->assertOk()->assertJsonPath('data.timetable.is_preview', true)
            ->assertJsonPath('data.timetable.week_start', '2027-01-25')->assertJsonPath('data.timetable.week_end', '2027-01-31')
            ->assertJsonCount(2, 'data.timetable.holidays')->assertJsonPath('data.timetable.sessions.0.status', 'cancelled')
            ->assertJsonPath('data.timetable.sessions.0.session_id', null);
        $this->assertSame(0, DB::table('class_sessions')->count());
        $this->getJson($url.'?view=calendar&week=14')->assertOk()->assertJsonPath('data.timetable.week_end', '2027-04-25');
        foreach (['view=calendar', 'view=calendar&week=15', 'view=calendar&week=0', 'view=calendar&week=abc', 'view=weekly&week=2', 'view=unknown'] as $query) {
            $this->getJson($url.'?'.$query)->assertUnprocessable();
        }
        DB::table('academic_terms')->where('code', '202701')->update(['end_date' => '2027-04-21']);
        $this->getJson($url.'?view=calendar&week=14')->assertOk()->assertJsonPath('data.timetable.week_end', '2027-04-21');
    }

    public function test_actual_calendar_reads_materialized_cancellations_and_replacements_with_personal_scope(): void
    {
        [$id, $slots, $venues, $userId] = $this->calendarFixture();
        $this->postJson('/api/timetables/status', ['timetable_id' => $id, 'state' => 'active'])->assertOk()
            ->assertJsonPath('data.sessions_created', 70);
        $original = DB::table('class_sessions')->where('timetable_slot_id', $slots[0])->where('session_date', '2027-01-25')->sole();
        $this->assertSame('cancelled', $original->status);
        // Same row contract as Zhi Yi's approved replacement; no duplicate replacement workflow.
        $replacement = DB::table('class_sessions')->insertGetId(['timetable_slot_id' => $slots[0],
            'session_date' => '2027-02-03', 'starts_at' => '2027-02-03 14:00:00', 'ends_at' => '2027-02-03 16:00:00',
            'venue_id' => $venues['REPLACEMENT-HALL'], 'status' => 'replacement', 'replacement_for_session_id' => $original->id]);
        $url = '/api/timetables/'.$id.'?view=calendar&week=';
        $this->getJson($url.'2')->assertOk()->assertJsonPath('data.timetable.is_preview', false)
            ->assertJsonPath('data.timetable.sessions.0.session_id', $original->id)
            ->assertJsonPath('data.timetable.sessions.0.status', 'cancelled');
        $rows = $this->getJson($url.'3')->assertOk()->assertJsonCount(6, 'data.timetable.sessions')->json('data.timetable.sessions');
        $row = collect($rows)->firstWhere('session_id', $replacement);
        $this->assertSame('2027-02-03', $row['date']);
        $this->assertSame(3, $row['day_of_week']);
        $this->assertSame('14:00', $row['start_time']);
        $this->assertSame('REPLACEMENT-HALL', $row['venue_code']);
        $this->assertSame($original->id, $row['replacement_for_session_id']);
        $this->postJson('/api/timetables/status', ['timetable_id' => $id, 'state' => 'active'])->assertOk()
            ->assertJsonPath('data.sessions_created', 0);
        DB::table('users')->where('id', $userId)->update(['role' => 'tutor']);
        Tutor::where('staff_number', '8787')->update(['user_id' => $userId]);
        $this->getJson('/api/tutor/timetable?term=202701&week=3')->assertOk()
            ->assertJsonCount(2, 'data.timetables.0.sessions')->assertJsonPath('data.timetables.0.view', 'calendar');
        $this->getJson('/api/tutor/timetable?term=202701')->assertUnprocessable();
        $this->getJson('/api/tutor/timetable?term=202701&week=15')->assertUnprocessable();
        $this->getJson('/api/tutor/timetable?term=202701&week=3&view=weekly')->assertUnprocessable();
        $this->getJson('/api/tutor/timetable?term=202701&week=3&tutor=9001')->assertUnprocessable();
        DB::table('users')->where('id', $userId)->update(['role' => 'student']);
        Student::where('student_number', '270001')->update(['user_id' => $userId]);
        $this->getJson('/api/student/timetable?term=202701&week=3')->assertOk()->assertJsonCount(4, 'data.timetables.0.sessions');
        $this->getJson('/api/student/timetable?term=202701&week=3&academic_group=RDS2S3G2')->assertUnprocessable();
        DB::table('users')->where('id', $userId)->update(['role' => 'admin']);
        $this->postJson('/api/timetables/status', ['timetable_id' => $id, 'state' => 'archived'])->assertOk();
        $this->getJson($url.'3')->assertOk()->assertJsonPath('data.timetable.state', 'archived')->assertJsonCount(6, 'data.timetable.sessions');
        DB::table('users')->where('id', $userId)->update(['role' => 'student']);
        $this->getJson('/api/student/timetable?term=202701&week=3')->assertOk()->assertJsonCount(0, 'data.timetables');
    }

    public function test_venue_detail_matches_list_closures_and_enforces_access(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-08 10:00:00'));
        $id = DB::table('venues')->insertGetId(['faculty_id' => Faculty::first()->id, 'code' => 'D201',
            'venue_type' => 'lab', 'capacity' => 30, 'access_type' => 'all']);
        foreach ([['09:00:00', '10:00:00'], ['10:00:00', '11:00:00'], ['12:00:00', '13:00:00']] as [$start, $end]) {
            DB::table('venue_unavailabilities')->insert(['venue_id' => $id, 'starts_at' => '2026-12-08 '.$start,
                'ends_at' => '2026-12-08 '.$end, 'reason' => 'Maintenance']);
        }
        $detail = $this->getJson('/api/venue/'.$id)->assertOk()->assertJsonPath('data.venue.id', $id)
            ->assertJsonPath('data.venue.availability_status', 'unavailable')
            ->assertJsonCount(3, 'data.venue.unavailabilities')
            ->assertJsonPath('data.venue.unavailabilities.0.status', 'expired')
            ->assertJsonPath('data.venue.unavailabilities.1.status', 'active')
            ->assertJsonPath('data.venue.unavailabilities.2.status', 'upcoming')->json('data.venue');
        $this->assertSame($detail, $this->getJson('/api/venue')->assertOk()->json('data.venues.0'));
        DB::table('venue_unavailabilities')->where('venue_id', $id)->delete();
        $this->getJson('/api/venue/'.$id)->assertOk()->assertJsonPath('data.venue.availability_status', 'available')
            ->assertJsonCount(0, 'data.venue.unavailabilities');
        $this->getJson('/api/venue/999999')->assertNotFound();
        $this->getJson('/api/venue/not-a-number')->assertNotFound();
        foreach (['tutor', 'student'] as $role) {
            DB::table('users')->where('email', 'admin@example.test')->update(['role' => $role]);
            $this->getJson('/api/venue/'.$id)->assertForbidden();
        }
        $this->withToken('invalid')->getJson('/api/venue/'.$id)->assertUnauthorized();
    }

    /** Build the default 2x3 academic_levels payload for test fixtures. */
    private function defaultAcademicLevels(): array
    {
        $levels = [];
        foreach ([1, 2] as $year) {
            foreach ([1, 2, 3] as $semester) {
                $levels[] = ['year' => $year, 'semester' => $semester];
            }
        }

        return $levels;
    }

    /** Create one programme with five groups for the tests' offering/enrolment requests. */
    private function programme(array $changes = []): array
    {
        $input = array_replace([
            'code' => 'RDS', 'name' => 'Degree in Data Science', 'faculty_code' => 'FOCS',
            'intake_code' => '202601', 'year' => 2, 'semester' => 3, 'term' => '202701', 'group_count' => 5,
            'academic_levels' => $this->defaultAcademicLevels(),
        ], $changes);
        $this->postJson('/api/programme', array_intersect_key($input, array_flip(['code', 'name', 'faculty_code', 'academic_levels'])))->assertCreated();

        $level = $input['code'].$input['year'].'S'.$input['semester'];
        if (isset($input['course_codes'])) $this->putJson('/api/academic-level/'.$level.'/courses', ['course_codes' => $input['course_codes']])->assertOk();
        $data = $this->postJson('/api/term-setup/groups', ['academic_level' => $level, 'term' => $input['term'],
            'intake_code' => $input['intake_code'], 'group_count' => $input['group_count']])->assertCreated()->json('data');
        return $data + ['programme' => ['code' => $input['code']], 'compulsory_courses' => $input['course_codes'] ?? []];
    }

    /** A weekly two-hour lecture and group-specific one-hour tutorial/two-hour practical. */
    /** Fixtures that need a timetable explicitly staff the newly created course as a second step. */
    private function createCourseWithStaff(array $payload): \Illuminate\Testing\TestResponse
    {
        $staff = $payload['offering'] ?? [];
        unset($payload['offering']);
        foreach (['lecture_hours', 'tutorial_hours', 'practical_hours'] as $field) $payload[$field] = $staff[$field];
        $response = $this->postJson('/api/course', $payload);
        if ($response->status() !== 201) return $response;
        foreach ($staff['academic_level'] as $level) {
            $existing = $this->getJson('/api/academic-level/'.$level.'/courses')->assertOk()->json('data.courses');
            $codes = array_unique([...array_column($existing, 'code'), $payload['code']]);
            $this->putJson('/api/academic-level/'.$level.'/courses', ['course_codes' => array_values($codes)])->assertOk();
        }
        $offeringInput = array_intersect_key($staff, array_flip(['term', 'academic_level', 'offering_code']));
        $setup = app(\App\Services\Timetable\CourseOfferingSetup::class);
        try {
            $offering = $setup->createUnassigned(Course::where('code', $payload['code'])->sole(), $offeringInput);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            return \Illuminate\Testing\TestResponse::fromBaseResponse(
                \App\Http\Middleware\ApiEnvelope::format(response()->json(['message' => $exception->getMessage(), 'errors' => $exception->errors()], 422))
            );
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception) {
            return \Illuminate\Testing\TestResponse::fromBaseResponse(
                \App\Http\Middleware\ApiEnvelope::format(response()->json(['message' => $exception->getMessage()], $exception->getStatusCode()))
            );
        }
        $offeringPayload = $setup->response($offering);
        if (isset($staff['tutors'])) {
            $numbers = array_filter([$staff['lecturer'] ?? null, ...$staff['tutors']]);
            $teachers = Tutor::whereIn('staff_number', $numbers)->get()->keyBy('staff_number');
            $offering->course->eligibletutors()->syncWithoutDetaching($teachers->modelKeys());
            app(CourseStaffAssignment::class)->assign($offering, isset($staff['lecturer']) ? $teachers[$staff['lecturer']]->id : null,
                array_map(fn ($number) => $teachers[$number]->id, $staff['tutors']));
        }
        return \Illuminate\Testing\TestResponse::fromBaseResponse(
            \App\Http\Middleware\ApiEnvelope::format(response()->json(['message' => 'Course offering created successfully.',
                'course' => ['code' => $payload['code']], 'offering' => $offeringPayload], 201))
        );
    }

    /** Create reusable catalogue data; the distributor itself must prepare groups and offerings. */
    private function distributionFixture(): void
    {
        (require database_path('migrations/2026_11_12_000021_create_class_sessions_table.php'))->up();
        (require database_path('migrations/2026_11_14_000031_add_class_session_replacements.php'))->up();
        $this->postJson('/api/programme', ['code' => 'RSD', 'name' => 'Software', 'faculty_code' => 'FOCS',
            'academic_levels' => $this->defaultAcademicLevels()])->assertCreated();
        $this->postJson('/api/course', ['code' => 'BAL101', 'name' => 'Balanced groups', 'faculty_code' => 'FOCS',
            'lecture_hours' => 2, 'tutorial_hours' => 1, 'practical_hours' => 2])->assertCreated();
        $this->putJson('/api/academic-level/RSD2S3/courses', ['course_codes' => ['BAL101']])->assertOk();
    }

    private function distributionInput(int $from, int $to): array
    {
        return ['academic_level' => 'RSD2S3', 'max_students_per_group' => 15,
            'student_numbers' => array_map(fn ($n) => 'S'.str_pad((string) $n, 3, '0', STR_PAD_LEFT), range($from, $to))];
    }

    public function test_group_student_list_returns_only_selected_members_with_nullable_account_names(): void
    {
        $programme = $this->programme(['group_count' => 2, 'intake_code' => '202605']);
        $groupId = $programme['academic_groups'][0]['id'];
        $otherId = $programme['academic_groups'][1]['id'];
        $this->postJson('/api/academic-groups/students', ['academic_group_id' => $groupId, 'student_numbers' => ['S002', 'S001']])->assertOk();
        $this->postJson('/api/academic-groups/students', ['academic_group_id' => $otherId, 'student_numbers' => ['S999']])->assertOk();
        $account = DB::table('users')->insertGetId(['name' => 'Alice Student', 'email' => 'alice@example.test', 'password' => 'unused', 'role' => 'student', 'status' => 'active']);
        Student::where('student_number', 'S002')->update(['user_id' => $account]);
        $url = '/api/academic-groups/'.$groupId.'/students';
        $this->getJson($url)->assertOk()->assertJsonPath('data.academic_group_id', $groupId)
            ->assertJsonPath('data.academic_group', 'RDS2S3G1')->assertJsonPath('data.term', '202701')
            ->assertJsonPath('data.intake_code', '202605')->assertJsonPath('data.total_students', 2)
            ->assertJsonPath('data.students', [['student_number' => 'S001', 'name' => null], ['student_number' => 'S002', 'name' => 'Alice Student']]);
        $empty = AcademicGroup::create(['cohort_id' => $programme['cohort']['id'],
            'academic_level_id' => AcademicGroup::findOrFail($groupId)->academic_level_id,
            'academic_term_id' => AcademicTerm::where('code', '202701')->sole()->id, 'group_number' => 3]);
        $this->getJson('/api/academic-groups/'.$empty->id.'/students')->assertOk()->assertJsonPath('data.students', [])->assertJsonPath('data.total_students', 0);
        $this->getJson('/api/academic-groups/999999/students')->assertNotFound();
        $this->getJson('/api/academic-groups/not-an-id/students')->assertNotFound();
        foreach (['student', 'tutor'] as $role) {
            DB::table('users')->where('email', 'admin@example.test')->update(['role' => $role]);
            $this->getJson($url)->assertForbidden();
        }
        $this->withToken('invalid')->getJson($url)->assertUnauthorized();
    }

    public function test_distribution_balances_new_and_existing_students_without_creating_course_classes(): void
    {
        $this->distributionFixture();
        $first = $this->postJson('/api/academic-groups/distribute', $this->distributionInput(1, 20))->assertOk()
            ->assertJsonPath('data.groups_created', 2)->assertJsonPath('data.intake_code', '202605')
            ->assertJsonPath('data.groups.0.student_count', 10)
            ->assertJsonPath('data.groups.1.student_count', 10)->json('data');
        $memberships = DB::table('student_group')->pluck('id', 'student_id')->all();
        $retry = $this->distributionInput(1, 20);
        $retry['student_numbers'] = implode("\n", [...$retry['student_numbers'], 'S001']);
        $this->postJson('/api/academic-groups/distribute', $retry)->assertOk()->assertJsonPath('data.duplicates_skipped', 1)
            ->assertJsonPath('data.groups_created', 0)->assertJsonPath('data.students_added', 0)
            ->assertJsonPath('data.already_enrolled_skipped', 20);
        $this->assertSame($memberships, DB::table('student_group')->pluck('id', 'student_id')->all());
        // Change catalogue defaults after preparation: the new group must still get two-hour practicals.
        Course::where('code', 'BAL101')->update(['practical_hours' => 3]);
        $next = $this->postJson('/api/academic-groups/distribute', $this->distributionInput(21, 35))->assertOk()
            ->assertJsonPath('data.groups_created', 1)->assertJsonPath('data.groups_reused', 2)
            ->assertJsonPath('data.total_students', 35)->assertJsonPath('data.students_added', 15)
            ->json('data');
        $this->assertSame([12, 12, 11], array_column($next['groups'], 'student_count'));
        $this->assertNotEmpty($next['moved_students']);
        $this->assertSame(35, count(array_unique(array_merge(...array_column($next['groups'], 'student_numbers')))));
        $this->assertSame($memberships, DB::table('student_group')->whereIn('student_id', array_keys($memberships))->pluck('id', 'student_id')->all());
        $this->assertSame(0, CourseOffering::count());
        $this->assertSame(0, DB::table('classes')->count());
    }

    public function test_distribution_leaves_existing_classes_and_draft_slots_unchanged_and_blocks_publication_history(): void
    {
        $this->distributionFixture();
        $this->postJson('/api/academic-groups/distribute', $this->distributionInput(1, 20))->assertOk();
        $this->postJson('/api/offerings', ['term' => '202701'])->assertCreated();
        $term = AcademicTerm::where('code', '202701')->sole();
        $draft = DB::table('timetables')->insertGetId(['academic_term_id' => $term->id, 'version' => 1, 'status' => 'draft']);
        $venue = DB::table('venues')->insertGetId(['faculty_id' => Faculty::first()->id, 'code' => 'HALL', 'venue_type' => 'hall', 'capacity' => 100, 'access_type' => 'all']);
        $slot = DB::table('timetable_slots')->insertGetId(['timetable_id' => $draft,
            'class_id' => CourseOffering::sole()->classes()->where('class_type', 'lecture')->sole()->id, 'venue_id' => $venue,
            'day_of_week' => 1, 'start_time' => '08:00:00', 'end_time' => '10:00:00', 'is_locked' => true]);
        $before = [];
        foreach (['timetables', 'timetable_slots', 'classes', 'class_groups', 'course_offerings'] as $table) {
            $before[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }
        $this->postJson('/api/academic-groups/distribute', $this->distributionInput(21, 35))->assertOk()
            ->assertJsonPath('data.groups_created', 1)->assertJsonCount(3, 'data.groups');
        foreach ($before as $table => $rows) $this->assertSame($rows, DB::table($table)->orderBy('id')->get()->toJson(), $table.' must not change during student allocation.');
        $this->assertFalse(Schema::hasColumn('timetables', 'needs_regeneration'));
        $this->assertFalse(Schema::hasColumn('timetable_slots', 'is_stale'));
        $this->assertFalse(Schema::hasColumn('academic_terms', 'timetable_published_at'));
        DB::table('timetables')->where('id', $draft)->update(['status' => 'published']);
        $this->postJson('/api/academic-groups/distribute', $this->distributionInput(36, 40))->assertConflict();
        DB::table('timetables')->where('id', $draft)->update(['status' => 'draft']);
        DB::table('class_sessions')->insert(['timetable_slot_id' => $slot, 'session_date' => '2027-01-18',
            'starts_at' => '2027-01-18 08:00:00', 'ends_at' => '2027-01-18 10:00:00', 'status' => 'scheduled']);
        $this->postJson('/api/academic-groups/distribute', $this->distributionInput(36, 40))->assertConflict();
        $this->assertSame(35, Student::count());
    }

    public function test_distribution_rolls_back_invalid_students_and_checks_permissions(): void
    {
        $this->distributionFixture();
        foreach ([['student_numbers' => []], ['max_students_per_group' => 0], ['term' => '202705']] as $bad) {
            $this->postJson('/api/academic-groups/distribute', array_replace($this->distributionInput(1, 2), $bad))->assertUnprocessable();
        }
        $this->postJson('/api/academic-groups/distribute', array_replace($this->distributionInput(1, 2), ['academic_level' => 'MISSING']))->assertNotFound();
        $this->programme(['code' => 'RIS', 'intake_code' => '202605', 'group_count' => 1]);
        $other = Programme::where('code', 'RIS')->sole()->cohorts()->sole();
        Student::create(['student_number' => 'S001', 'cohort_id' => $other->id]);
        $this->postJson('/api/academic-groups/distribute', $this->distributionInput(1, 20))->assertConflict();
        $this->assertSame(1, Student::count());
        $this->assertSame(0, AcademicGroup::whereHas('academicLevel.programme', fn ($q) => $q->where('code', 'RSD'))->count());
        DB::table('users')->where('email', 'admin@example.test')->update(['role' => 'student']);
        $this->postJson('/api/academic-groups/distribute', $this->distributionInput(1, 20))->assertForbidden();
        $this->withToken('invalid')->postJson('/api/academic-groups/distribute', $this->distributionInput(1, 20))->assertUnauthorized();
    }

    public function test_catalogues_and_term_preparation_are_separate_and_use_staff_numbers(): void
    {
        $course = ['code' => 'NEW101', 'name' => 'New course', 'faculty_code' => 'FOCS',
            'lecture_hours' => 2, 'tutorial_hours' => 1, 'practical_hours' => 2];
        $this->postJson('/api/course', $course)->assertCreated()->assertJsonPath('data.course.lecture_hours', 2);
        $this->assertSame(0, CourseOffering::count());
        $this->assertSame(0, DB::table('classes')->count());
        $this->postJson('/api/programme', [
            'code' => 'RSD',
            'name' => 'Software',
            'faculty_code' => 'FOCS',
            'academic_levels' => [
                ['year' => 1, 'semester' => 1, 'course_codes' => []],
                ['year' => 2, 'semester' => 3, 'course_codes' => ['NEW101']],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.programme.faculty.code', 'FOCS')
            ->assertJsonPath('data.programme.faculty.name', 'Computing')
            ->assertJsonCount(2, 'data.programme.academic_levels')
            ->assertJsonPath('data.programme.academic_levels.0.academic_level', 'RSD1S1')
            ->assertJsonPath('data.programme.academic_levels.0.courses', [])
            ->assertJsonPath('data.programme.academic_levels.1.academic_level', 'RSD2S3')
            ->assertJsonPath('data.programme.academic_levels.1.courses.0.code', 'NEW101')
            ->assertJsonPath('data.programme.academic_levels.1.courses.0.requirement_type', 'compulsory');
        $this->assertSame(0, AcademicGroup::count());
        $this->assertSame(0, DB::table('cohorts')->count());
        $this->getJson('/api/academic-level/RSD2S3/courses')->assertOk()->assertJsonPath('data.courses.0.code', 'NEW101');
        $groups = ['academic_level' => 'RSD2S3', 'term' => '202701', 'intake_code' => '202601', 'group_count' => 2];
        $first = $this->postJson('/api/term-setup/groups', $groups)->assertCreated()->json('data.academic_groups.0.id');
        $this->postJson('/api/term-setup/groups', $groups)->assertConflict();
        $this->postJson('/api/academic-groups/students', ['academic_group_id' => $first, 'student_numbers' => ['270001']])->assertOk();
        $this->postJson('/api/offerings', ['term' => '202701', 'code' => 'NEW101'])->assertUnprocessable();
        $this->postJson('/api/offerings', ['term' => '202701'])->assertCreated()
            ->assertJsonPath('data.created_count', 1)
            ->assertJsonCount(5, 'data.offerings.0.classes')
            ->assertJsonPath('data.offerings.0.staff_assigned', false)
            ->assertJsonPath('data.offerings.0.classes.0.tutor_number', null);
        $this->assertSame(0, DB::table('course_tutor')->count());
        $this->postJson('/api/offerings', ['term' => '202701'])->assertOk()->assertJsonPath('data.created_count', 0);
        $this->postJson('/api/timetables/generate', ['term_code' => '202701'])->assertUnprocessable();
        $this->getJson('/api/term-setup/current')->assertOk()->assertJsonPath('data.current_term', '202701');
        $this->getJson('/api/term-setup?term=202701&programme=RSD')->assertOk()->assertJsonCount(2, 'data.academic_groups')
            ->assertJsonCount(1, 'data.offerings');
        $this->postJson('/api/course/eligibility', ['course_code' => 'NEW101', 'tutor_numbers' => ['8787', '9001', '9002']])->assertOk();
        $this->getJson('/api/tutor/eligibility?tutor=9001')->assertOk()->assertJsonPath('data.tutors.0.eligible_courses.0.code', 'NEW101');
        $this->putJson('/api/tutor/eligibility', ['tutor_number' => '9001', 'eligible_courses' => []])->assertOk();
        $this->getJson('/api/course/eligibility?course=NEW101')->assertOk()->assertJsonCount(2, 'data.courses.0.eligible_tutors');
        $this->postJson('/api/tutor/eligibility', ['tutor_number' => '9001', 'eligible_courses' => ['NEW101']])->assertOk();
        $this->postJson('/api/course/assign', ['offering_code' => '202701-NEW101', 'lecturer' => '8787', 'tutors' => ['9001']])->assertOk()
            ->assertJsonPath('data.assignments.0.tutor_number', '8787');
        $section = CourseOffering::sole()->classes()->where('class_type', 'tutorial')->first();
        $this->postJson('/api/class/assign', ['class_id' => $section->id, 'tutor_number' => '9002'])->assertOk()
            ->assertJsonCount(2, 'data.updated_class_ids');
        $this->putJson('/api/course/NEW101/eligibility', ['tutor_numbers' => []])->assertConflict();
        $this->putJson('/api/tutor/eligibility', ['tutor_number' => '8787', 'eligible_courses' => []])->assertConflict();
        $originalClasses = DB::table('classes')->orderBy('id')->get()->toJson();
        $this->putJson('/api/course/NEW101', array_diff_key(array_replace($course, ['lecture_hours' => 3]), ['code' => true]))->assertOk();
        $this->putJson('/api/academic-level/RSD2S3/courses', ['course_codes' => []])->assertOk();
        $this->assertSame($originalClasses, DB::table('classes')->orderBy('id')->get()->toJson());
        $this->assertSame(1, CourseOffering::sole()->courseOfferingLevels()->count());
        $this->postJson('/api/offerings', ['term' => '202705'])->assertUnprocessable();
    }

    public function test_new_setup_validation_and_admin_scope(): void
    {
        $base = ['code' => 'A101', 'name' => 'Course', 'faculty_code' => 'FOCS', 'lecture_hours' => 2, 'tutorial_hours' => 1, 'practical_hours' => 0];
        foreach ([['lecture_hours' => 0.25], ['lecture_hours' => 5], ['lecture_hours' => 0, 'tutorial_hours' => 0],
            ['term' => '202701'], ['offering' => ['term' => '202701']]] as $bad) {
            $this->postJson('/api/course', array_replace($base, $bad))->assertUnprocessable();
        }
        $this->assertSame(0, Course::count());
        $this->postJson('/api/programme', ['code' => 'RSD', 'name' => 'Software', 'faculty_code' => 'FOCS'])->assertUnprocessable();
        $this->postJson('/api/programme', [
            'code' => 'RSD', 'name' => 'Software', 'faculty_code' => 'FOCS',
            'academic_levels' => [['year' => 1, 'semester' => 1], ['year' => 1, 'semester' => 1]],
        ])->assertUnprocessable();
        $this->postJson('/api/programme', [
            'code' => 'RSD', 'name' => 'Software', 'faculty_code' => 'FOCS',
            'academic_levels' => [['year' => 1, 'semester' => 1, 'course_codes' => ['A101', 'A101']]],
        ])->assertUnprocessable();
        $this->postJson('/api/programme', [
            'code' => 'RSD', 'name' => 'Software', 'faculty_code' => 'FOCS',
            'academic_levels' => [['year' => 1, 'semester' => 1, 'course_codes' => ['MISSING']]],
        ])->assertUnprocessable();
        $this->postJson('/api/programme', [
            'code' => 'RSD', 'name' => 'Software', 'faculty_code' => 'FOCS',
            'academic_levels' => [['year' => 1, 'semester' => 1]], 'group_count' => 3,
        ])->assertUnprocessable();
        $this->postJson('/api/programme', [
            'code' => 'RSD', 'name' => 'Software', 'faculty_code' => 'FOCS',
            'academic_levels' => [
                ['year' => 1, 'semester' => 1],
                ['year' => 3, 'semester' => 2],
            ],
        ])->assertCreated()->assertJsonPath('data.programme.academic_levels.1.academic_level', 'RSD3S2');
        $this->getJson('/api/academic-level/MISSING/courses')->assertNotFound();
        $this->putJson('/api/academic-level/RSD1S1/courses', ['course_codes' => ['MISSING']])->assertUnprocessable();
        $this->postJson('/api/term-setup/groups', ['academic_level' => 'RSD1S1', 'intake_code' => '202601', 'group_count' => 1])->assertUnprocessable();
        DB::table('users')->where('email', 'admin@example.test')->update(['role' => 'student']);
        foreach (['/api/programme', '/api/course', '/api/term-setup/groups', '/api/offerings', '/api/course/assign', '/api/course/eligibility', '/api/academic-groups/students'] as $url) {
            $this->postJson($url, [])->assertForbidden();
        }
        $this->putJson('/api/academic-level/RSD1S1/courses', ['course_codes' => []])->assertForbidden();
        $this->getJson('/api/term-setup?term=202701')->assertForbidden();
        $this->withToken('invalid')->getJson('/api/programme')->assertUnauthorized();
    }

    public function test_generation_rate_limit_has_its_own_bucket_and_preserves_six_request_limit(): void
    {
        for ($i = 0; $i < 8; $i++) $this->getJson('/api/course')->assertOk();
        for ($i = 0; $i < 6; $i++) $this->postJson('/api/timetables/generate', ['term_code' => 'MISSING'])->assertUnprocessable();
        $this->postJson('/api/timetables/generate', ['term_code' => 'MISSING'])->assertStatus(429);
        $this->getJson('/api/course')->assertOk();
    }

    public function test_tutor_creation_is_term_independent_and_provisions_a_pending_profile(): void
    {
        $this->postJson('/api/tutor', ['staff_number' => '9010', 'name' => 'New tutor', 'faculty_code' => 'FOCS'])->assertCreated()
            ->assertJsonPath('data.tutor.staff_number', '9010')->assertJsonPath('data.tutor.name', 'New tutor');
        $tutor = Tutor::where('staff_number', '9010')->sole();
        $this->assertSame('pending', $tutor->user->getRawOriginal('status'));
        $this->assertSame(0, $tutor->eligibleCourses()->count());
        $this->assertSame(0, CourseOffering::count());
        $this->postJson('/api/tutor', ['staff_number' => '9011', 'name' => 'Bad legacy request', 'faculty_code' => 'FOCS', 'term' => '202701'])->assertUnprocessable();
    }

    public function test_course_defaults_migration_preserves_existing_classes(): void
    {
        $groups = $this->programme(['group_count' => 2]);
        $this->createCourseWithStaff(['code' => 'LEGACY', 'name' => 'Legacy', 'faculty_code' => 'FOCS', 'offering' => $this->offering($groups['academic_groups'])])->assertCreated();
        $before = DB::table('classes')->orderBy('id')->get()->toJson();
        $migration = require database_path('migrations/2026_12_09_000002_add_course_default_hours.php');
        $migration->down();
        $migration->up();
        $course = Course::sole();
        $this->assertSame(2.0, $course->lecture_hours);
        $this->assertSame(1.0, $course->tutorial_hours);
        $this->assertSame(2.0, $course->practical_hours);
        $this->assertSame($before, DB::table('classes')->orderBy('id')->get()->toJson());
    }

    private function offering(array $groups): array
    {
        $levels = AcademicGroup::with('academicLevel.programme')->whereIn('id', array_column($groups, 'id'))->get()
            ->map(fn ($group) => $group->academicLevel->programme->code.$group->academicLevel->year_number.'S'.$group->academicLevel->semester_number)->unique()->values()->all();

        return ['term' => '202701', 'academic_level' => $levels,
            'lecture_hours' => 2, 'tutorial_hours' => 1, 'practical_hours' => 2,
            'lecturer' => '8787', 'tutors' => ['9001', '9002']];
    }

    public function test_complete_programme_course_staff_and_student_workflow(): void
    {
        $programme = $this->programme();
        $this->assertSame('202601', $programme['cohort']['intake_code']);
        $this->assertSame('RDS2S3', $programme['academic_level']);
        $this->assertCount(5, $programme['academic_groups']);
        $this->assertSame('RDS2S3G5', $programme['academic_groups'][4]['academic_group']);
        $payload = ['code' => 'DS101', 'name' => 'Data Science', 'faculty_code' => 'FOCS',
            'offering' => $this->offering($programme['academic_groups'])];
        $result = $this->createCourseWithStaff($payload)->assertCreated()
            ->assertJsonPath('data.offering.staff_assigned', false)->json('data');
        $this->assertCount(11, $result['offering']['classes']);
        $offering = CourseOffering::with(['course', 'classes.academicGroups'])->where('offering_code', '202701-DS101')->sole();
        $this->assertNull(app(CourseStaffAssignment::class)->readinessIssue($offering, $offering->classes));
        $lecture = $offering->classes->where('class_type', 'lecture')->sole();
        $this->assertCount(5, $lecture->academicGroups);
        $this->assertSame(120, $lecture->duration_minutes);
        $this->assertSame(1, $lecture->sessions_per_week);
        $sections = $offering->classes->whereIn('class_type', ['tutorial', 'practical']);
        foreach ($sections->groupBy(fn ($class) => $class->academicGroups->sole()->id) as $bundle) {
            $this->assertCount(2, $bundle);
            $this->assertCount(1, $bundle->pluck('tutor_id')->unique());
        }
        $loads = $sections->where('class_type', 'tutorial')->countBy('tutor_id')->values()->sort()->values()->all();
        $this->assertSame([2, 3], $loads);
        $this->assertSame(3, $offering->course->eligibletutors()->count());
        $students = ['academic_group_id' => $programme['academic_groups'][0]['id'], 'student_numbers' => ['270001', '270002']];
        $this->postJson('/api/academic-groups/students', $students)->assertOk()->assertJsonPath('data.added_count', 2)->assertJsonPath('data.total_students', 2);
        $this->postJson('/api/academic-groups/students', $students)->assertOk()->assertJsonPath('data.added_count', 0)->assertJsonPath('data.total_students', 2);
        $this->assertSame(2, Student::count());
        $this->getJson('/api/course')->assertOk()
            ->assertJsonPath('data.courses.0.total_students', 2)
            ->assertJsonPath('data.courses.0.lecturer', 'Tutor 8787');
        $this->getJson('/api/course?term=202701')->assertOk()
            ->assertJsonPath('data.courses.0.total_students', 2)
            ->assertJsonPath('data.courses.0.lecturer', 'Tutor 8787');
        $this->getJson('/api/course/tutor?code=DS101&term=202701')->assertOk()->assertJsonPath('data.offerings.0.lecturers.0.tutor_number', '8787');
    }

    public function test_student_enrolment_prevents_other_groups_and_other_intakes_atomically(): void
    {
        $first = $this->programme();
        $second = $this->programme(['code' => 'RSE', 'name' => 'Second']);
        $this->postJson('/api/academic-groups/students', ['academic_group_id' => $first['academic_groups'][0]['id'],
            'student_numbers' => ['270001']])->assertOk();
        $this->postJson('/api/academic-groups/students', ['academic_group_id' => $first['academic_groups'][1]['id'],
            'student_numbers' => ['NEW', '270001']])->assertConflict();
        $this->assertFalse(Student::where('student_number', 'NEW')->exists());
        $this->postJson('/api/academic-groups/students', ['academic_group_id' => $second['academic_groups'][0]['id'],
            'student_numbers' => ['NEW', '270001']])->assertUnprocessable();
        $this->assertSame(1, DB::table('student_group')->count());
    }

    public function test_scheduled_groups_cannot_silently_change_enrolment_or_course_load(): void
    {
        $programme = $this->programme();
        $config = $this->offering($programme['academic_groups']);
        $this->createCourseWithStaff(['code' => 'SCHEDULED', 'name' => 'Scheduled', 'faculty_code' => 'FOCS', 'offering' => $config])->assertCreated();
        $students = ['academic_group_id' => $programme['academic_groups'][0]['id'], 'student_numbers' => ['270001']];
        $this->postJson('/api/academic-groups/students', $students)->assertOk();
        $offering = CourseOffering::with('classes')->sole();
        $timetable = DB::table('timetables')->insertGetId(['academic_term_id' => $offering->academic_term_id, 'version' => 1, 'status' => 'draft']);
        $venue = DB::table('venues')->insertGetId(['faculty_id' => Faculty::first()->id, 'code' => 'HALL', 'venue_type' => 'hall', 'capacity' => 100, 'access_type' => 'all']);
        DB::table('timetable_slots')->insert(['timetable_id' => $timetable,
            'class_id' => $offering->classes->where('class_type', 'lecture')->sole()->id, 'venue_id' => $venue,
            'day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '10:00', 'is_locked' => false]);
        $this->postJson('/api/academic-groups/students', $students)->assertOk()->assertJsonPath('data.added_count', 0);
        $this->postJson('/api/academic-groups/students', array_replace($students, ['student_numbers' => ['NEW']]))->assertConflict();
        $this->assertFalse(Student::where('student_number', 'NEW')->exists());
        $this->createCourseWithStaff(['code' => 'NEWCOURSE', 'name' => 'New', 'faculty_code' => 'FOCS', 'offering' => $config])->assertConflict();
        $this->assertTrue(Course::where('code', 'NEWCOURSE')->exists());
    }

    public function test_disabled_components_and_half_hour_durations(): void
    {
        $programme = $this->programme(['group_count' => 1]);
        $config = array_replace($this->offering($programme['academic_groups']), [
            'lecture_hours' => 0, 'tutorial_hours' => 0, 'practical_hours' => 1.5, 'lecturer' => null, 'tutors' => ['9001'],
        ]);
        $this->createCourseWithStaff(['code' => 'LABONLY', 'name' => 'Lab', 'faculty_code' => 'FOCS', 'offering' => $config])
            ->assertCreated()->assertJsonCount(1, 'data.offering.classes')
            ->assertJsonPath('data.offering.classes.0.class_type', 'practical')
            ->assertJsonPath('data.offering.classes.0.hours', 1.5);
        $this->assertSame(90, CourseOffering::first()->classes()->sole()->duration_minutes);
    }

    public function test_programme_list_returns_faculty_and_student_and_group_counts(): void
    {
        $programme = $this->programme(['group_count' => 2]);
        $this->createCourseWithStaff(['code' => 'DS101', 'name' => 'Data Science', 'faculty_code' => 'FOCS',
            'offering' => $this->offering($programme['academic_groups'])])->assertCreated();
        $this->postJson('/api/academic-groups/students', ['academic_group_id' => $programme['academic_groups'][0]['id'],
            'student_numbers' => ['270001', '270002']])->assertOk();
        // The same level can have another intake in a different teaching term.
        $model = Programme::where('code', 'RDS')->sole();
        $cohort = $model->cohorts()->create(['intake_code' => '202602']);
        AcademicGroup::create(['cohort_id' => $cohort->id, 'academic_level_id' => $model->academicLevels()->where('year_number', 2)->where('semester_number', 3)->sole()->id,
            'academic_term_id' => AcademicTerm::where('code', '202705')->sole()->id, 'group_number' => 1]);
        Faculty::create(['code' => 'FOET', 'name' => 'Engineering']);
        $this->programme(['code' => 'REE', 'name' => 'Engineering', 'faculty_code' => 'FOET']);

        $this->getJson('/api/programme')->assertOk()->assertJsonCount(2, 'data.programmes');
        $response = $this->getJson('/api/programme?faculty=FOCS')->assertOk()
            ->assertJsonCount(1, 'data.programmes')
            ->assertJsonPath('status', 200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Programmes retrieved successfully.');
        $this->assertSame([[
            'id' => $model->id,
            'code' => 'RDS',
            'name' => 'Degree in Data Science',
            'faculty' => [
                'code' => 'FOCS',
                'name' => 'Computing',
            ],
            'total_students' => 2,
            'total_groups' => 3,
        ]], $response->json('data.programmes'));
        $this->assertStringNotContainsString('student_number', $response->getContent());
        $this->assertStringNotContainsString('created_at', $response->getContent());

        $detail = $this->getJson('/api/programme/rds')->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Programme retrieved successfully.')
            ->assertJsonPath('data.programme.id', $model->id)
            ->assertJsonPath('data.programme.code', 'RDS')
            ->assertJsonPath('data.programme.name', 'Degree in Data Science')
            ->assertJsonPath('data.programme.faculty.code', 'FOCS')
            ->assertJsonPath('data.programme.total_students', 2)
            ->assertJsonPath('data.programme.total_groups', 3)
            ->assertJsonCount(2, 'data.programme.cohorts')
            ->assertJsonPath('data.programme.cohorts.0.total_students', 2)
            ->assertJsonPath('data.programme.cohorts.1.total_students', 0)
            ->assertJsonPath('data.programme.academic_levels.5.academic_level', 'RDS2S3')
            ->assertJsonPath('data.programme.academic_levels.5.year', 2)
            ->assertJsonPath('data.programme.academic_levels.5.semester', 3)
            ->assertJsonPath('data.programme.academic_levels.5.courses.0.code', 'DS101')
            ->assertJsonPath('data.programme.academic_levels.5.courses.0.requirement_type', 'compulsory')
            ->assertJsonCount(3, 'data.programme.academic_levels.5.academic_groups')
            ->assertJsonPath('data.programme.academic_levels.5.academic_groups.0.total_students', 2)
            ->assertJsonPath('data.programme.academic_levels.5.academic_groups.1.total_students', 0)
            ->assertJsonPath('data.programme.academic_levels.5.academic_groups.2.intake_code', '202602')
            ->assertJsonPath('data.programme.academic_levels.5.academic_groups.2.term', '202705')
            ->assertJsonPath('data.programme.academic_levels.5.academic_groups.0.start_date', '2027-01-18')
            ->assertJsonPath('data.programme.academic_levels.5.course_offerings.0.offering_code', '202701-DS101');
        $this->assertStringNotContainsString('student_number', $detail->getContent());
        $this->assertStringNotContainsString('created_at', $detail->getContent());
        $this->getJson('/api/programme/MISSING')->assertNotFound();
    }

    public function test_level_code_course_creation_shares_lecture_and_distributes_across_all_three_tutors(): void
    {
        $first = $this->programme(['code' => 'RSD']);
        $this->programme(['code' => 'RIS', 'name' => 'Security']);
        // The same level also has groups in another term, which must stay outside this offering.
        $this->postJson('/api/term-setup/groups', ['academic_level' => 'RSD2S3',
            'term' => '202705', 'intake_code' => '202601', 'group_count' => 2])->assertCreated();
        $payload = ['code' => 'BMDS1003', 'name' => 'Data Science', 'faculty_code' => 'FOCS', 'offering' => [
            'term' => '202701', 'academic_level' => ['RSD2S3', 'RIS2S3'],
            'lecture_hours' => 2, 'tutorial_hours' => 1, 'practical_hours' => 2,
            'lecturer' => '8787', 'tutors' => ['8787', '9001', '9002'],
        ]];
        $this->createCourseWithStaff($payload)->assertCreated()
            ->assertJsonPath('data.offering.staff_assigned', false)
            ->assertJsonPath('data.offering.academic_level', ['RIS2S3', 'RSD2S3'])
            ->assertJsonCount(21, 'data.offering.classes');
        $offering = CourseOffering::with(['classes.academicGroups', 'course'])->sole();
        $this->assertNull(app(CourseStaffAssignment::class)->readinessIssue($offering, $offering->classes));
        $this->assertCount(10, $offering->classes->where('class_type', 'lecture')->sole()->academicGroups);
        $sections = $offering->classes->whereIn('class_type', ['tutorial', 'practical']);
        $loads = $sections->where('class_type', 'tutorial')->countBy('tutor_id')->values()->sort()->values()->all();
        $this->assertSame([3, 3, 4], $loads);
        foreach ($sections->groupBy(fn ($class) => $class->academicGroups->sole()->id) as $bundle) {
            $this->assertCount(2, $bundle);
            $this->assertCount(1, $bundle->pluck('tutor_id')->unique());
            $this->assertSame(AcademicTerm::where('code', '202701')->sole()->id, $bundle->first()->academicGroups->sole()->academic_term_id);
        }
        $this->assertSame(2, $offering->course->academicLevelCourses()->count());
        $this->assertSame(3, $offering->course->eligibletutors()->count());
    }

    public function test_generation_pipeline_preserves_and_revalidates_a_locked_slot(): void
    {
        $programme = $this->programme(['group_count' => 2]);
        $this->createCourseWithStaff(['code' => 'GEN101', 'name' => 'Generator', 'faculty_code' => 'FOCS',
            'offering' => $this->offering($programme['academic_groups'])])->assertCreated();
        foreach (['hall', 'classroom', 'lab'] as $type) {
            DB::table('venues')->insert(['faculty_id' => Faculty::first()->id, 'code' => strtoupper($type),
                'venue_type' => $type, 'capacity' => 100, 'access_type' => 'all']);
        }
        $request = ['term_code' => '202701', 'academic_level' => 'RDS2S3'];
        $first = $this->postJson('/api/timetables/generate', $request)->assertCreated()
            ->assertJsonPath('data.scheduled_sessions', 5)->json('data');
        $slot = DB::table('timetable_slots')->where('timetable_id', $first['draft_id'])->first();
        $this->postJson('/api/timetable-slots/lock', ['slot_id' => $slot->id])->assertOk();
        // This test verifies scheduling, independently of the existing nested throttle counters.
        \Illuminate\Support\Facades\Cache::store('array')->flush();
        $next = $this->postJson('/api/timetables/generate', $request)->assertCreated()->json('data');
        $kept = DB::table('timetable_slots')->where('timetable_id', $next['draft_id'])->where('class_id', $slot->class_id)->sole();
        $this->assertSame($slot->start_time, $kept->start_time);
        $this->assertSame($slot->end_time, $kept->end_time);
        $this->assertSame($slot->day_of_week, $kept->day_of_week);
        $this->assertSame($slot->venue_id, $kept->venue_id);
        $this->assertTrue((bool) $kept->is_locked);
        DB::table('venues')->where('id', $kept->venue_id)->update(['access_type' => 'faculty_only']);
        $this->postJson('/api/timetables/generate', $request)->assertUnprocessable();
        $this->assertSame(2, DB::table('timetables')->count());
    }

    public function test_manual_course_offering_creates_levels_classes_and_class_groups_for_generation(): void
    {
        $this->postJson('/api/course', [
            'code' => 'BMCS2053', 'name' => 'OOAD', 'faculty_code' => 'FOCS',
            'lecture_hours' => 2, 'tutorial_hours' => 1, 'practical_hours' => 2,
        ])->assertCreated();
        $this->postJson('/api/course', [
            'code' => 'BMCS2063', 'name' => 'DSA', 'faculty_code' => 'FOCS',
            'lecture_hours' => 2, 'tutorial_hours' => 1, 'practical_hours' => 0,
        ])->assertCreated();

        $this->programme(['code' => 'RSD', 'name' => 'Software', 'year' => 3, 'semester' => 2, 'group_count' => 2,
            'academic_levels' => [['year' => 3, 'semester' => 2, 'course_codes' => ['BMCS2053', 'BMCS2063']]]]);
        $this->programme(['code' => 'RIS', 'name' => 'Security', 'year' => 3, 'semester' => 2, 'group_count' => 1,
            'academic_levels' => [['year' => 3, 'semester' => 2, 'course_codes' => ['BMCS2053']]]]);

        $this->postJson('/api/course/eligibility', ['course_code' => 'BMCS2053', 'tutor_numbers' => ['8787', '9001', '9002']])->assertOk();
        $this->postJson('/api/course/eligibility', ['course_code' => 'BMCS2063', 'tutor_numbers' => ['8787', '9001']])->assertOk();

        foreach (['hall', 'classroom', 'lab'] as $type) {
            DB::table('venues')->insert(['faculty_id' => Faculty::first()->id, 'code' => strtoupper($type),
                'venue_type' => $type, 'capacity' => 100, 'access_type' => 'all']);
        }

        // Without course offerings, generation refuses cleanly.
        $this->postJson('/api/timetables/generate', ['term_code' => '202701', 'academic_level' => 'RSD3S2'])->assertUnprocessable();

        $this->postJson('/api/offerings', ['term' => '202701'])
            ->assertCreated()
            ->assertJsonPath('data.term', '202701')
            ->assertJsonPath('data.created_count', 2)
            ->assertJsonCount(2, 'data.offerings');

        $shared = CourseOffering::with(['academicLevels', 'classes.academicGroups'])->where('offering_code', '202701-BMCS2053')->sole();
        $this->assertCount(2, $shared->academicLevels);
        $this->assertNotNull($shared->staff_assigned_at);
        $this->assertSame([
            'BMCS2053-L01',
            'BMCS2053-P-RIS3S2G1',
            'BMCS2053-P-RSD3S2G1',
            'BMCS2053-P-RSD3S2G2',
            'BMCS2053-T-RIS3S2G1',
            'BMCS2053-T-RSD3S2G1',
            'BMCS2053-T-RSD3S2G2',
        ], $shared->classes->pluck('class_code')->sort()->values()->all());
        $this->assertCount(3, $shared->classes->where('class_type', 'lecture')->sole()->academicGroups);

        $single = CourseOffering::with('classes.academicGroups')->where('offering_code', '202701-BMCS2063')->sole();
        $this->assertNotNull($single->staff_assigned_at);
        $this->assertSame(['BMCS2063-L01', 'BMCS2063-T-RSD3S2G1', 'BMCS2063-T-RSD3S2G2'],
            $single->classes->pluck('class_code')->sort()->values()->all());
        $this->assertSame(13, DB::table('class_groups')->count());

        $this->postJson('/api/timetables/generate', ['term_code' => '202701', 'academic_level' => 'RSD3S2'])
            ->assertCreated()
            ->assertJsonPath('data.scheduled_sessions', 8);
    }

    public function test_generation_does_not_persist_a_partial_draft_when_no_venue_fits(): void
    {
        $programme = $this->programme(['group_count' => 2]);
        $this->createCourseWithStaff(['code' => 'GEN101', 'name' => 'Generator', 'faculty_code' => 'FOCS',
            'offering' => $this->offering($programme['academic_groups'])])->assertCreated();
        $this->postJson('/api/timetables/generate', ['term_code' => '202701', 'academic_level' => 'RDS2S3'])->assertConflict();
        $this->assertSame(0, DB::table('timetables')->count());
        $this->assertSame(0, DB::table('timetable_slots')->count());
    }

    public function test_replacement_service_uses_direct_validators_and_preserves_dated_checks(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-18 09:00:00'));
        $programme = $this->programme(['group_count' => 2]);
        $this->createCourseWithStaff(['code' => 'REPLACE101', 'name' => 'Replacement', 'faculty_code' => 'FOCS',
            'offering' => $this->offering($programme['academic_groups'])])->assertCreated();
        // This focused schema otherwise loads only core timetable tables.
        Schema::create('academic_holidays', function ($table) {
            $table->id(); $table->unsignedBigInteger('academic_term_id'); $table->date('date');
        });
        $class = \App\Models\TeachingClass::with(['academicGroups.students', 'courseOffering.academicLevels',
            'tutor.tutorAvailabilities'])->where('class_type', 'lecture')->sole();
        $term = AcademicTerm::where('code', '202701')->sole();
        $venueId = DB::table('venues')->insertGetId(['faculty_id' => Faculty::first()->id, 'code' => 'REPLACEMENT-HALL',
            'venue_type' => 'hall', 'capacity' => 100, 'access_type' => 'all']);
        $venue = \App\Models\Venue::findOrFail($venueId);
        $timetable = (new \App\Models\Timetable())->setRelation('academicTerm', $term);
        $slot = (new \App\Models\TimetableSlot())->forceFill(['venue_id' => $venueId])
            ->setRelation('class', $class)->setRelation('timetable', $timetable);
        $original = (new \App\Models\ClassSession())->forceFill(['starts_at' => '2027-01-18 08:00:00', 'ends_at' => '2027-01-18 10:00:00'])
            ->setRelation('timetableSlot', $slot);
        $start = \Carbon\CarbonImmutable::parse('2027-01-19 10:00:00');
        $service = app(\App\Services\ReplacementConflictService::class);
        $this->assertInstanceOf(\App\Services\ClassReplacementService::class, app(\App\Services\ClassReplacementService::class));
        $this->assertNull($service->issue($original, $venue, $start, collect()));
        $venue->venue_type = 'lab';
        $this->assertStringContainsString('Venue type', $service->issue($original, $venue, $start, collect()));
        $venue->venue_type = 'hall';
        $booking = (new \App\Models\ClassSession())->forceFill(['starts_at' => '2027-01-19 10:30:00', 'ends_at' => '2027-01-19 11:30:00'])
            ->setRelation('timetableSlot', $slot);
        $this->assertStringContainsString('already has a class', $service->issue($original, $venue, $start, collect([$booking])));
        $holidayId = DB::table('academic_holidays')->insertGetId(['academic_term_id' => $term->id, 'date' => '2027-01-19']);
        $this->assertStringContainsString('holiday', $service->issue($original, $venue, $start, collect()));
        DB::table('academic_holidays')->where('id', $holidayId)->delete();
        $closureId = DB::table('venue_unavailabilities')->insertGetId(['venue_id' => $venueId,
            'starts_at' => '2027-01-19 09:00:00', 'ends_at' => '2027-01-19 11:00:00', 'reason' => 'Maintenance']);
        $this->assertStringContainsString('venue is closed', $service->issue($original, $venue, $start, collect()));
        DB::table('venue_unavailabilities')->where('id', $closureId)->delete();
        $this->assertNull($service->issue($original, $venue, $start, collect()));
        $this->travelBack();
    }

    public function test_jk_auth_accepts_admin_jwt_and_rejects_legacy_roles_and_suspended_users(): void
    {
        $secret = str_repeat('ab', 32);
        config(['services.api_jwt_secret' => $secret]);
        $user = DB::table('users')->where('email', 'admin@example.test')->first();
        $jwt = \Firebase\JWT\JWT::encode(['iss' => config('app.url'), 'aud' => 'attendchain-api',
            'sub' => (string) $user->id, 'exp' => time() + 3600, 'role' => 'admin'], hex2bin($secret), 'HS256');
        $this->withToken($jwt)->getJson('/api/academic-groups')->assertOk();
        // A signed role hint is not authoritative after the user's database role changes.
        DB::table('users')->where('id', $user->id)->update(['role' => 'student']);
        $this->getJson('/api/academic-groups')->assertForbidden();
        $this->withToken($this->token)->getJson('/api/programme')->assertOk();
        DB::table('users')->where('id', $user->id)->update(['role' => 'faculty_admin']);
        $this->getJson('/api/academic-groups')->assertUnauthorized();
        DB::table('users')->where('id', $user->id)->update(['role' => 'admin', 'status' => 'suspended']);
        $this->getJson('/api/academic-groups')->assertUnauthorized();
        DB::table('users')->where('id', $user->id)->update(['status' => 'active']);
        $this->getJson('/api/academic-groups')->assertOk();
    }

    public function test_programme_list_validation_empty_data_and_authenticated_catalog_access(): void
    {
        $this->getJson('/api/programme')->assertOk()->assertJsonPath('data.programmes', []);
        $faculty = Faculty::create(['code' => 'EMPTY', 'name' => 'Empty']);
        $this->getJson('/api/programme?faculty=EMPTY')->assertOk()->assertJsonPath('data.programmes', []);
        $bare = Programme::create(['code' => 'BARE', 'name' => 'No academic structure yet', 'faculty_id' => $faculty->id]);
        $bareResponse = $this->getJson('/api/programme?faculty=EMPTY')->assertOk();
        $this->assertSame([[
            'id' => $bare->id,
            'code' => 'BARE',
            'name' => 'No academic structure yet',
            'faculty' => [
                'code' => 'EMPTY',
                'name' => 'Empty',
            ],
            'total_students' => 0,
            'total_groups' => 0,
        ]], $bareResponse->json('data.programmes'));
        foreach (['MISSING', '', '%5B%5D'] as $invalid) {
            $this->getJson('/api/programme?faculty='.$invalid)->assertUnprocessable();
        }
        DB::table('users')->where('email', 'admin@example.test')->update(['role' => 'student']);
        $this->getJson('/api/programme')->assertOk();
        $this->withToken('invalid')->getJson('/api/programme')->assertUnauthorized();
    }

    /** Use the existing active token with a tutor role and its own linked teaching profile. */
    private function availabilityTutor(): Tutor
    {
        $id = DB::table('users')->where('email', 'admin@example.test')->value('id');
        DB::table('users')->where('id', $id)->update(['role' => 'tutor']);
        $tutor = Tutor::where('staff_number', '8787')->sole();
        $tutor->update(['user_id' => $id]);
        return $tutor;
    }

    public function test_tutor_availability_defaults_replaces_sorts_and_clears_only_own_windows(): void
    {
        $tutor = $this->availabilityTutor();
        $other = Tutor::where('staff_number', '9001')->sole();
        $other->tutorAvailabilities()->create(['day_of_week' => 5, 'start_time' => '08:00', 'end_time' => '18:00']);
        $this->getJson('/api/tutor/availability')->assertOk()
            ->assertJsonPath('data.availability_mode', 'default')->assertJsonPath('data.availability', []);
        $windows = [
            ['day_of_week' => 3, 'start_time' => '09:00', 'end_time' => '17:00'],
            ['day_of_week' => 1, 'start_time' => '14:00', 'end_time' => '17:00'],
            ['day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '12:00'],
        ];
        $this->putJson('/api/tutor/availability', ['availability' => $windows])->assertOk()
            ->assertJsonPath('data.tutor_number', '8787')->assertJsonPath('data.availability_mode', 'custom')
            ->assertJsonCount(3, 'data.availability')->assertJsonPath('data.availability.0.start_time', '09:00');
        $this->getJson('/api/tutor/availability')->assertOk()->assertJsonPath('data.availability.2.day_of_week', 3);
        $this->putJson('/api/tutor/availability', ['availability' => [$windows[0]]])->assertOk()
            ->assertJsonCount(1, 'data.availability');
        $this->assertSame(1, $tutor->tutorAvailabilities()->count());
        $this->putJson('/api/tutor/availability', ['availability' => []])->assertOk()
            ->assertJsonPath('data.availability_mode', 'default')->assertJsonPath('data.availability', []);
        $this->assertSame(0, $tutor->tutorAvailabilities()->count());
        $this->assertSame(1, $other->tutorAvailabilities()->count());
    }

    public function test_tutor_availability_rejects_invalid_or_overlapping_windows_without_deleting_data(): void
    {
        $tutor = $this->availabilityTutor();
        $valid = ['day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '12:00'];
        $tutor->tutorAvailabilities()->create($valid);
        foreach ([[], ['availability' => null], ['availability' => ['mon' => $valid]],
            ['availability' => [array_replace($valid, ['day_of_week' => 8])]],
            ['availability' => [array_replace($valid, ['start_time' => '9am'])]],
            ['availability' => [array_replace($valid, ['end_time' => '09:00'])]],
            ['availability' => [array_replace($valid, ['end_time' => '08:00'])]],
            ['availability' => [$valid, array_replace($valid, ['start_time' => '11:00'])]],
            ['availability' => [$valid, $valid]],
            ['availability' => [$valid], 'tutor_id' => Tutor::where('staff_number', '9001')->sole()->id],
            ['availability' => [array_merge($valid, ['tutor_id' => 99])]],
            ['availability' => array_fill(0, 101, $valid)],
        ] as $input) {
            $this->putJson('/api/tutor/availability', $input)->assertUnprocessable();
            $this->assertSame(1, $tutor->tutorAvailabilities()->count());
            $this->assertSame('09:00', substr($tutor->tutorAvailabilities()->sole()->start_time, 0, 5));
        }
        // Touching windows do not overlap; matching times on different days are also valid.
        $this->putJson('/api/tutor/availability', ['availability' => [$valid,
            array_replace($valid, ['start_time' => '12:00', 'end_time' => '14:00']),
            array_replace($valid, ['day_of_week' => 2]),
        ]])->assertOk()->assertJsonCount(3, 'data.availability');
    }

    public function test_tutor_availability_requires_authentication_tutor_role_and_profile(): void
    {
        foreach (['admin', 'student', 'parent'] as $role) {
            DB::table('users')->where('email', 'admin@example.test')->update(['role' => $role]);
            $this->getJson('/api/tutor/availability')->assertForbidden();
            $this->putJson('/api/tutor/availability', ['availability' => []])->assertForbidden();
        }
        DB::table('users')->where('email', 'admin@example.test')->update(['role' => 'tutor']);
        $this->getJson('/api/tutor/availability')->assertForbidden()
            ->assertJsonPath('message', 'Your account does not have a tutor profile.');
        $this->putJson('/api/tutor/availability', ['availability' => []])->assertForbidden();
        $this->withToken('invalid')->getJson('/api/tutor/availability')->assertUnauthorized();
        $this->putJson('/api/tutor/availability', ['availability' => []])->assertUnauthorized();
    }

    public function test_tutor_availability_saved_windows_drive_the_existing_generator_constraint(): void
    {
        $tutor = $this->availabilityTutor();
        $this->putJson('/api/tutor/availability', ['availability' => [
            ['day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '12:00'],
        ]])->assertOk();
        $class = (new \App\Models\TeachingClass())->forceFill(['duration_minutes' => 120]);
        $class->setRelation('tutor', $tutor->fresh('tutorAvailabilities'));
        $rule = new \App\Services\Timetable\Constraints\TutorValidation();
        $this->assertNull($rule->validateTime($class, 1, 540));
        $this->assertNotNull($rule->validateTime($class, 1, 660));
        $this->assertNotNull($rule->validateTime($class, 2, 540));
        $this->putJson('/api/tutor/availability', ['availability' => []])->assertOk();
        $class->setRelation('tutor', $tutor->fresh('tutorAvailabilities'));
        $this->assertNull($rule->validateTime($class, 2, 540));
    }

}
