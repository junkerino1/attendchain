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
        $this->postJson('/api/course', ['code' => 'CAL101', 'name' => 'Calendar course', 'faculty_code' => 'FOCS',
            'offering' => $this->offering($programme['academic_groups'])])->assertCreated();
        $this->postJson('/api/programme/students', ['academic_group_id' => $programme['academic_groups'][0]['id'],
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

    /** Create one programme with five groups for the tests' offering/enrolment requests. */
    private function programme(array $changes = []): array
    {
        $input = array_replace([
            'code' => 'RDS', 'name' => 'Degree in Data Science', 'faculty_code' => 'FOCS',
            'intake_code' => '202601', 'year' => 2, 'semester' => 3, 'term' => '202701', 'group_count' => 5,
        ], $changes);
        $this->postJson('/api/programme', array_intersect_key($input, array_flip(['code', 'name', 'faculty_code'])))->assertCreated();

        return $this->postJson('/api/programme/'.$input['code'].'/academic-level',
            array_diff_key($input, array_flip(['code', 'name', 'faculty_code'])))->assertCreated()->json('data');
    }

    /** A weekly two-hour lecture and group-specific one-hour tutorial/two-hour practical. */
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
        $result = $this->postJson('/api/course', $payload)->assertCreated()
            ->assertJsonPath('data.offering.staff_assigned', true)->json('data');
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
        $this->postJson('/api/programme/students', $students)->assertOk()->assertJsonPath('data.added_count', 2)->assertJsonPath('data.total_students', 2);
        $this->postJson('/api/programme/students', $students)->assertOk()->assertJsonPath('data.added_count', 0)->assertJsonPath('data.total_students', 2);
        $this->assertSame(2, Student::count());
        $this->getJson('/api/course?term=202701')->assertOk()->assertJsonPath('data.courses.0.total_students', 2);
        $this->getJson('/api/course/tutor?code=DS101&term=202701')->assertOk()->assertJsonPath('data.offerings.0.lecturers.0.tutor_number', '8787');
    }

    public function test_invalid_course_setup_rolls_back_course_eligibility_and_classes(): void
    {
        $programme = $this->programme();
        $offering = $this->offering($programme['academic_groups']);
        foreach ([['lecture_hours' => 0.25], ['lecture_hours' => 5], ['lecturer' => null], ['tutors' => []],
            ['term' => '202705'], ['lecture_hours' => 0, 'tutorial_hours' => 0, 'practical_hours' => 0]] as $invalid) {
            $this->postJson('/api/course', ['code' => 'INVALID', 'name' => 'Invalid', 'faculty_code' => 'FOCS',
                'offering' => array_replace($offering, $invalid)])->assertUnprocessable();
            $this->assertFalse(Course::where('code', 'INVALID')->exists());
            $this->assertSame(0, DB::table('classes')->count());
            $this->assertSame(0, DB::table('course_tutor')->count());
        }
    }

    public function test_existing_courses_require_eligibility_and_support_cross_level_lectures(): void
    {
        $course = Course::create(['code' => 'EXISTING', 'name' => 'Existing', 'faculty_id' => Faculty::first()->id]);
        $first = $this->programme(['course_codes' => ['EXISTING']]);
        $second = $this->programme(['code' => 'RSE', 'name' => 'Second', 'group_count' => 1, 'year' => 1]);
        $this->assertSame(['EXISTING'], $first['compulsory_courses']);
        $payload = ['code' => 'EXISTING'] + $this->offering([...$first['academic_groups'], ...$second['academic_groups']]);
        $this->postJson('/api/course/offering', $payload)->assertUnprocessable();
        $this->assertSame(0, CourseOffering::count());
        $this->assertSame(0, DB::table('course_offering_levels')->count());
        $course->eligibletutors()->attach(Tutor::pluck('id'));
        $this->postJson('/api/course/offering', $payload)->assertCreated();
        $offering = CourseOffering::with('classes.academicGroups')->sole();
        $this->assertCount(6, $offering->classes->where('class_type', 'lecture')->sole()->academicGroups);
        $this->assertSame(2, $offering->courseOfferingLevels()->count());
        $this->postJson('/api/course/offering', $payload)->assertConflict();
        $this->assertSame(1, CourseOffering::count());
    }

    public function test_student_enrolment_prevents_other_groups_and_other_intakes_atomically(): void
    {
        $first = $this->programme();
        $second = $this->programme(['code' => 'RSE', 'name' => 'Second']);
        $this->postJson('/api/programme/students', ['academic_group_id' => $first['academic_groups'][0]['id'],
            'student_numbers' => ['270001']])->assertOk();
        $this->postJson('/api/programme/students', ['academic_group_id' => $first['academic_groups'][1]['id'],
            'student_numbers' => ['NEW', '270001']])->assertConflict();
        $this->assertFalse(Student::where('student_number', 'NEW')->exists());
        $this->postJson('/api/programme/students', ['academic_group_id' => $second['academic_groups'][0]['id'],
            'student_numbers' => ['NEW', '270001']])->assertUnprocessable();
        $this->assertSame(1, DB::table('student_group')->count());
    }

    public function test_course_requires_offering_and_admin_permissions_are_preserved(): void
    {
        $this->postJson('/api/course', ['code' => 'CATALOG', 'name' => 'Catalog only', 'faculty_code' => 'FOCS'])
            ->assertUnprocessable()->assertJsonValidationErrors('offering', 'data.errors');
        $this->assertFalse(Course::where('code', 'CATALOG')->exists());
        Course::create(['code' => 'CATALOG', 'name' => 'Existing', 'faculty_id' => Faculty::first()->id]);
        $this->postJson('/api/programme', ['code' => 'BAD'])->assertUnprocessable();
        $this->postJson('/api/course/offering', ['code' => 'CATALOG'])->assertUnprocessable();
        $this->postJson('/api/programme/students', ['student_numbers' => []])->assertUnprocessable();
        DB::table('users')->where('email', 'admin@example.test')->update(['role' => 'student']);
        foreach (['/api/programme', '/api/course', '/api/course/offering', '/api/programme/students'] as $url) {
            $this->postJson($url, [])->assertForbidden();
        }
        $this->withToken('invalid')->postJson('/api/programme', [])->assertUnauthorized();
    }

    public function test_scheduled_groups_cannot_silently_change_enrolment_or_course_load(): void
    {
        $programme = $this->programme();
        $config = $this->offering($programme['academic_groups']);
        $this->postJson('/api/course', ['code' => 'SCHEDULED', 'name' => 'Scheduled', 'faculty_code' => 'FOCS', 'offering' => $config])->assertCreated();
        $students = ['academic_group_id' => $programme['academic_groups'][0]['id'], 'student_numbers' => ['270001']];
        $this->postJson('/api/programme/students', $students)->assertOk();
        $offering = CourseOffering::with('classes')->sole();
        $timetable = DB::table('timetables')->insertGetId(['academic_term_id' => $offering->academic_term_id, 'version' => 1, 'status' => 'draft']);
        $venue = DB::table('venues')->insertGetId(['faculty_id' => Faculty::first()->id, 'code' => 'HALL', 'venue_type' => 'hall', 'capacity' => 100, 'access_type' => 'all']);
        DB::table('timetable_slots')->insert(['timetable_id' => $timetable,
            'class_id' => $offering->classes->where('class_type', 'lecture')->sole()->id, 'venue_id' => $venue,
            'day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '10:00', 'is_locked' => false]);
        $this->postJson('/api/programme/students', $students)->assertOk()->assertJsonPath('data.added_count', 0);
        $this->postJson('/api/programme/students', array_replace($students, ['student_numbers' => ['NEW']]))->assertConflict();
        $this->assertFalse(Student::where('student_number', 'NEW')->exists());
        $this->postJson('/api/course', ['code' => 'NEWCOURSE', 'name' => 'New', 'faculty_code' => 'FOCS', 'offering' => $config])->assertConflict();
        $this->assertFalse(Course::where('code', 'NEWCOURSE')->exists());
    }

    public function test_disabled_components_and_half_hour_durations(): void
    {
        $programme = $this->programme(['group_count' => 1]);
        $config = array_replace($this->offering($programme['academic_groups']), [
            'lecture_hours' => 0, 'tutorial_hours' => 0, 'practical_hours' => 1.5, 'lecturer' => null, 'tutors' => ['9001'],
        ]);
        $this->postJson('/api/course', ['code' => 'LABONLY', 'name' => 'Lab', 'faculty_code' => 'FOCS', 'offering' => $config])
            ->assertCreated()->assertJsonCount(1, 'data.offering.classes')
            ->assertJsonPath('data.offering.classes.0.class_type', 'practical')
            ->assertJsonPath('data.offering.classes.0.hours', 1.5);
        $this->assertSame(90, CourseOffering::first()->classes()->sole()->duration_minutes);
    }

    public function test_programme_list_returns_faculty_curriculum_offerings_and_term_group_counts(): void
    {
        $programme = $this->programme(['group_count' => 2]);
        $this->postJson('/api/course', ['code' => 'DS101', 'name' => 'Data Science', 'faculty_code' => 'FOCS',
            'offering' => $this->offering($programme['academic_groups'])])->assertCreated();
        $this->postJson('/api/programme/students', ['academic_group_id' => $programme['academic_groups'][0]['id'],
            'student_numbers' => ['270001', '270002']])->assertOk();
        // The same level can have another intake in a different teaching term.
        $model = Programme::where('code', 'RDS')->sole();
        $cohort = $model->cohorts()->create(['intake_code' => '202602']);
        AcademicGroup::create(['cohort_id' => $cohort->id, 'academic_level_id' => $model->academicLevels()->sole()->id,
            'academic_term_id' => AcademicTerm::where('code', '202705')->sole()->id, 'group_number' => 1]);
        Faculty::create(['code' => 'FOET', 'name' => 'Engineering']);
        $this->programme(['code' => 'REE', 'name' => 'Engineering', 'faculty_code' => 'FOET']);

        $this->getJson('/api/programme')->assertOk()->assertJsonCount(2, 'data.programmes');
        $response = $this->getJson('/api/programme?faculty=FOCS')->assertOk()
            ->assertJsonCount(1, 'data.programmes')->assertJsonPath('message', 'Programmes retrieved successfully.')
            ->assertJsonPath('data.programmes.0.code', 'RDS')->assertJsonPath('data.programmes.0.faculty.code', 'FOCS')
            ->assertJsonCount(2, 'data.programmes.0.cohorts')
            ->assertJsonPath('data.programmes.0.cohorts.0.total_students', 2)
            ->assertJsonPath('data.programmes.0.cohorts.1.total_students', 0)
            ->assertJsonPath('data.programmes.0.academic_levels.0.academic_level', 'RDS2S3')
            ->assertJsonPath('data.programmes.0.academic_levels.0.year', 2)
            ->assertJsonPath('data.programmes.0.academic_levels.0.semester', 3)
            ->assertJsonPath('data.programmes.0.academic_levels.0.courses.0.code', 'DS101')
            ->assertJsonPath('data.programmes.0.academic_levels.0.courses.0.requirement_type', 'compulsory')
            ->assertJsonCount(3, 'data.programmes.0.academic_levels.0.academic_groups')
            ->assertJsonPath('data.programmes.0.academic_levels.0.academic_groups.0.total_students', 2)
            ->assertJsonPath('data.programmes.0.academic_levels.0.academic_groups.1.total_students', 0)
            ->assertJsonPath('data.programmes.0.academic_levels.0.academic_groups.2.intake_code', '202602')
            ->assertJsonPath('data.programmes.0.academic_levels.0.academic_groups.2.term', '202705')
            ->assertJsonPath('data.programmes.0.academic_levels.0.academic_groups.0.start_date', '2027-01-18')
            ->assertJsonPath('data.programmes.0.academic_levels.0.course_offerings.0.offering_code', '202701-DS101');
        $this->assertStringNotContainsString('student_number', $response->getContent());
        $this->assertStringNotContainsString('created_at', $response->getContent());
    }

    public function test_add_level_reuses_intake_and_preserves_existing_level_courses_and_classes(): void
    {
        $faculty = Faculty::first();
        $old = Course::create(['code' => 'OLD101', 'name' => 'Old course', 'faculty_id' => $faculty->id]);
        $new = Course::create(['code' => 'NEW101', 'name' => 'New course', 'faculty_id' => $faculty->id]);
        $programme = $this->programme(['course_codes' => ['OLD101']]);
        $old->eligibletutors()->attach(Tutor::pluck('id'));
        $this->postJson('/api/course/offering', ['code' => 'OLD101'] + $this->offering($programme['academic_groups']))->assertCreated();
        $classCount = DB::table('classes')->count();
        $request = ['year' => 2, 'semester' => 2, 'term' => '202701', 'intake_code' => '202601',
            'group_count' => 5, 'course_codes' => ['NEW101']];
        $this->postJson('/api/programme/RDS/academic-level', $request)->assertCreated()
            ->assertJsonPath('data.academic_level', 'RDS2S2')->assertJsonPath('data.year', 2)
            ->assertJsonPath('data.semester', 2)->assertJsonPath('data.term', '202701')
            ->assertJsonPath('data.cohort.id', $programme['cohort']['id'])
            ->assertJsonPath('data.compulsory_courses', ['NEW101'])
            ->assertJsonCount(5, 'data.academic_groups')
            ->assertJsonPath('data.academic_groups.4.academic_group', 'RDS2S2G5');
        $model = Programme::where('code', 'RDS')->sole();
        $this->assertSame(1, $model->cohorts()->count());
        $this->assertSame(2, $model->academicLevels()->count());
        $oldLevel = $model->academicLevels()->where('semester_number', 3)->sole();
        $newLevel = $model->academicLevels()->where('semester_number', 2)->sole();
        $this->assertSame(['OLD101'], $oldLevel->courses()->pluck('code')->all());
        $this->assertSame(['NEW101'], $newLevel->courses()->pluck('code')->all());
        $this->assertSame(5, $oldLevel->academicGroups()->count());
        $this->assertSame($classCount, DB::table('classes')->count());
        $this->assertSame(0, $new->courseOfferings()->count());
    }

    public function test_level_duplicate_guards_and_reuse_in_other_terms_or_intakes(): void
    {
        Course::create(['code' => 'FIRST', 'name' => 'First', 'faculty_id' => Faculty::first()->id]);
        Course::create(['code' => 'SECOND', 'name' => 'Second', 'faculty_id' => Faculty::first()->id]);
        $programme = $this->programme();
        $url = '/api/programme/RDS/academic-level';
        $request = ['year' => 2, 'semester' => 2, 'term' => '202701', 'intake_code' => '202601', 'group_count' => 2, 'course_codes' => ['FIRST']];
        $this->postJson($url, $request)->assertCreated();
        $count = AcademicGroup::count();
        $this->postJson($url, $request)->assertConflict();
        $this->assertSame($count, AcademicGroup::count());
        $this->postJson($url, array_replace($request, ['intake_code' => 'SHOULD-NOT-EXIST', 'course_codes' => ['SECOND']]))->assertConflict();
        $model = Programme::where('code', 'RDS')->sole();
        $this->assertFalse($model->cohorts()->where('intake_code', 'SHOULD-NOT-EXIST')->exists());
        $this->postJson($url, array_replace($request, ['term' => '202705']))->assertCreated()
            ->assertJsonPath('data.cohort.id', $programme['cohort']['id']);
        $this->postJson($url, array_replace($request, ['intake_code' => '202602']))->assertCreated()
            ->assertJsonPath('data.cohort.intake_code', '202602');
        $this->assertSame(2, $model->academicLevels()->count());
        $this->assertSame(2, $model->cohorts()->count());
        $this->assertSame($count + 4, AcademicGroup::count());
    }

    public function test_academic_level_input_validation_and_admin_access(): void
    {
        Course::create(['code' => 'FIRST', 'name' => 'First', 'faculty_id' => Faculty::first()->id]);
        $this->programme();
        $url = '/api/programme/RDS/academic-level';
        $request = ['year' => 2, 'semester' => 2, 'term' => '202701', 'intake_code' => '202601', 'group_count' => 2, 'course_codes' => ['FIRST']];
        foreach ([['year' => 0], ['semester' => 11], ['group_count' => 0], ['term' => 'MISSING'],
            ['course_codes' => ['MISSING']], ['course_codes' => ['FIRST', 'FIRST']], ['course_codes' => 'FIRST'], ['intake_code' => '']] as $invalid) {
            $this->postJson($url, array_replace($request, $invalid))->assertUnprocessable();
        }
        $this->postJson('/api/programme/UNKNOWN/academic-level', $request)->assertNotFound()
            ->assertJsonPath('message', 'Programme not found.');
        $this->assertSame(1, Programme::where('code', 'RDS')->sole()->academicLevels()->count());
        $this->assertSame(5, AcademicGroup::count());
        DB::table('users')->where('email', 'admin@example.test')->update(['role' => 'student']);
        $this->postJson($url, $request)->assertForbidden();
        $this->withToken('invalid')->postJson($url, $request)->assertUnauthorized();
    }

    public function test_programme_creation_only_creates_the_programme(): void
    {
        $this->postJson('/api/programme', ['code' => 'RSD', 'name' => 'Software', 'faculty_code' => 'FOCS'])
            ->assertCreated()->assertJsonPath('message', 'Programme created successfully.')
            ->assertJsonPath('data.programme.code', 'RSD');
        $this->assertSame(1, Programme::count());
        $this->assertSame(0, DB::table('cohorts')->count());
        $this->assertSame(0, DB::table('academic_levels')->count());
        $this->assertSame(0, AcademicGroup::count());
    }

    public function test_level_code_course_creation_shares_lecture_and_distributes_across_all_three_tutors(): void
    {
        $first = $this->programme(['code' => 'RSD']);
        $this->programme(['code' => 'RIS', 'name' => 'Security']);
        // The same level also has groups in another term, which must stay outside this offering.
        $this->postJson('/api/programme/RSD/academic-level', ['year' => 2, 'semester' => 3,
            'term' => '202705', 'intake_code' => '202601', 'group_count' => 2])->assertCreated();
        $payload = ['code' => 'BMDS1003', 'name' => 'Data Science', 'faculty_code' => 'FOCS', 'offering' => [
            'term' => '202701', 'academic_level' => ['RSD2S3', 'RIS2S3'],
            'lecture_hours' => 2, 'tutorial_hours' => 1, 'practical_hours' => 2,
            'lecturer' => '8787', 'tutors' => ['8787', '9001', '9002'],
        ]];
        $this->postJson('/api/course', $payload)->assertCreated()
            ->assertJsonPath('data.offering.staff_assigned', true)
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

    public function test_invalid_level_code_requests_roll_back_new_course_and_eligibility(): void
    {
        $programme = $this->programme(['group_count' => 1]);
        $valid = array_replace($this->offering($programme['academic_groups']), ['tutors' => ['9001']]);
        $invalidInputs = [
            ['academic_level' => ['RDS2S3', 'MISSING']],
            ['academic_level' => ['RDS2S3', 'RDS2S3']],
            ['academic_level' => []], ['academic_level' => 'RDS2S3'],
            ['term' => '202705'], ['tutors' => ['8787', '9001', '9002']],
            ['academic_group_ids' => [$programme['academic_groups'][0]['id']]],
        ];
        foreach ($invalidInputs as $invalid) {
            $this->postJson('/api/course', ['code' => 'INVALID', 'name' => 'Invalid', 'faculty_code' => 'FOCS',
                'offering' => array_replace($valid, $invalid)])->assertUnprocessable();
            $this->assertFalse(Course::where('code', 'INVALID')->exists());
            $this->assertSame(0, CourseOffering::count());
            $this->assertSame(0, DB::table('course_tutor')->count());
        }
    }

    public function test_generation_pipeline_preserves_and_revalidates_a_locked_slot(): void
    {
        $programme = $this->programme(['group_count' => 2]);
        $this->postJson('/api/course', ['code' => 'GEN101', 'name' => 'Generator', 'faculty_code' => 'FOCS',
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

    public function test_generation_does_not_persist_a_partial_draft_when_no_venue_fits(): void
    {
        $programme = $this->programme(['group_count' => 2]);
        $this->postJson('/api/course', ['code' => 'GEN101', 'name' => 'Generator', 'faculty_code' => 'FOCS',
            'offering' => $this->offering($programme['academic_groups'])])->assertCreated();
        $this->postJson('/api/timetables/generate', ['term_code' => '202701', 'academic_level' => 'RDS2S3'])->assertConflict();
        $this->assertSame(0, DB::table('timetables')->count());
        $this->assertSame(0, DB::table('timetable_slots')->count());
    }

    public function test_replacement_service_uses_direct_validators_and_preserves_dated_checks(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-18 09:00:00'));
        $programme = $this->programme(['group_count' => 2]);
        $this->postJson('/api/course', ['code' => 'REPLACE101', 'name' => 'Replacement', 'faculty_code' => 'FOCS',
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
        Programme::create(['code' => 'BARE', 'name' => 'No academic structure yet', 'faculty_id' => $faculty->id]);
        $this->getJson('/api/programme?faculty=EMPTY')->assertOk()
            ->assertJsonPath('data.programmes.0.cohorts', [])->assertJsonPath('data.programmes.0.academic_levels', []);
        foreach (['MISSING', '', '%5B%5D'] as $invalid) {
            $this->getJson('/api/programme?faculty='.$invalid)->assertUnprocessable();
        }
        DB::table('users')->where('email', 'admin@example.test')->update(['role' => 'student']);
        $this->getJson('/api/programme')->assertOk();
        $this->withToken('invalid')->getJson('/api/programme')->assertUnauthorized();
    }
}
