<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Venue extends Model
{
    protected $table = 'venues';

    protected $fillable = [
        'code',
        'venue_type',
        'capacity',
        'access_type',
        'latitude',
        'longitude',
        'geofence_radius_meters',
    ];

    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
            'latitude' => 'float',
            'longitude' => 'float',
            'geofence_radius_meters' => 'integer',
        ];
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
