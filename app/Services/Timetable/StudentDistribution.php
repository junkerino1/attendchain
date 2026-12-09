<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Services\Timetable;

use App\Models\AcademicGroup;
use App\Models\AcademicLevel;
use App\Models\AcademicTerm;
use App\Models\ClassSession;
use App\Models\Programme;
use App\Models\Student;
use App\Models\StudentGroup;
use App\Models\Timetable;
use App\Support\AcademicCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StudentDistribution
{


    /** Rebalance student memberships using the existing schema; never edit course classes or timetables. */
    public function distribute(string $code, array $numbers, int $capacity): array
    {
        $level = AcademicLevel::with('programme')->get()->first(fn ($level) => AcademicCode::forLevel($level) === $code);
        abort_unless($level, 404, 'Academic level not found.');
        return DB::transaction(function () use ($level, $code, $numbers, $capacity) {
            $term = AcademicTerm::where('code', config('academic.current_term'))->lockForUpdate()->first();
            abort_unless($term, 409, 'The configured current term does not exist.');
            abort_if(Timetable::where('academic_term_id', $term->id)->whereIn('status', ['published', 'archived'])->exists()
                || ClassSession::whereHas('timetableSlot.timetable', fn ($q) => $q->where('academic_term_id', $term->id))->exists(),
                409, 'This term has a published/archived timetable or dated sessions. Student groups cannot be rebalanced.');
            $programme = Programme::whereKey($level->programme_id)->lockForUpdate()->firstOrFail();
            $cohort = $programme->cohorts()->firstOrCreate(['intake_code' => config('academic.default_intake')]);
            $groups = AcademicGroup::where('academic_level_id', $level->id)->where('academic_term_id', $term->id)
                ->orderBy('group_number')->orderBy('id')->lockForUpdate()->get();
            abort_if($groups->contains(fn ($group) => $group->cohort_id !== $cohort->id), 409,
                'Existing groups use another intake. Reconcile their cohort before using the default-intake distributor.');
            $previous = StudentGroup::whereIn('academic_group_id', $groups->modelKeys())->where('academic_term_id', $term->id)
                ->lockForUpdate()->get()->keyBy('student_id');
            $students = Student::whereIn('student_number', $numbers)->orWhereIn('id', $previous->keys())->orderBy('id')->lockForUpdate()->get();;
            abort_if(StudentGroup::whereIn('student_id', $students->modelKeys())->where('academic_term_id', $term->id)
                ->whereNotIn('academic_group_id', $groups->modelKeys())->exists(), 409, 'A supplied student already belongs to another academic level/group in this term.');
            $existingNumbers = $students->pluck('student_number')->all();
            $newNumbers = array_diff($numbers, $existingNumbers);
            $count = max($groups->count(), (int) ceil(($students->count() + count($newNumbers)) / $capacity));
            if ($count > 100) throw ValidationException::withMessages(['max_students_per_group' => ['This allocation exceeds 100 groups. Increase the capacity or reduce the batch.']]);
            $profilesCreated = 0;
            foreach ($newNumbers as $number) {
                $students->push(Student::create(['student_number' => $number, 'cohort_id' => $cohort->id]));
                $profilesCreated++;
            }
            $students = $students->sortBy('student_number', SORT_NATURAL)->values();
            $alreadyEnrolled = $students->filter(fn ($student) => $previous->has($student->id) && in_array($student->student_number, $numbers, true))->count();
            // Never delete established groups. With a stable capacity, append-only batches use the minimum needed.
            $reused = $groups->count();
            $number = (int) ($groups->max('group_number') ?? 0);
            while ($groups->count() < $count) {
                $groups->push(AcademicGroup::create(['cohort_id' => $cohort->id, 'academic_level_id' => $level->id,
                    'academic_term_id' => $term->id, 'group_number' => ++$number]));
            }
            $resultGroups = []; $moved = []; $offset = 0;
            foreach ($groups as $index => $group) {
                $size = intdiv($students->count(), $count) + (int) ($index < $students->count() % $count);
                $members = $students->slice($offset, $size); $offset += $size;
                foreach ($members as $student) {
                    $old = $previous->get($student->id);
                    if ($old === null || $old->academic_group_id !== $group->id) {
                        if ($old) $moved[] = ['student_number' => $student->student_number, 'from_group_id' => $old->academic_group_id, 'to_group_id' => $group->id];
                        StudentGroup::updateOrCreate(['student_id' => $student->id, 'academic_term_id' => $term->id], ['academic_group_id' => $group->id]);
                    }
                }
                $resultGroups[] = ['id' => $group->id, 'academic_group' => AcademicCode::groupForLevel($level, $group->group_number),
                    'student_count' => $size, 'student_numbers' => $members->pluck('student_number')->values()->all()];
            }
            return ['academic_level' => $code, 'term' => $term->code, 'intake_code' => $cohort->intake_code,
                'max_students_per_group' => $capacity, 'total_students' => $students->count(),
                'students_added' => $students->count() - $previous->count(), 'student_profiles_created' => $profilesCreated,
                'already_enrolled_skipped' => $alreadyEnrolled, 'groups_created' => $count - $reused, 'groups_reused' => $reused,
                'groups' => $resultGroups, 'moved_students' => $moved];
        }, 3);
    }

}
