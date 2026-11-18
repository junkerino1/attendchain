<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace Tests\Feature;

use App\Models\ClassSession;
use App\Models\CourseOffering;
use App\Models\Teacher;
use App\Models\TeachingClass;
use App\Models\Timetable;
use App\Models\Venue;
use App\Services\Timetable\CourseStaffAssignment;
use Database\Seeders\Session202701Seeder;
use Database\Seeders\Session202701StudentsSeeder;
use Database\Seeders\Session202701VenuesSeeder;
use Tests\TestCase;

class TimetableGenerationTest extends TestCase
{
    private string $auditPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->auditPath = tempnam(sys_get_temp_dir(), 'timetable-audit-');
        config([
            'database.default' => 'timetable_test',
            'database.connections.timetable_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'foreign_key_constraints' => true,
            ],
            'timetable.audit_path' => $this->auditPath,
            'timetable.api_token' => 'test-token',
        ]);
        $this->artisan('migrate')->assertSuccessful();
    }

    protected function tearDown(): void
    {
        unlink($this->auditPath);
        parent::tearDown();
    }

    public function test_generation_requires_a_term_code(): void
    {
        $this->withToken('test-token')->postJson('/api/timetables/generate')
            ->assertUnprocessable()->assertJsonPath('status', 'invalid_input');
    }

    public function test_complete_draft_uses_half_hour_saturday_slot_and_retains_locks(): void
    {
        $this->seed([Session202701Seeder::class, Session202701VenuesSeeder::class]);
        $this->seed(Session202701StudentsSeeder::class);
        $this->confirmSeedStaff();
        $shared = TeachingClass::where('class_code', 'BMCS2053-L01')->sole();
        foreach (Teacher::all() as $teacher) {
            foreach (range(1, 6) as $day) {
                $teacher->teacherAvailabilities()->create(['day_of_week' => $day, 'start_time' => '08:00', 'end_time' => '20:00']);
            }
        }
        $shared->teacher->teacherPreferences()->create([
            'academic_term_id' => $shared->courseOffering->academic_term_id,
            'day_of_week' => 6,
            'start_time' => '17:30:00',
            'end_time' => '19:30:00',
        ]);

        $request = fn (string $level) => $this->withToken('test-token')->postJson('/api/timetables/generate', [
            'term_code' => '202701',
            'academic_level' => $level,
        ]);
        config(['timetable.search_limit' => 1]);
        $request('RSD2S3')->assertConflict()->assertJsonPath('status', 'search_limit_reached');
        $this->assertSame(0, Timetable::count());
        config(['timetable.search_limit' => 100000]);
        $request('RSD2S3')->assertCreated()->assertJsonPath('scheduled_sessions', 40)->assertJsonPath('term_complete', false);
        $draft = Timetable::where('version', 1)->sole();
        $slot = $draft->timetableSlots()->where('class_id', $shared->id)->sole();
        $this->assertSame(10, $shared->academicGroups()->count());
        $this->assertSame(6, $slot->day_of_week);
        $this->assertSame('17:30:00', $slot->start_time);
        $slot->update(['is_locked' => true]);
        $request('RIS2S3')->assertCreated()->assertJsonPath('version', 2)
            ->assertJsonPath('scheduled_sessions', 79)->assertJsonPath('term_complete', true);
        $retained = Timetable::where('version', 2)->sole()->timetableSlots()->where('class_id', $shared->id)->sole();
        $this->assertTrue($retained->is_locked);
        $this->assertSame($slot->start_time, $retained->start_time);
        $this->assertSame($slot->venue_id, $retained->venue_id);
        foreach ($draft->timetableSlots()->get() as $previous) {
            $same = Timetable::where('version', 2)->sole()->timetableSlots()->where('class_id', $previous->class_id)->sole();
            $this->assertSame([$previous->day_of_week, $previous->start_time, $previous->venue_id], [
                $same->day_of_week, $same->start_time, $same->venue_id,
            ]);
        }
        $dailyMinutes = [];
        $dailyIntervals = [];
        $dailyLectures = [];
        $slots = Timetable::where('version', 2)->sole()->timetableSlots()->with('class.academicGroups')->get();
        foreach ($slots as $slot) {
            foreach ($slot->class->academicGroups as $group) {
                $key = "{$group->id}:{$slot->day_of_week}";
                $dailyMinutes[$key] = ($dailyMinutes[$key] ?? 0) + $slot->class->duration_minutes;
                [$hour, $minute] = explode(':', $slot->start_time);
                $start = (int) $hour * 60 + (int) $minute;
                $dailyIntervals[$key][] = [$start, $start + $slot->class->duration_minutes];
                $dailyLectures[$key] = ($dailyLectures[$key] ?? 0) + (int) ($slot->class->class_type === 'lecture');
            }
        }
        $this->assertLessThanOrEqual(360, max($dailyMinutes));
        $lectureValidation = new \App\Services\Timetable\Constraints\LectureLimitValidation();
        $breakValidation = new \App\Services\Timetable\Constraints\MandatoryBreakValidation();
        $hoursValidation = new \App\Services\Timetable\Constraints\DailyHoursValidation();
        foreach ($dailyIntervals as $key => $intervals) {
            $this->assertNull($lectureValidation->validateCounts([1 => $dailyLectures[$key]]));
            $this->assertNull($breakValidation->validateIntervals([1 => $intervals]));
            $this->assertNull($hoursValidation->validateMinutes([1 => $dailyMinutes[$key]]));
        }
        $threeShortClasses = [1 => [[480, 540], [540, 600], [600, 660]]];
        $this->assertNull($lectureValidation->validateCounts([1 => 2]));
        $this->assertNull($breakValidation->validateIntervals($threeShortClasses));
        $this->assertStringContainsString('two lectures', $lectureValidation->validateCounts([1 => 3]));
        $this->assertNull($breakValidation->validateIntervals([1 => [[480, 600], [600, 720], [780, 900]]]));
        $this->assertNotNull($breakValidation->validateIntervals([1 => [[480, 600], [600, 720], [750, 870]]]));
        $this->assertNotNull($hoursValidation->validateMinutes([1 => 420]));
        $this->assertNull($hoursValidation->validateMinutes([1 => 360, 2 => 120]));
        $this->assertNotNull($hoursValidation->validateMinutes([1 => 120, 2 => 361]));
        $this->assertSame(0, ClassSession::count());
        $audit = file_get_contents($this->auditPath);
        $this->assertStringContainsString('timetable.generate.search_limit_reached', $audit);
        $this->assertStringContainsString('timetable.generate.success', $audit);
        $this->assertStringContainsString('RIS2S3', $audit);
        $this->assertStringNotContainsString('test-token', $audit);
    }

    public function test_unavailable_teachers_do_not_create_a_partial_draft(): void
    {
        $this->seed([Session202701Seeder::class, Session202701VenuesSeeder::class]);
        $this->confirmSeedStaff();
        $this->withToken('test-token')->postJson('/api/timetables/generate', ['term_code' => '202701'])
            ->assertConflict()->assertJsonPath('status', 'unschedulable');
        $this->assertSame(0, Timetable::count());
    }

    public function test_delete_endpoint_only_removes_an_authorized_draft_without_dated_sessions(): void
    {
        $this->seed([Session202701Seeder::class, Session202701VenuesSeeder::class]);
        $class = TeachingClass::where('class_code', 'BMCS2053-L01')->sole();
        $termId = $class->courseOffering->academic_term_id;
        $published = Timetable::create(['academic_term_id' => $termId, 'version' => 1, 'status' => 'published']);
        $protected = Timetable::create(['academic_term_id' => $termId, 'version' => 2, 'status' => 'draft']);
        $draft = Timetable::create(['academic_term_id' => $termId, 'version' => 3, 'status' => 'draft']);
        $slotData = [
            'class_id' => $class->id,
            'venue_id' => Venue::where('code', 'DK X')->sole()->id,
            'day_of_week' => 1,
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
            'is_locked' => true,
        ];
        $slot = $draft->timetableSlots()->create($slotData);
        $session = $protected->timetableSlots()->create($slotData)->classSessions()->create([
            'session_date' => '2027-01-18',
            'starts_at' => '2027-01-18 08:00:00',
            'ends_at' => '2027-01-18 10:00:00',
            'status' => 'scheduled',
        ]);

        $url = '/api/timetables/drafts/';
        $this->deleteJson($url.$draft->id)->assertUnauthorized();
        $this->withToken('test-token')->deleteJson($url.$published->id)->assertConflict()->assertJsonPath('status', 'not_a_draft');
        $this->deleteJson($url.$protected->id)->assertConflict()->assertJsonPath('status', 'has_sessions');
        $this->deleteJson($url.$draft->id)->assertOk()->assertJsonPath('deleted_slots', 1);
        $this->deleteJson($url.$draft->id)->assertNotFound();
        $this->assertDatabaseMissing('timetables', ['id' => $draft->id]);
        $this->assertDatabaseMissing('timetable_slots', ['id' => $slot->id]);
        $this->assertDatabaseHas('timetables', ['id' => $published->id, 'status' => 'published']);
        $this->assertDatabaseHas('class_sessions', ['id' => $session->id]);
        $this->assertStringContainsString('timetable.delete_draft.success', file_get_contents($this->auditPath));
    }
    public function test_course_staff_requires_eligibility_and_keeps_each_groups_tutor_the_same(): void
    {
        config(['view.compiled' => sys_get_temp_dir()]);
        $this->seed(Session202701Seeder::class);
        $offering = CourseOffering::where('offering_code', '202701-BMCS2053')->sole();
        $lecturer = $offering->classes()->where('class_type', 'lecture')->sole()->teacher;
        $tutors = Teacher::whereKeyNot($lecturer->id)->orderBy('id')->limit(2)->get()->modelKeys();
        $url = '/api/course/assign';
        $payload = ['offering_code' => $offering->offering_code, 'lecturer' => $lecturer->id, 'tutors' => $tutors];

        $this->get('/timetable/staffing?term=202701')->assertOk()->assertSee('Needs assignment')
            ->assertSee('data-staff-action="eligibility"', false)
            ->assertSee('course-staffing.js')->assertDontSee('test-token');
        $this->postJson('/api/timetables/generate', ['term_code' => '202701', 'academic_level' => 'RSD2S3'])
            ->assertUnprocessable()->assertJsonPath('status', 'invalid_input');
        $this->postJson($url, $payload)->assertUnauthorized();
        $this->withToken('test-token')->postJson($url, $payload)->assertUnprocessable()->assertJsonValidationErrors('teachers');

        foreach ([$lecturer->id, ...$tutors] as $teacherId) {
            $this->postJson('/api/teacher/eligibility', ['teacher_id' => $teacherId, 'course_id' => $offering->course_id])->assertOk();
        }
        $this->postJson($url, $payload)->assertOk()->assertJsonCount(21, 'assignments');
        $classes = $offering->classes()->with('academicGroups')->get();
        $this->assertSame($lecturer->id, $classes->where('class_type', 'lecture')->sole()->teacher_id);
        $sections = $classes->whereIn('class_type', ['tutorial', 'practical']);
        $this->assertSame([10, 10], $sections->countBy('teacher_id')->values()->all());
        foreach ($sections->groupBy(fn ($class) => $class->academicGroups->sole()->id) as $group) {
            $this->assertSame(1, $group->pluck('teacher_id')->unique()->count());
        }
        $this->get('/timetable/staffing?term=202701')->assertOk()
            ->assertSee('Ready')->assertSee($lecturer->name)->assertSee('RSD2S3G1')
            ->assertSee('data-staff-action="assign"', false)->assertSee($url)
            ->assertSee('Automatic distribution')->assertSee('Manual assignment');
        $this->assertSame(404, $this->putJson("/api/course-offerings/{$offering->id}/teaching-staff", $payload)->status());
        $this->assertSame(404, $this->putJson("/api/teachers/{$lecturer->id}/eligible/{$offering->course_id}")->status());
        $this->assertSame(404, $this->putJson("/api/teachers/{$lecturer->id}/teaching/{$offering->id}", $payload)->status());
        $this->assertStringContainsString('timetable.assign_teaching_staff.success', file_get_contents($this->auditPath));
    }

    public function test_staffing_payload_endpoints(): void
    {
        $this->seed(Session202701Seeder::class);
        $offering = CourseOffering::where('offering_code', '202701-BMCS2053')->sole();
        $lecturer = $offering->classes()->where('class_type', 'lecture')->sole()->teacher_id;
        $tutor = Teacher::whereKeyNot($lecturer)->firstOrFail()->id;
        $this->withToken('test-token');
        foreach ([$lecturer, $tutor, $tutor] as $teacher) {
            $this->postJson('/api/teacher/eligibility', ['teacher_id' => $teacher, 'course_id' => $offering->course_id])->assertOk();
        }
        $this->getJson('/api/teacher/eligibility?teacher_id='.$tutor)->assertOk()
            ->assertJsonCount(1, 'courses')->assertJsonPath('courses.0.course_id', $offering->course_id);
        $this->postJson('/api/course/assign', ['offering_code' => $offering->offering_code, 'lecturer' => $lecturer, 'tutors' => [$lecturer]])
            ->assertOk()->assertJsonCount(21, 'assignments');
        $class = $offering->classes()->where('class_type', 'tutorial')->firstOrFail();
        $other = Teacher::whereKeyNot([$lecturer, $tutor])->firstOrFail()->id;
        $this->postJson('/api/class/assign', ['class_id' => $class->id, 'teacher_id' => $other])->assertUnprocessable();
        $result = $this->postJson('/api/class/assign', ['class_id' => $class->id, 'teacher_id' => $tutor])
            ->assertOk()->assertJsonCount(2, 'updated_class_ids');
        $this->assertSame([$tutor], TeachingClass::whereKey($result->json('updated_class_ids'))->pluck('teacher_id')->unique()->values()->all());
    }

    private function confirmSeedStaff(): void
    {
        $assignment = app(CourseStaffAssignment::class);
        foreach (CourseOffering::with('course', 'classes')->get() as $offering) {
            $teacherId = $offering->classes->first()->teacher_id;
            $offering->course->eligibleTeachers()->attach($teacherId);
            $tutors = $offering->classes->whereIn('class_type', ['tutorial', 'practical'])->isEmpty() ? [] : [$teacherId];
            $assignment->assign($offering, $teacherId, $tutors);
        }
    }
}
