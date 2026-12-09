<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Services\Timetable;

use App\Enums\UserRole;
use App\Models\AcademicHoliday;
use App\Models\ClassReplacementRequest;
use App\Models\ClassSession;
use App\Models\User;
use App\Models\Venue;
use App\Models\VenueUnavailability;
use App\Patterns\Chain\Pipelines\ReplacementTimetablePipeline;
use App\Support\AcademicCode;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class ReplacementAvailability
{
    public function __construct(private readonly ReplacementTimetablePipeline $pipeline) {}

    /** Search all configured start times and venues using one eagerly loaded dated snapshot. */
    public function search(User $actor, int $sessionId, string $date): array
    {
        $original = ClassSession::with([
            'timetableSlot.timetable.academicTerm', 'timetableSlot.class.courseOffering.academicLevels',
            'timetableSlot.class.courseOffering.course', 'timetableSlot.class.tutor.tutorAvailabilities',
            'timetableSlot.class.academicGroups.students', 'timetableSlot.class.academicGroups.academicLevel.programme',
        ])->findOrFail($sessionId);
        $class = $original->timetableSlot->class;
        abort_unless($actor->role === UserRole::Admin || ($actor->role === UserRole::Tutor
            && $actor->tutor?->id === $class->tutor_id), 403, 'You may only search replacements for your own teaching sessions.');
        abort_unless($original->timetableSlot->timetable->status === 'published', 409, 'Only active timetable sessions can be replaced.');
        abort_unless(in_array($original->status, ['scheduled', 'cancelled'], true), 409, 'Only scheduled or cancelled original lessons can be replaced.');
        abort_if(ClassSession::where('replacement_for_session_id', $original->id)->exists()
            || ClassReplacementRequest::where('class_session_id', $original->id)->whereIn('status', ['pending', 'approved'])->exists(),
            409, 'This lesson already has a replacement or an active replacement request.');
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date);
        $term = $original->timetableSlot->timetable->academicTerm;
        if ($day->lt(today()) || $date < $original->starts_at->toDateString()
            || $date < $term->start_date->toDateString() || $date > $term->end_date->toDateString()) {
            throw ValidationException::withMessages(['date' => ['Choose today or a future date within the term, on or after the original lesson date.']]);
        }
        $seconds = $original->starts_at->diffInSeconds($original->ends_at, false);
        abort_if($seconds <= 0 || fmod($seconds, 60) !== 0.0, 409, 'The original lesson must have a positive whole-minute duration.');
        $duration = (int) ($seconds / 60);
        $interval = (int) config('timetable.interval_minutes');
        $opens = (int) config('timetable.start_minute');
        $closes = (int) config('timetable.end_minute');
        abort_if($interval < 1 || $closes <= $opens, 503, 'Teaching hours or start interval are not configured correctly.');
        $result = ['class_session_id' => $original->id, 'course_code' => $class->courseOffering->course->code,
            'class_type' => $class->class_type, 'tutor_number' => $class->tutor?->staff_number,
            'date' => $date, 'duration_minutes' => $duration, 'interval_minutes' => $interval,
            'academic_groups' => $class->academicGroups->map(fn ($group) => AcademicCode::forGroup($group))->values(),
            'options' => [], 'reason' => null];
        $holidays = AcademicHoliday::where('academic_term_id', $term->id)->whereDate('date', $date)->get();
        if ($holidays->isNotEmpty()) {
            return array_replace($result, ['reason' => 'The selected date is a public holiday.']);
        }
        // Only actual active calendars reserve resources. Simulate cancellation of this occurrence alone.
        $bookings = ClassSession::where('id', '!=', $original->id)->where('status', '!=', 'cancelled')
            ->where('starts_at', '<', $day->addDay())->where('ends_at', '>', $day)
            ->whereHas('timetableSlot.timetable', fn ($query) => $query->where('status', 'published'))
            ->with('timetableSlot.class.academicGroups')->get();
        $venues = Venue::where('venue_type', $class->required_venue_type)->where('access_type', 'all')->orderBy('code')->get();
        $closures = VenueUnavailability::whereIn('venue_id', $venues->modelKeys())
            ->where('starts_at', '<', $day->addDay())->where('ends_at', '>', $day)->get();
        for ($minute = $opens; $minute + $duration <= $closes; $minute += $interval) {
            $start = $day->addMinutes($minute);
            $end = $start->addMinutes($duration);
            // Do not offer a replacement overlapping the original, even if it is already cancelled.
            if ($start->lt($original->ends_at) && $end->gt($original->starts_at)) continue;
            $available = [];
            foreach ($venues as $venue) {
                $context = new DatedTimetableContext($original, $venue, $start, $bookings, $duration, $holidays, $closures);
                if ($this->pipeline->validate($context) === null) {
                    $available[] = ['id' => $venue->id, 'code' => $venue->code,
                        'venue_type' => $venue->venue_type, 'capacity' => $venue->capacity];
                }
            }
            if ($available !== []) {
                $result['options'][] = ['start_time' => $start->format('H:i'), 'end_time' => $end->format('H:i'), 'venues' => $available];
            }
        }
        if ($result['options'] === []) $result['reason'] = 'No replacement placement satisfies the scheduling constraints on this date.';

        return $result;
    }
}
