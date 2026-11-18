<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClassSession extends Model
{
    protected $table = 'class_sessions';

    protected $fillable = [
        'timetable_slot_id',
        'session_date',
        'starts_at',
        'ends_at',
        'status',
        'venue_id',
        'replacement_for_session_id',
    ];

    protected function casts(): array
    {
        return [
            'timetable_slot_id' => 'integer',
            'venue_id' => 'integer',
            'replacement_for_session_id' => 'integer',
            'requires_replacement' => 'boolean',
            'cancelled_at' => 'datetime',
            'session_date' => 'date',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /** A replacement has its own venue; regular lessons retain their weekly slot venue. */
    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class);
    }

    public function replacement(): HasOne
    {
        return $this->hasOne(self::class, 'replacement_for_session_id');
    }

    public function changeRequests(): HasMany
    {
        return $this->hasMany(ClassSessionRequest::class);
    }

    public function timetableSlot(): BelongsTo
    {
        return $this->belongsTo(TimetableSlot::class, 'timetable_slot_id');
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class, 'class_session_id');
    }

    public function classReplacementRequests(): HasMany
    {
        return $this->hasMany(ClassReplacementRequest::class, 'class_session_id');
    }
}
