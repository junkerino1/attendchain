<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Services\Timetable;

use App\Models\AcademicHoliday;
use App\Models\AcademicTerm;
use App\Models\ClassSession;
use App\Models\Timetable;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class TimetableCalendarView
{
    /** Teaching weeks start at the term start date, with the last week clipped to term end. */
    public function week(AcademicTerm $term, int $week): array
    {
        $start = CarbonImmutable::parse($term->start_date->toDateString());
        $end = CarbonImmutable::parse($term->end_date->toDateString());
        $total = $end->lt($start) ? 0 : (int) ceil(($start->diffInDays($end) + 1) / 7);
        if ($week < 1 || $week > $total) {
            throw ValidationException::withMessages(['week' => ['The requested week is outside this academic term.']]);
        }
        $from = $start->addWeeks($week - 1);

        return [$from, $from->addDays(6)->min($end), $total];
    }

    /** Build read-only previews for drafts, and read persisted dated lessons for other states. */
    public function build(Timetable $timetable, Collection $slots, int $week, callable $slotData): array
    {
        [$from, $until, $total] = $this->week($timetable->academicTerm, $week);
        $holidays = AcademicHoliday::where('academic_term_id', $timetable->academic_term_id)
            ->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $until->toDateString())
            ->orderBy('date')->get();
        $byDate = $holidays->keyBy(fn ($holiday) => $holiday->date->toDateString());
        $preview = $timetable->status === 'draft';
        if ($preview) {
            $sessions = collect();
            for ($date = $from; $date->lte($until); $date = $date->addDay()) {
                foreach ($slots as $slot) {
                    if ($slot->day_of_week !== $date->dayOfWeekIso) {
                        continue;
                    }
                    $holiday = $byDate->get($date->toDateString());
                    $sessions->push([...$slotData($slot), 'session_id' => null,
                        'date' => $date->toDateString(), 'week' => $week,
                        'starts_at' => $date->setTimeFromTimeString($slot->start_time)->toISOString(),
                        'ends_at' => $date->setTimeFromTimeString($slot->end_time)->toISOString(),
                        'status' => $holiday ? 'cancelled' : 'scheduled',
                        'cancellation_reason' => $holiday?->reason, 'replacement_for_session_id' => null]);
                }
            }
        } else {
            // Scope through authorized slots, not through the original occurrence's date.
            // Zhi Yi's approved replacement rows therefore appear in their new week and venue.
            $sessions = ClassSession::whereIn('timetable_slot_id', $slots->pluck('id')->all())
                ->where('starts_at', '>=', $from)->where('starts_at', '<', $until->addDay())
                ->with('venue')->orderBy('starts_at')->orderBy('id')->get()
                ->map(function (ClassSession $session) use ($slots, $slotData, $week): array {
                    $slot = $slots->firstWhere('id', $session->timetable_slot_id);
                    $venue = $session->venue ?? $slot->venue;

                    return [...$slotData($slot), 'session_id' => $session->id,
                        'date' => $session->starts_at->toDateString(), 'week' => $week,
                        'day_of_week' => $session->starts_at->dayOfWeekIso,
                        'start_time' => $session->starts_at->format('H:i'), 'end_time' => $session->ends_at->format('H:i'),
                        'starts_at' => $session->starts_at->toISOString(), 'ends_at' => $session->ends_at->toISOString(),
                        'venue_id' => $venue->id, 'venue_code' => $venue->code,
                        'status' => $session->status, 'cancellation_reason' => $session->cancellation_reason,
                        'replacement_for_session_id' => $session->replacement_for_session_id];
                });
        }

        return ['view' => 'calendar', 'is_preview' => $preview, 'week' => $week,
            'total_weeks' => $total, 'week_start' => $from->toDateString(), 'week_end' => $until->toDateString(),
            'holidays' => $holidays->map(fn ($holiday) => ['id' => $holiday->id,
                'date' => $holiday->date->toDateString(), 'reason' => $holiday->reason])->values(),
            'sessions' => $sessions->sortBy('starts_at')->values()];
    }
}
