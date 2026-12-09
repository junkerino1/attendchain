<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Programme;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class UnassignedStudentsSeeder extends Seeder
{
    /** Add ten named profiles without creating groups, classes, or memberships; reruns never overwrite students. */
    public function run(): void
    {
        $created = DB::transaction(function (): array {
            $programme = Programme::where('code', 'RSD')->lockForUpdate()->firstOrFail();
            $cohort = $programme->cohorts()->firstOrCreate(['intake_code' => config('academic.default_intake', '202605')]);
            $firstNames = ['Amelia', 'Daniel', 'Aisha', 'Ryan', 'Sofia', 'Ethan', 'Hannah', 'Lucas', 'Chloe', 'Adam', 'Sarah', 'Nathan'];
            $lastNames = ['Tan', 'Lim', 'Lee', 'Wong', 'Ng', 'Chong', 'Chan', 'Teoh', 'Yap', 'Goh', 'Lau', 'Ong'];
            shuffle($firstNames); shuffle($lastNames);
            $rows = [];
            for ($index = 1; $index <= 10; $index++) {
                $number = (string) (261200 + $index);
                if (Student::where('student_number', $number)->exists()) continue;
                $user = new User(['name' => $firstNames[$index - 1].' '.$lastNames[$index - 1],
                    'email' => strtolower($number).'@student.tarc.edu.my', 'password' => bin2hex(random_bytes(32))]);
                $user->forceFill(['role' => UserRole::Student, 'status' => UserStatus::Active])->save();
                Student::create(['student_number' => $number, 'user_id' => $user->id, 'cohort_id' => $cohort->id]);
                $rows[] = ['student_number' => $number, 'name' => $user->name];
            }
            return $rows;
        });
        $this->command?->info(count($created).' unassigned student profiles created.');
        if ($created !== []) $this->command?->table(['Student number', 'Name'], $created);
    }
}
