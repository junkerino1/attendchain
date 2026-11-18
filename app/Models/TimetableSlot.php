<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TimetableSlot extends Model
{
    protected $table = 'timetable_slots';

    protected $fillable = [
        'timetable_id',
        'class_id',
        'venue_id',
        'day_of_week',
        'start_time',
        'end_time',
        'is_locked',
    ];

    protected function casts(): array
    {
        return [
            'timetable_id' => 'integer',
            'class_id' => 'integer',
            'venue_id' => 'integer',
            'day_of_week' => 'integer',
            'is_locked' => 'boolean',
        ];
    }

    public function timetable(): BelongsTo
    {
        return $this->belongsTo(Timetable::class, 'timetable_id');
    }

    public function class(): BelongsTo
    {
        return $this->belongsTo(TeachingClass::class, 'class_id');
    }

    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class, 'venue_id');
    }

    public function classSessions(): HasMany
    {
        return $this->hasMany(ClassSession::class, 'timetable_slot_id');
    }
}

