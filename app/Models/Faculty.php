<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Faculty extends Model
{
    protected $table = 'faculties';

    protected $fillable = [
        'code',
        'name',
    ];

    public function programmes(): HasMany
    {
        return $this->hasMany(Programme::class, 'faculty_id');
    }

    public function tutors(): HasMany
    {
        return $this->hasMany(Tutor::class, 'faculty_id');
    }

    public function courses(): HasMany
    {
        return $this->hasMany(Course::class);
    }
}
