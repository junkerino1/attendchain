<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Services\Timetable;

use App\Models\AcademicTerm;
use App\Models\CourseOffering;
use App\Models\TeachingClass;
use App\Models\TimetableSlot;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CourseStaffAssignment
{
    /**
     * Assign one lecturer and distribute tutorial/practical groups among eligible tutors.
     *
     * @param list<int> $tutorIds Optional pool for automatic distribution.
     * @param array<int, int>|null $groupTutors Manual map of academic group IDs to tutor IDs.
     */
    public function assign(CourseOffering $offering, ?int $lecturerId, array $tutorIds, ?array $groupTutors = null): CourseOffering
    {
        return DB::transaction(function () use ($offering, $lecturerId, $tutorIds, $groupTutors): CourseOffering {
            // Generation and staffing edits use the same term lock.
            AcademicTerm::whereKey($offering->academic_term_id)->lockForUpdate()->firstOrFail();
            DB::table('courses')->where('id', $offering->course_id)->lockForUpdate()->firstOrFail();
            $offering = CourseOffering::with('course.eligibletutors')->findOrFail($offering->id);
            $classes = $offering->classes()->with('academicGroups')->orderBy('id')->get();
            if ($classes->isEmpty()) {
                throw ValidationException::withMessages(['offering' => 'Create the offering’s classes before assigning staff.']);
            }

            $lectures = $classes->where('class_type', 'lecture');
            if ($lectures->isNotEmpty() !== ($lecturerId !== null)) {
                throw ValidationException::withMessages(['lecturer_id' => 'Supply one lecturer if the offering has lectures.']);
            }
            $bundles = $this->tutorBundles($classes);
            $eligible = $offering->course->eligibletutors->sortBy('id')->modelKeys();
            // The automatic pool defaults to eligible tutors, up to one per group.
            if ($groupTutors === null && $tutorIds === []) {
                $tutorIds = array_slice($eligible, 0, $bundles->count());
            }
            if ($groupTutors !== null && (array_diff($bundles->keys()->all(), array_keys($groupTutors)) !== []
                || array_diff(array_keys($groupTutors), $bundles->keys()->all()) !== [])) {
                throw ValidationException::withMessages(['group_tutors' => 'Assign exactly one tutor to each tutorial or practical group in this offering.']);
            }
            if ($groupTutors === null && (($bundles->isNotEmpty() && $tutorIds === []) || count($tutorIds) > $bundles->count())) {
                throw ValidationException::withMessages(['tutor_ids' => 'The tutor pool must have between one tutor and the number of groups when groups need tutors.']);
            }

            $requested = array_values($groupTutors ?? $tutorIds);
            if ($lecturerId !== null) {
                $requested[] = $lecturerId;
            }
            if (array_diff($requested, $eligible) !== []) {
                throw ValidationException::withMessages(['tutors' => 'Every lecturer and tutor must be eligible to teach this course.']);
            }

            $assignments = array_fill_keys($lectures->modelKeys(), $lecturerId);
            $loads = array_fill_keys($tutorIds, 0);
            // Preserve the whole tutorial/practical bundle in both modes. Automatic
            // mode gives the largest remaining bundle to the least-loaded tutor.
            foreach ($bundles->sortByDesc(fn (Collection $bundle) => $bundle->sum('sessions_per_week')) as $groupId => $bundle) {
                $tutorId = $groupTutors === null ? array_search(min($loads), $loads, true) : $groupTutors[$groupId];
                foreach ($bundle as $class) {
                    $assignments[$class->id] = $tutorId;
                }
                if ($groupTutors === null) {
                    $loads[$tutorId] += $bundle->sum('sessions_per_week');
                }
            }

            $this->applyAssignments($classes, $assignments);
            $offering->forceFill(['staff_assigned_at' => now()])->save();

            return $offering->load(['classes.tutor.user:id,name', 'classes.academicGroups']);
        });
    }

    /**
     * Check whether the offering has a complete and consistent staffing plan.
     */
    public function readinessIssue(CourseOffering $offering, Collection $classes): ?string
    {
        if ($offering->staff_assigned_at === null || $classes->isEmpty()) {
            return 'Teaching staff have not been assigned.';
        }
        $eligible = $offering->course->eligibletutors->modelKeys();
        if ($classes->contains(fn (TeachingClass $class) => ! in_array($class->tutor_id, $eligible, true))) {
            return 'Every class needs a tutor eligible to teach this course.';
        }
        if ($classes->where('class_type', 'lecture')->pluck('tutor_id')->unique()->count() > 1) {
            return 'All lectures in an offering must use the same lecturer.';
        }

        try {
            $bundles = $this->tutorBundles($classes);
        } catch (ValidationException) {
            return 'Each tutorial and practical needs exactly one academic group.';
        }
        foreach ($bundles as $bundle) {
            if ($bundle->pluck('tutor_id')->unique()->count() > 1) {
                return 'A group’s tutorial and practical must use the same tutor.';
            }
        }

        return null;
    }

    /** Assign a tutor to the target class and its group's matching sections. */
    public function assignClassTutor(TeachingClass $target, int $tutorId): array
    {
        return DB::transaction(function () use ($target, $tutorId): array {
            $offering = $target->courseOffering;
            AcademicTerm::whereKey($offering->academic_term_id)->lockForUpdate()->firstOrFail();
            DB::table('courses')->where('id', $offering->course_id)->lockForUpdate()->firstOrFail();
            if (! $offering->course->eligibletutors()->whereKey($tutorId)->exists()) {
                throw ValidationException::withMessages(['tutor_id' => 'This tutor is not eligible to teach the course.']);
            }

            $classes = $offering->classes()->with('academicGroups')->get();
            $class = $classes->find($target->id);
            if ($class === null || ! in_array($class->class_type, ['tutorial', 'practical'], true)
                || $class->academicGroups->count() !== 1) {
                throw ValidationException::withMessages(['class_id' => 'Select a tutorial or practical with exactly one academic group.']);
            }
            $bundle = $this->tutorBundles($classes)->get($class->academicGroups->sole()->id);
            $classIds = $bundle->modelKeys();
            $this->applyAssignments($bundle, array_fill_keys($classIds, $tutorId));

            // Editing one group does not confirm an otherwise unconfirmed offering.
            return $classIds;
        });
    }

    private function applyAssignments(Collection $classes, array $assignments): void
    {
        $changed = $classes->filter(fn (TeachingClass $class) => $class->tutor_id !== $assignments[$class->id]);
        // Changing a scheduled tutor in place can invalidate an existing timetable.
        if ($changed->isNotEmpty() && TimetableSlot::whereIn('class_id', $changed->modelKeys())->exists()) {
            abort(409, 'Staff cannot be changed while affected classes have timetable slots. Remove affected drafts first.');
        }
        foreach ($changed as $class) {
            $class->update(['tutor_id' => $assignments[$class->id]]);
        }
    }

    private function tutorBundles(Collection $classes): Collection
    {
        $tutorialsAndPracticals = $classes->whereIn('class_type', ['tutorial', 'practical']);
        if ($tutorialsAndPracticals->contains(fn (TeachingClass $class) => $class->academicGroups->count() !== 1 || $class->sessions_per_week < 1)) {
            throw ValidationException::withMessages(['classes' => 'Each tutorial and practical needs one group and a positive weekly meeting count.']);
        }

        return $tutorialsAndPracticals->groupBy(fn (TeachingClass $class) => $class->academicGroups->sole()->id);
    }
}
