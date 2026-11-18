<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace Database\Seeders;

use App\Models\Venue;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class Session202701VenuesSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            // Sample capacities until the actual room limits are available.
            foreach (['A', 'B', 'C', 'D'] as $block) {
                $type = $block === 'D' ? 'lab' : 'classroom';
                $capacity = $type === 'lab' ? 30 : 40;

                foreach ([2, 3] as $floor) {
                    foreach (range(1, 5) as $room) {
                        $number = $floor * 100 + $room;
                        Venue::firstOrCreate(['code' => "{$block}{$number}"], [
                            'venue_type' => $type,
                            'capacity' => $capacity,
                            'access_type' => 'all',
                        ]);
                    }
                }
            }

            foreach (['DK X', 'DK Y', 'DK Z'] as $code) {
                Venue::firstOrCreate(['code' => $code], [
                    'venue_type' => 'hall',
                    'capacity' => 100,
                    'access_type' => 'all',
                ]);
            }
        });
    }
}
