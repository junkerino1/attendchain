<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace Database\Seeders;

use App\Models\AcademicGroup;
use App\Models\AcademicTerm;
use App\Models\Student;
use App\Models\StudentGroup;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class Session202701StudentsSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $term = AcademicTerm::where('code', '202701')->first();
            if ($term === null) {
                throw new RuntimeException('Run Session202701Seeder before seeding students.');
            }

            foreach (['RSD', 'RIS'] as $programme) {
                $groups = AcademicGroup::query()
                    ->where('academic_term_id', $term->id)
                    ->whereHas('cohort', fn ($cohort) => $cohort->where('intake_code', '202701'))
                    ->whereHas('academicLevel', fn ($level) => $level
                        ->where('year_number', 2)
                        ->where('semester_number', 3)
                        ->whereHas('programme', fn ($query) => $query->where('code', $programme)))
                    ->whereBetween('group_number', [1, 5])
                    ->get()
                    ->keyBy('group_number');

                foreach (range(1, 5) as $groupNumber) {
                    $group = $groups->get($groupNumber);
                    if ($group === null) {
                        throw new RuntimeException("Missing {$programme}2S3G{$groupNumber}. Run Session202701Seeder first.");
                    }

                    foreach (range(1, 5) as $number) {
                        $label = "{$programme}2S3G{$groupNumber}-{$number}";
                        $student = Student::firstOrCreate(['student_number' => "{$label}"], [
                            'cohort_id' => $group->cohort_id,
                        ]);

                        StudentGroup::firstOrCreate([
                            'student_id' => $student->id,
                            'academic_term_id' => $term->id,
                        ], ['academic_group_id' => $group->id]);
                    }
                }
            }
        });
    }
}
