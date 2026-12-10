<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Services\Timetable;

use App\Models\AcademicGroup;
use App\Models\AcademicLevel;
use App\Models\AcademicTerm;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Programme;
use App\Models\TeachingClass;
use App\Models\TimetableSlot;
use App\Support\AcademicCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CourseOfferingSetup
{
    /** Snapshot current catalogue durations and selected level groups; teaching staff are assigned later. */
    public function createUnassigned(Course $course, array $details): CourseOffering
    {
        $input = Validator::make($details, [
            'term' => ['required', 'string', 'exists:academic_terms,code'],
            'academic_level' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'academic_level.*' => ['required', 'string', 'distinct', 'max:40'],
            'offering_code' => ['sometimes', 'required', 'string', 'max:80'],
            'lecturer' => ['prohibited'], 'tutors' => ['prohibited'],
        ])->validate();
        return DB::transaction(function () use ($course, $input) {
            $term = AcademicTerm::where('code', $input['term'])->lockForUpdate()->firstOrFail();
            $course = Course::whereKey($course->id)->lockForUpdate()->firstOrFail();
            $levels = AcademicLevel::with('programme')->get()->keyBy(fn ($level) => AcademicCode::forLevel($level));
            $selected = collect($input['academic_level'])->map(function ($code) use ($levels) {
                if (! $levels->has($code)) throw ValidationException::withMessages(['academic_level' => ["Unknown academic level {$code}."]]);
                return $levels[$code];
            });
            Programme::whereIn('id', $selected->pluck('programme_id'))->orderBy('id')->lockForUpdate()->get();
            foreach ($selected as $level) {
                if (! $level->courses()->where('courses.id', $course->id)->wherePivot('requirement_type', 'compulsory')->exists()) {
                    throw ValidationException::withMessages(['academic_level' => ['Assign this course to every selected academic level curriculum first.']]);
                }
            }
            $groups = AcademicGroup::with(['cohort', 'academicLevel.programme'])->where('academic_term_id', $term->id)
                ->whereIn('academic_level_id', $selected->pluck('id'))->orderBy('id')->get();
            foreach ($selected as $level) {
                if (! $groups->contains('academic_level_id', $level->id)) throw ValidationException::withMessages(['academic_level' => ['Prepare groups for every selected level in this term first.']]);
            }
            foreach ($groups as $group) {
                if ($group->cohort->programme_id !== $selected->firstWhere('id', $group->academic_level_id)->programme_id) {
                    throw ValidationException::withMessages(['academic_level' => ['Group cohort and programme are inconsistent.']]);
                }
            }
            foreach (['lecture', 'tutorial', 'practical'] as $type) {
                $hours = $course->{$type.'_hours'};
                if ($hours === null || $hours < 0 || $hours > 4 || fmod((float) $hours, 0.5) !== 0.0) {
                    throw ValidationException::withMessages(['code' => ['Configure valid course default durations before preparing offerings.']]);
                }
            }
            if ($course->lecture_hours + $course->tutorial_hours + $course->practical_hours <= 0) {
                throw ValidationException::withMessages(['code' => ['Course must have at least one nonzero duration.']]);
            }
            abort_if(TimetableSlot::whereHas('class.academicGroups', fn ($q) => $q->whereIn('academic_groups.id', $groups->modelKeys()))->exists(),
                409, 'An affected group already has timetable slots. Review its schedule before preparing another offering.');
            $code = $input['offering_code'] ?? $term->code.'-'.$course->code;
            abort_if(CourseOffering::where('offering_code', $code)->exists()
                || CourseOffering::where('course_id', $course->id)->where('academic_term_id', $term->id)
                    ->whereHas('academicLevels', fn ($q) => $q->whereIn('academic_levels.id', $selected->pluck('id')))->exists(),
                409, 'An offering already covers this course and a selected academic level in this term.');
            $offering = CourseOffering::create(['course_id' => $course->id, 'academic_term_id' => $term->id, 'offering_code' => $code]);
            foreach ($selected as $level) $offering->courseOfferingLevels()->create(['academic_level_id' => $level->id]);
            if ($course->lecture_hours > 0) $this->addClass($offering, $course->code.'-L01', 'lecture', $course->lecture_hours, 'hall', $groups->modelKeys());
            foreach ($groups as $group) {
                $groupCode = AcademicCode::forGroup($group);
                foreach (['tutorial' => 'classroom', 'practical' => 'lab'] as $type => $venue) {
                    if ($course->{$type.'_hours'} > 0) $this->addClass($offering, $course->code.'-'.strtoupper($type[0]).'-'.$groupCode,
                        $type, $course->{$type.'_hours'}, $venue, [$group->id]);
                }
            }
            return $offering;
        });
    }

    /** Prepare offerings, course_offering_levels, classes, class_groups, and eligible staff for all levels with groups in a term. */
    public function prepareForTerm(AcademicTerm $term, CourseStaffAssignment $staff): array
    {
        return DB::transaction(function () use ($term, $staff): array {
            $term = AcademicTerm::whereKey($term->id)->lockForUpdate()->firstOrFail();
            $levelsWithGroups = AcademicLevel::with([
                'programme',
                'courses' => fn ($q) => $q->wherePivot('requirement_type', 'compulsory')->orderBy('courses.id'),
            ])
                ->whereHas('academicGroups', fn ($q) => $q->where('academic_term_id', $term->id))
                ->orderBy('id')
                ->get()
                ->keyBy('id');

            if ($levelsWithGroups->isEmpty()) {
                throw ValidationException::withMessages(['term' => ['Prepare academic groups for this term before creating offerings.']]);
            }

            if ($levelsWithGroups->every(fn (AcademicLevel $level) => $level->courses->isEmpty())) {
                throw ValidationException::withMessages(['term' => ['Assign compulsory courses to at least one academic level curriculum first.']]);
            }

            $existingLinks = DB::table('course_offering_levels as col')
                ->join('course_offerings as co', 'co.id', '=', 'col.course_offering_id')
                ->where('co.academic_term_id', $term->id)
                ->select('co.course_id', 'col.academic_level_id')
                ->get()
                ->groupBy('course_id')
                ->map(fn ($rows) => $rows->pluck('academic_level_id')->all());

            $missingCourses = [];
            foreach ($levelsWithGroups as $level) {
                foreach ($level->courses as $course) {
                    $covered = $existingLinks->get($course->id, []);
                    if (! in_array($level->id, $covered, true)) {
                        $missingCourses[$course->id] = $course;
                    }
                }
            }

            $created = [];
            foreach ($missingCourses as $course) {
                $covered = $existingLinks->get($course->id, []);
                $participatingLevels = $levelsWithGroups->filter(function (AcademicLevel $level) use ($course, $covered): bool {
                    if (in_array($level->id, $covered, true)) {
                        return false;
                    }

                    return $level->courses->contains('id', $course->id);
                });

                if ($participatingLevels->isEmpty()) {
                    continue;
                }

                $levelCodes = $participatingLevels->map(fn (AcademicLevel $level) => AcademicCode::forLevel($level))->values()->all();
                $offeringCode = $term->code.'-'.$course->code;
                if (CourseOffering::where('offering_code', $offeringCode)->exists()) {
                    $offeringCode .= '-'.$levelCodes[0];
                }

                $offering = $this->createUnassigned($course, [
                    'term' => $term->code,
                    'academic_level' => $levelCodes,
                    'offering_code' => $offeringCode,
                ]);

                $eligible = $course->eligibletutors()->orderBy('tutors.id')->pluck('tutors.id')->all();
                if ($eligible !== []) {
                    $offering = $staff->assign($offering, $course->lecture_hours > 0 ? $eligible[0] : null, []);
                }

                $created[] = $this->response($offering);
            }

            return $created;
        });
    }

    private function addClass(CourseOffering $offering, string $code, string $type, float $hours, string $venue, array $groups): void
    {
        if (strlen($code) > 50) throw ValidationException::withMessages(['code' => ['Generated class code exceeds 50 characters. Use a shorter course code.']]);
        $class = $offering->classes()->create(['class_code' => $code, 'class_type' => $type, 'tutor_id' => null,
            'duration_minutes' => (int) round($hours * 60), 'sessions_per_week' => 1, 'required_venue_type' => $venue]);
        $class->academicGroups()->sync($groups);
    }

    /** Serialize frozen class durations, never the course defaults that may have changed later. */
    public function response(CourseOffering $offering): array
    {
        $offering->loadMissing(['academicTerm', 'classes.tutor.user:id,name', 'classes.academicGroups', 'courseOfferingLevels.academicLevel.programme']);
        return ['offering_code' => $offering->offering_code, 'term' => $offering->academicTerm->code,
            'academic_level' => $offering->courseOfferingLevels->map(fn ($link) => AcademicCode::forLevel($link->academicLevel))->sort()->values(),
            'staff_assigned' => $offering->staff_assigned_at !== null,
            'classes' => $offering->classes->map(fn (TeachingClass $class) => ['class_id' => $class->id, 'class_code' => $class->class_code,
                'class_type' => $class->class_type, 'hours' => $class->duration_minutes / 60, 'sessions_per_week' => $class->sessions_per_week,
                'tutor_number' => $class->tutor?->staff_number, 'tutor_name' => $class->tutor?->name,
                'academic_group_ids' => $class->academicGroups->modelKeys()])->values()];
    }
}
