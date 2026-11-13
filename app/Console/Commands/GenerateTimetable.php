<?php

namespace App\Console\Commands;

use App\Services\TimetableGenerationException;
use App\Services\TimetableGenerator;
use Illuminate\Console\Command;

class GenerateTimetable extends Command
{
    protected $signature = 'timetable:generate {term} {level? : Academic level code, for example RSD2S3} {--assume-available : Use teaching hours for teachers without availability records}';

    protected $description = 'Generate a conflict-free weekly timetable draft for an academic term';

    public function handle(TimetableGenerator $generator): int
    {
        try {
            $draft = $generator->generate($this->argument('term'), (bool) $this->option('assume-available'), $this->argument('level'), 'cli');
        } catch (TimetableGenerationException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Created draft #{$draft->id}, version {$draft->version}, with {$draft->timetableSlots()->count()} weekly slots.");

        return self::SUCCESS;
    }
}
