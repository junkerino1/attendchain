<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Services;

use App\Models\ClassSession;
use App\Models\AcademicHoliday;
use App\Models\Timetable;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ClassSessionMaterializer
{
    /**
     * Expand weekly slots into dated lessons. The caller holds the term lock
     * and saves the status change in the same database transaction.
     */
    public function create(Timetable $timetable): int
    {
        $term = $timetable->academicTerm;
        $start = CarbonImmutable::parse($term->start_date->toDateString());
        $end = CarbonImmutable::parse($term->end_date->toDateString());
        abort_if($end->lt($start), 409, 'The academic term end date precedes its start date.');

        // Replacing an already materialized version needs explicit session reconciliation.
        // Refuse to duplicate lessons or overwrite cancellation and attendance history.
        abort_if(ClassSession::whereHas('timetableSlot.timetable', fn ($query) =>
            $query->where('academic_term_id', $term->id)->whereKeyNot($timetable->id))->exists(),
            409, 'Another version of this term already has dated sessions. Reconcile those sessions before activating a different version.');

        $created = 0;
        foreach ($timetable->timetableSlots()->orderBy('id')->get() as $slot) {
            abort_unless($slot->day_of_week >= 1 && $slot->day_of_week <= 7
                && $slot->end_time > $slot->start_time, 409, "Slot #{$slot->id} has an invalid day or time.");
            // Find the first occurrence on or after the start date, then advance weekly.
            $date = $start->addDays(($slot->day_of_week - $start->dayOfWeekIso + 7) % 7);
            for (; $date->lte($end); $date = $date->addWeek()) {
                $day = $date->toDateString();
                // Date casts may serialize midnight differently across database drivers.
                if ($slot->classSessions()->whereNull('replacement_for_session_id')->whereDate('session_date', $day)->exists()) {
                    continue;
                }
                $holiday = AcademicHoliday::where('academic_term_id', $term->id)->whereDate('date', $day)->first();
                DB::table('class_sessions')->insert([
                    'timetable_slot_id' => $slot->id,
                    'occurrence_key' => $slot->id.':'.$day,
                    'venue_id' => $slot->venue_id,
                    'session_date' => $day,
                    'starts_at' => $day.' '.$slot->start_time,
                    'ends_at' => $day.' '.$slot->end_time,
                    'status' => $holiday ? 'cancelled' : 'scheduled',
                    'requires_replacement' => $holiday !== null,
                    'cancellation_reason' => $holiday?->reason,
                    'cancelled_by' => $holiday?->created_by,
                    'cancelled_at' => $holiday ? now() : null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                // Existing completed, cancelled or rescheduled lessons are preserved on retries.
                $created++;
            }
        }

        return $created;
    }
}
