<?php

namespace Tests\Feature;

use App\Models\AcademicLevel;
use App\Models\AcademicTerm;
use App\Models\TeachingClass;
use App\Models\Timetable;
use App\Models\Venue;
use Database\Seeders\Session202701Seeder;
use Database\Seeders\Session202701VenuesSeeder;
use Tests\TestCase;

class TimetableViewTest extends TestCase
{
    public function test_group_filter_shows_shared_lecture_and_only_the_selected_groups_tutorial(): void
    {
        config([
            'database.default' => 'timetable_view_test',
            'database.connections.timetable_view_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'foreign_key_constraints' => true,
            ],
            'view.compiled' => sys_get_temp_dir(),
        ]);
        $this->artisan('migrate')->assertSuccessful();
        $this->seed([Session202701Seeder::class, Session202701VenuesSeeder::class]);
        $term = AcademicTerm::where('code', '202701')->sole();
        $this->get('/timetable')->assertOk()->assertSee('No timetable has been generated');
        $draft = Timetable::create(['academic_term_id' => $term->id, 'version' => 1, 'status' => 'draft']);
        foreach ([
            ['BMCS2053-L01', 'DK X', '08:00:00', '10:00:00'],
            ['BMCS2053-T-RSD2S3G1', 'A201', '10:00:00', '11:00:00'],
            ['BMCS2053-T-RSD2S3G2', 'A202', '10:00:00', '11:00:00'],
        ] as [$code, $venue, $start, $end]) {
            $draft->timetableSlots()->create([
                'class_id' => TeachingClass::where('class_code', $code)->sole()->id,
                'venue_id' => Venue::where('code', $venue)->sole()->id,
                'day_of_week' => 1,
                'start_time' => $start,
                'end_time' => $end,
            ]);
        }

        $rsd = AcademicLevel::whereHas('programme', fn ($query) => $query->where('code', 'RSD'))->sole();
        $group = $rsd->academicGroups()->where('group_number', 2)->sole();
        $this->get(route('timetable.index', ['term' => '202701', 'level' => $rsd->id, 'group' => $group->id]))
            ->assertOk()->assertSee('RSD2S3G2')->assertSee('Draft · Version 1')
            ->assertSee('DK X')->assertSee('A202')->assertDontSee('A201')->assertSee('rowspan="4"', false);

        $ris = AcademicLevel::whereHas('programme', fn ($query) => $query->where('code', 'RIS'))->sole();
        $this->get(route('timetable.index', ['term' => '202701', 'level' => $ris->id, 'group' => $group->id]))
            ->assertOk()->assertSee('RIS2S3G1')->assertSee('DK X')->assertDontSee('A202');
    }
}
