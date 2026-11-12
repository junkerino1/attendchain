<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Venue extends Model
{
    protected $table = 'venues';

    protected $fillable = [
        'faculty_id',
        'code',
        'venue_type',
        'capacity',
        'access_type',
    ];

    protected function casts(): array
    {
        return [
            'faculty_id' => 'integer',
            'capacity' => 'integer',
        ];
    }

    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class, 'faculty_id');
    }

    public function venueUnavailabilities(): HasMany
    {
        return $this->hasMany(VenueUnavailability::class, 'venue_id');
    }

    public function timetableSlots(): HasMany
    {
        return $this->hasMany(TimetableSlot::class, 'venue_id');
    }
}

