<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Programme extends Model
{
    protected $table = 'programmes';

    protected $fillable = [
        'faculty_id',
        'code',
        'name',
    ];

    protected function casts(): array
    {
        return [
            'faculty_id' => 'integer',
        ];
    }

    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class, 'faculty_id');
    }

    public function cohorts(): HasMany
    {
        return $this->hasMany(Cohort::class, 'programme_id');
    }

    public function academicLevels(): HasMany
    {
        return $this->hasMany(AcademicLevel::class, 'programme_id');
    }
}

