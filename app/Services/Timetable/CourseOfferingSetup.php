<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Services\Timetable;

use App\Support\AcademicCode;

use App\Models\AcademicGroup;
use App\Models\AcademicLevel;
use App\Models\AcademicTerm;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\TeachingClass;
use App\Models\TimetableSlot;
use App\Models\Tutor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CourseOfferingSetup
{
    /** Validate weekly hours and create a fully staffed offering atomically. */
    public function create(Course $course, array $details, bool $grantEligibility = false): CourseOffering
    {
        $input = Validator::make($details, [
            'term' => ['required', 'string', 'max:30', 'exists:academic_terms,code'],
            'offering_code' => ['sometimes', 'required', 'string', 'max:80'],
            'academic_level' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'academic_level.*' => ['required', 'string', 'max:40', 'distinct'],
            'academic_group_ids' => ['prohibited'],
            'lecture_hours' => ['required', 'numeric', 'between:0,4', 'multiple_of:0.5'],
            'tutorial_hours' => ['required', 'numeric', 'between:0,4', 'multiple_of:0.5'],
            'practical_hours' => ['required', 'numeric', 'between:0,4', 'multiple_of:0.5'],
            'lecturer' => ['present', 'nullable', 'string', 'max:30', 'exists:tutors,staff_number'],
            'tutors' => ['present', 'array', 'list'],
            'tutors.*' => ['required', 'string', 'max:30', 'distinct', 'exists:tutors,staff_number'],
        ])->validate();

        $hasLecture = (float) $input['lecture_hours'] > 0;
        $hasSections = (float) $input['tutorial_hours'] > 0 || (float) $input['practical_hours'] > 0;
        if (! $hasLecture && ! $hasSections) {
            throw ValidationException::withMessages(['hours' => 'Supply at least one non-zero class duration.']);
        }
        if ($hasLecture !== ($input['lecturer'] !== null)) {
            throw ValidationException::withMessages(['lecturer' => 'Supply a lecturer only when lecture_hours is greater than zero.']);
        }
        if ($hasSections !== ($input['tutors'] !== [])) {
            throw ValidationException::withMessages(['tutors' => 'Tutorials/practicals need one or more tutors; otherwise use an empty array.']);
        }

        return DB::transaction(function () use ($course, $input, $grantEligibility): CourseOffering {
            // Share the term lock used by generation and staffing to avoid partial schedules.
            $term = AcademicTerm::where('code', $input['term'])->lockForUpdate()->firstOrFail();
            // Match complete display codes rather than splitting programme codes that may contain digits.
            $levelsByCode = AcademicLevel::with('programme')->get()->keyBy(fn ($level) =>
                AcademicCode::forLevel($level));
            $levelIds = [];
            foreach ($input['academic_level'] as $index => $code) {
                $level = $levelsByCode->get($code);
                if ($level === null) {
                    throw ValidationException::withMessages(["academic_level.{$index}" => "Academic level {$code} does not exist."]);
                }
                $levelIds[] = $level->id;
            }
            // Level selection includes every intake/group at that stage in the selected teaching term.
            $groups = AcademicGroup::with(['cohort', 'academicLevel.programme'])
                ->where('academic_term_id', $term->id)->whereIn('academic_level_id', $levelIds)->orderBy('id')->get();
            foreach ($input['academic_level'] as $index => $code) {
                if (! $groups->contains('academic_level_id', $levelsByCode->get($code)->id)) {
                    throw ValidationException::withMessages(["academic_level.{$index}" => "Academic level {$code} has no groups in term {$term->code}."]);
                }
            }
            if (count($input['tutors']) > $groups->count()) {
                throw ValidationException::withMessages(['tutors' => 'The tutor pool cannot exceed the number of groups in the selected term.']);
            }
            foreach ($groups as $group) {
                if ($group->academic_term_id !== $term->id || $group->cohort->programme_id !== $group->academicLevel->programme_id) {
                    throw ValidationException::withMessages(['academic_level' => 'Every group must belong to the selected term and a consistent programme/cohort.']);
                }
            }
            abort_if(TimetableSlot::whereHas('class.academicGroups', fn ($scheduledGroups) => $scheduledGroups->whereIn('academic_groups.id', $groups->modelKeys()))->exists(),
                409, 'An affected group already has timetable slots. Review its schedule before adding a course offering.');
            $code = $input['offering_code'] ?? $term->code.'-'.$course->code;
            abort_if(CourseOffering::where('offering_code', $code)->exists(), 409,
                'This offering already exists. Use its staffing endpoints, or supply a different offering_code for a separate offering.');

            $staffNumbers = array_values(array_unique(array_filter([$input['lecturer'], ...$input['tutors']], fn ($value) => $value !== null)));
            $staff = Tutor::whereIn('staff_number', $staffNumbers)->get()->keyBy('staff_number');
            $lecturerId = $input['lecturer'] !== null ? $staff->get($input['lecturer'])->id : null;
            $tutorIds = array_map(fn ($number) => $staff->get($number)->id, $input['tutors']);
            // A newly created course has no eligibility yet: its explicitly selected staff receive it.
            // Existing courses require eligibility to be granted through the eligibility endpoint first.
            if ($grantEligibility) {
                $course->eligibletutors()->syncWithoutDetaching($staff->pluck('id')->all());
            }

            $offering = CourseOffering::create(['course_id' => $course->id,
                'academic_term_id' => $term->id, 'offering_code' => $code]);
            foreach ($groups->pluck('academic_level_id')->unique() as $levelId) {
                $curriculum = $course->academicLevelCourses()->firstOrCreate(['academic_level_id' => $levelId], ['requirement_type' => 'compulsory']);
                if ($curriculum->requirement_type !== 'compulsory') {
                    throw ValidationException::withMessages(['academic_level' => 'Group-wide assignment supports compulsory courses only. Individual elective enrolment is not implemented.']);
                }
                $offering->courseOfferingLevels()->create(['academic_level_id' => $levelId]);
            }

            // One lecture is shared by all selected groups, including groups from other levels.
            if ((float) $input['lecture_hours'] > 0) {
                $this->addClass($offering, $course->code.'-L01', 'lecture', $input['lecture_hours'],
                    $lecturerId, 'hall', $groups->modelKeys());
            }
            foreach ($groups as $group) {
                foreach (['tutorial' => 'classroom', 'practical' => 'lab'] as $type => $venueType) {
                    if ((float) $input[$type.'_hours'] > 0) {
                        // Group IDs keep class codes unique even across cohorts with the same display code.
                        $classCode = $course->code.'-'.strtoupper($type[0]).'-G'.$group->id;
                        if (strlen($classCode) > 50) {
                            throw ValidationException::withMessages(['code' => 'The generated class code exceeds 50 characters. Use a shorter course code.']);
                        }
                        $this->addClass($offering, $classCode, $type, $input[$type.'_hours'],
                            $tutorIds[0], $venueType, [$group->id]);
                    }
                }
            }

            // This is the same assignment service used by POST /api/course/assign.
            // Running it here keeps course, classes, eligibility and distribution in one transaction.
            return app(CourseStaffAssignment::class)->assign($offering, $lecturerId, $tutorIds);
        });
    }

    /** Persist a weekly class and its allowed groups; hours are stored as minutes. */
    private function addClass(CourseOffering $offering, string $code, string $type, float $hours,
        int $tutorId, string $venueType, array $groupIds): void
    {
        $class = $offering->classes()->create([
            'class_code' => $code, 'class_type' => $type, 'tutor_id' => $tutorId,
            'duration_minutes' => (int) round($hours * 60), 'sessions_per_week' => 1,
            'required_venue_type' => $venueType,
        ]);
        $class->academicGroups()->sync($groupIds);
    }

    /** Return the identifiers needed by the class-assignment frontend, without timestamps. */
    public function response(CourseOffering $offering): array
    {
        $offering->loadMissing(['academicTerm', 'classes.tutor.user:id,name', 'classes.academicGroups',
            'courseOfferingLevels.academicLevel.programme']);

        return [
            'offering_code' => $offering->offering_code,
            'term' => $offering->academicTerm->code,
            'academic_level' => $offering->courseOfferingLevels->map(function ($link): string {
                $level = $link->academicLevel;
                return AcademicCode::forLevel($level);
            })->sort()->values(),
            'staff_assigned' => $offering->staff_assigned_at !== null,
            'classes' => $offering->classes->map(fn (TeachingClass $class) => [
                'class_id' => $class->id, 'class_code' => $class->class_code, 'class_type' => $class->class_type,
                'hours' => $class->duration_minutes / 60, 'sessions_per_week' => $class->sessions_per_week,
                'tutor_number' => $class->tutor?->staff_number, 'tutor_name' => $class->tutor?->name,
                'academic_group_ids' => $class->academicGroups->modelKeys(),
            ])->values(),
        ];
    }
}
