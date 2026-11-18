<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cohort extends Model
{
    protected $table = 'cohorts';

    protected $fillable = [
        'programme_id',
        'intake_code',
    ];

    protected function casts(): array
    {
        return [
            'programme_id' => 'integer',
        ];
    }

    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class, 'programme_id');
    }

    public function academicGroups(): HasMany
    {
        return $this->hasMany(AcademicGroup::class, 'cohort_id');
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class, 'cohort_id');
    }
}

