<?php

namespace Database\Seeders;

use App\Models\Teacher;
use App\Services\TimetableAudit;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Throwable;

class TeacherAvailabilitySeeder extends Seeder
{
    public function run(): void
    {
        $audit = TimetableAudit::start('cli', operation: 'seed_teacher_availability');
        $seeded = 0;
        try {
            DB::transaction(function () use (&$seeded): void {
                foreach (Teacher::orderBy('id')->lockForUpdate()->get() as $teacher) {
                    // Keep real availability and make repeated seed runs safe.
                    if ($teacher->teacherAvailabilities()->exists()) {
                        continue;
                    }
                    foreach (range(1, 5) as $day) {
                        $teacher->teacherAvailabilities()->create([
                            'day_of_week' => $day,
                            'start_time' => sprintf('%02d:00:00', random_int(8, 10)),
                            'end_time' => sprintf('%02d:00:00', random_int(15, 18)),
                        ]);
                    }
                    $seeded++;
                }
            });
        } catch (Throwable $exception) {
            $audit->write('failed', ['exception_type' => $exception::class]);

            throw $exception;
        }

        $audit->write('success', ['teachers_seeded' => $seeded, 'windows_created' => $seeded * 5]);
        $this->command?->info("Added ".($seeded * 5)." windows for {$seeded} teachers.");
    }
}
