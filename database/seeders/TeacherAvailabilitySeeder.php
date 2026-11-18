<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace Database\Seeders;

use App\Models\Tutor;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TeacherAvailabilitySeeder extends Seeder
{
    public function run(): void
    {
        $seeded = 0;
        DB::transaction(function () use (&$seeded): void {
            foreach (Tutor::orderBy('id')->lockForUpdate()->get() as $tutor) {
                // Keep real availability and make repeated seed runs safe.
                if ($tutor->tutorAvailabilities()->exists()) {
                    continue;
                }
                foreach (range(1, 5) as $day) {
                    $tutor->tutorAvailabilities()->create([
                        'day_of_week' => $day,
                        'start_time' => sprintf('%02d:00:00', random_int(8, 10)),
                        'end_time' => sprintf('%02d:00:00', random_int(15, 18)),
                    ]);
                }
                $seeded++;
            }
        });

        $this->command?->info("Added ".($seeded * 5)." windows for {$seeded} tutors.");
    }
}
