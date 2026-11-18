<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace Tests\Unit;

use App\Models\AcademicGroup;
use App\Models\AcademicLevel;
use App\Models\CourseOffering;
use App\Models\Student;
use App\Models\TeachingClass;
use App\Models\Tutor;
use App\Models\TutorAvailability;
use App\Models\Venue;
use App\Patterns\Chain\Pipelines\GenerateTimetablePipeline;
use App\Services\Timetable\AbstractTimetableConstraint;
use App\Services\Timetable\Constraints\ClassValidation;
use App\Services\Timetable\Constraints\VenueValidation;
use App\Services\Timetable\Constraints\DailyHoursValidation;
use App\Services\Timetable\Constraints\LectureLimitValidation;
use App\Services\Timetable\Constraints\MandatoryBreakValidation;
use App\Services\Timetable\TimetableContext;
use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Collection;
use PHPUnit\Framework\TestCase;

class GenerateTimetablePipelineTest extends TestCase
{
    private GenerateTimetablePipeline $pipeline;
    private Container $previousContainer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousContainer = Container::getInstance();
        $app = new Container();
        $app->instance('config', new \Illuminate\Config\Repository(['timetable' => [
            'days' => [1, 2, 3, 4, 5, 6], 'start_minute' => 480, 'end_minute' => 1200, 'interval_minutes' => 30,
        ]]));
        Container::setInstance($app);
        $this->pipeline = new GenerateTimetablePipeline();
    }

    protected function tearDown(): void
    {
        Container::setInstance($this->previousContainer);
        parent::tearDown();
    }

    /** Build loaded models so component tests need no database. */
    private function meeting(int $id = 1, array $groupIds = [1], int $tutorId = 1, int $duration = 120, string $type = 'lecture'): TeachingClass
    {
        $class = (new TeachingClass())->forceFill(['id' => $id, 'course_offering_id' => 1, 'tutor_id' => $tutorId,
            'duration_minutes' => $duration, 'sessions_per_week' => 1, 'class_type' => $type, 'required_venue_type' => 'hall']);
        $groups = new Collection();
        foreach ($groupIds as $groupId) {
            $group = (new AcademicGroup())->forceFill(['id' => $groupId, 'academic_level_id' => 1, 'academic_term_id' => 1]);
            $group->setRelation('students', new Collection([(new Student())->forceFill(['id' => $groupId])]));
            $groups->push($group);
        }
        $class->setRelation('academicGroups', $groups);
        $offering = (new CourseOffering())->forceFill(['id' => 1, 'academic_term_id' => 1]);
        $offering->setRelation('academicLevels', new Collection([(new AcademicLevel())->forceFill(['id' => 1])]));
        $class->setRelation('courseOffering', $offering);
        $tutor = (new Tutor())->forceFill(['id' => $tutorId]);
        $tutor->setRelation('tutorAvailabilities', new Collection());
        $class->setRelation('tutor', $tutor);
        return $class;
    }

    private function venue(int $id = 1): Venue
    {
        return (new Venue())->forceFill(['id' => $id, 'venue_type' => 'hall', 'capacity' => 100, 'access_type' => 'all']);
    }

    public function test_chain_forwards_success_and_stops_at_the_first_issue(): void
    {
        $first = new class extends AbstractTimetableConstraint {
            public int $calls = 0;
            public function validate(TimetableContext $context): ?string { $this->calls++; return null; }
        };
        $reject = new class extends AbstractTimetableConstraint {
            public function validate(TimetableContext $context): ?string { return 'rejected'; }
        };
        $last = new class extends AbstractTimetableConstraint {
            public int $calls = 0;
            public function validate(TimetableContext $context): ?string { $this->calls++; return null; }
        };
        $this->assertSame($reject, $first->setNext($reject));
        $reject->setNext($last);
        $this->assertSame('rejected', $first->handle(new TimetableContext($this->meeting(), $this->venue(), 1, 1, 480)));
        $this->assertSame(1, $first->calls);
        $this->assertSame(0, $last->calls);
    }

    public function test_component_validate_runs_alone_even_when_it_has_a_next_handler(): void
    {
        $context = new TimetableContext($this->meeting(), $this->venue(), 99, 1, 480);
        $venue = new VenueValidation();
        $venue->setNext(new ClassValidation());
        $this->assertNull($venue->validate($context));
        $this->assertNull($venue->validateVenue($context->class, $context->venue));
        $this->assertStringContainsString('term', $venue->handle($context));
        $this->assertStringContainsString('term', $this->pipeline->validate($context));
    }

    public function test_valid_adjacent_and_other_day_bookings_are_accepted(): void
    {
        $other = $this->meeting(2);
        $this->assertNull($this->pipeline->validate(new TimetableContext($this->meeting(), $this->venue(), 1, 1, 600, [[$other, 1, 1, 480, true]])));
        $this->assertNull($this->pipeline->validate(new TimetableContext($this->meeting(), $this->venue(), 1, 1, 480, [[$other, 1, 2, 480, false]])));
    }

    public function test_term_venue_capacity_and_tutor_windows_are_enforced(): void
    {
        $class = $this->meeting(groupIds: [1, 2]);
        $this->assertStringContainsString('term', $this->pipeline->validate(new TimetableContext($class, $this->venue(), 2, 1, 480)));
        $small = $this->venue(); $small->capacity = 1;
        $this->assertStringContainsString('capacity', $this->pipeline->validate(new TimetableContext($class, $small, 1, 1, 480)));
        $class->tutor->setRelation('tutorAvailabilities', new Collection([(new TutorAvailability())->forceFill([
            'day_of_week' => 1, 'start_time' => '10:00', 'end_time' => '12:00',
        ])]));
        $this->assertStringContainsString('unavailable', $this->pipeline->validate(new TimetableContext($class, $this->venue(), 1, 1, 480)));
        $class->setRelation('tutor', null);
        $this->assertStringContainsString('assigned tutor', $this->pipeline->validate(new TimetableContext($class, $this->venue(), 1, 1, 480)));
    }

    public function test_tutor_venue_and_shared_group_overlaps_are_rejected(): void
    {
        foreach ([[$this->meeting(2, [2], 1), 2, 'tutor'], [$this->meeting(2, [2], 2), 1, 'Venue'],
            [$this->meeting(2, [2], 2), 2, 'group']] as [$other, $venue, $message]) {
            $this->assertStringContainsString($message, $this->pipeline->validate(new TimetableContext(
                $this->meeting(groupIds: [1, 2]), $this->venue(), 1, 1, 480, [[$other, $venue, 1, 510, false]])));
        }
    }

    public function test_lecture_limit_applies_to_every_group_in_a_shared_lecture(): void
    {
        $placed = [[$this->meeting(2, [2], 2, 60), 2, 1, 480, false], [$this->meeting(3, [2], 3, 60), 3, 1, 600, false]];
        $this->assertStringContainsString('two lectures', $this->pipeline->validate(new TimetableContext(
            $this->meeting(groupIds: [1, 2], duration: 60), $this->venue(), 1, 1, 720, $placed)));
    }

    public function test_break_and_daily_hours_boundaries(): void
    {
        $placed = [[$this->meeting(2, [1], 2, 240, 'tutorial'), 2, 1, 480, true]];
        $class = $this->meeting(duration: 120, type: 'tutorial');
        $this->assertStringContainsString('one-hour break', $this->pipeline->validate(new TimetableContext($class, $this->venue(), 1, 1, 750, $placed)));
        $this->assertNull($this->pipeline->validate(new TimetableContext($class, $this->venue(), 1, 1, 780, $placed)));
        $placed[] = [$this->meeting(3, [1], 3, 120, 'tutorial'), 3, 1, 780, false];
        $this->assertStringContainsString('six hours', $this->pipeline->validate(new TimetableContext(
            $this->meeting(duration: 60, type: 'tutorial'), $this->venue(), 1, 1, 960, $placed)));
    }

    public function test_repeated_candidates_do_not_retain_a_previous_failure(): void
    {
        $venue = $this->venue(); $venue->capacity = 0;
        $this->assertStringContainsString('capacity', $this->pipeline->validate(new TimetableContext($this->meeting(), $venue, 1, 1, 480)));
        $this->assertNull($this->pipeline->validate(new TimetableContext($this->meeting(), $this->venue(), 1, 1, 480)));
    }

    public function test_daily_rules_can_be_called_directly_without_a_context(): void
    {
        $this->assertNull((new MandatoryBreakValidation())->validateIntervals([1 => [[480, 720], [780, 900]]]));
        $this->assertStringContainsString('one-hour break', (new MandatoryBreakValidation())->validateIntervals([1 => [[480, 720], [750, 870]]]));
        $this->assertStringContainsString('two lectures', (new LectureLimitValidation())->validateCounts([1 => 3]));
        $this->assertStringContainsString('six hours', (new DailyHoursValidation())->validateMinutes([1 => 420]));
        $this->assertNull((new DailyHoursValidation())->validateMinutes([1 => 360]));
    }

    private function datedContext(TeachingClass $class, array $bookings, string $start = '2027-01-19 10:00:00'): \App\Services\Timetable\DatedTimetableContext
    {
        $term = (new \App\Models\AcademicTerm())->setDateFormat('Y-m-d H:i:s')->forceFill(['id' => 1, 'start_date' => '2027-01-18', 'end_date' => '2027-04-25']);
        $timetable = (new \App\Models\Timetable())->setRelation('academicTerm', $term);
        $slot = (new \App\Models\TimetableSlot())->setRelation('class', $class)->setRelation('timetable', $timetable);
        $original = (new \App\Models\ClassSession())->setDateFormat('Y-m-d H:i:s')->forceFill(['starts_at' => '2027-01-18 08:00:00'])->setRelation('timetableSlot', $slot);
        return new \App\Services\Timetable\DatedTimetableContext($original, $this->venue(), \Carbon\CarbonImmutable::parse($start), collect($bookings));
    }

    private function booking(TeachingClass $class, string $start, string $end, string $status = 'scheduled', ?int $venue = null): \App\Models\ClassSession
    {
        $slot = (new \App\Models\TimetableSlot())->forceFill(['venue_id' => 1])->setRelation('class', $class);
        return (new \App\Models\ClassSession())->setDateFormat('Y-m-d H:i:s')->forceFill(['starts_at' => $start, 'ends_at' => $end,
            'status' => $status, 'venue_id' => $venue])->setRelation('timetableSlot', $slot);
    }

    public function test_dated_context_ignores_cancelled_and_other_date_bookings(): void
    {
        $class = $this->meeting();
        $cancelled = $this->booking($class, '2027-01-19 10:00:00', '2027-01-19 12:00:00', 'cancelled');
        $otherDate = $this->booking($class, '2027-01-20 10:00:00', '2027-01-20 12:00:00');
        $context = $this->datedContext($class, [$cancelled, $otherDate]);
        $validator = new \App\Services\Timetable\Constraints\GroupScheduleValidation();
        $this->assertCount(0, $context->activeBookings());
        $this->assertNull($validator->validate($context));
        $active = $this->booking($class, '2027-01-19 10:00:00', '2027-01-19 12:00:00', 'replacement');
        $this->assertStringContainsString('already has a class', $validator->validate($this->datedContext($class, [$active])));
    }

    public function test_dated_clashes_use_the_session_venue_override(): void
    {
        $class = $this->meeting();
        $other = $this->meeting(2, [2], 2);
        $validator = new \App\Services\Timetable\Constraints\GroupScheduleValidation();
        $booking = $this->booking($other, '2027-01-19 10:00:00', '2027-01-19 12:00:00', 'replacement', 2);
        $this->assertNull($validator->validate($this->datedContext($class, [$booking])));
        $booking->venue_id = 1;
        $this->assertStringContainsString('already has a class', $validator->validate($this->datedContext($class, [$booking])));
    }

    public function test_dated_limits_use_actual_durations_and_clip_cross_midnight_sessions(): void
    {
        $class = $this->meeting(type: 'tutorial');
        // The other class is normally one hour, but this actual session lasts four hours.
        $other = $this->meeting(2, [1], 2, 60, 'tutorial');
        $morning = $this->booking($other, '2027-01-19 08:00:00', '2027-01-19 12:00:00');
        $later = $this->booking($other, '2027-01-19 16:00:00', '2027-01-19 17:00:00');
        $context = $this->datedContext($class, [$morning, $later], '2027-01-19 13:00:00');
        $this->assertSame(420, $context->groupMinutes()[1]);
        $this->assertNull((new MandatoryBreakValidation())->validate($context));
        $this->assertStringContainsString('six hours', (new DailyHoursValidation())->validate($context));
        $overnight = $this->booking($other, '2027-01-18 23:00:00', '2027-01-19 01:00:00');
        $this->assertSame(180, $this->datedContext($class, [$overnight])->groupMinutes()[1]);
    }

    public function test_academic_code_formatter_is_consistent_for_levels_and_groups(): void
    {
        $programme = (new \App\Models\Programme())->forceFill(['code' => 'RSD']);
        $level = (new AcademicLevel())->forceFill(['year_number' => 2, 'semester_number' => 3])->setRelation('programme', $programme);
        $group = (new AcademicGroup())->forceFill(['group_number' => 5])->setRelation('academicLevel', $level);
        $this->assertSame('RSD2S3', \App\Support\AcademicCode::forLevel($level));
        $this->assertSame('RSD2S3G5', \App\Support\AcademicCode::forGroup($group));
        $this->assertSame('R22S3', \App\Support\AcademicCode::level('R2', 2, 3));
        $this->assertSame('R22S3G5', \App\Support\AcademicCode::group('R2', 2, 3, 5));
    }
}
