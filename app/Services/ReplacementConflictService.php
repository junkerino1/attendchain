<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Services;

use App\Models\ClassSession;
use App\Models\Venue;
use App\Patterns\Chain\Pipelines\ReplacementTimetablePipeline;
use App\Services\Timetable\DatedTimetableContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class ReplacementConflictService
{
    public function __construct(private readonly ReplacementTimetablePipeline $pipeline) {}

    /** Load active bookings across all terms, including sessions that cross midnight. */
    public function bookings(CarbonImmutable $day): Collection
    {
        return ClassSession::where('status', '!=', 'cancelled')
            ->where('starts_at', '<', $day->addDay()->startOfDay()->format('Y-m-d H:i:s'))
            ->where('ends_at', '>', $day->startOfDay()->format('Y-m-d H:i:s'))
            ->with('timetableSlot.class.academicGroups')->get();
    }

    /** The same dated chain is used for candidate listing, submission and approval rechecks. */
    public function issue(ClassSession $original, Venue $venue, CarbonImmutable $start, Collection $bookings): ?string
    {
        return $this->pipeline->validate(new DatedTimetableContext($original, $venue, $start, $bookings));
    }
}
