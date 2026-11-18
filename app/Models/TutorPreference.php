<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TutorPreference extends Model
{
    protected $fillable = [
        'tutor_id', 'academic_term_id', 'day_of_week', 'start_time', 'end_time',
    ];

    protected function casts(): array
    {
        return [
            'tutor_id' => 'integer',
            'academic_term_id' => 'integer',
            'day_of_week' => 'integer',
        ];
    }

    public function tutor(): BelongsTo
    {
        return $this->belongsTo(Tutor::class);
    }

    public function academicTerm(): BelongsTo
    {
        return $this->belongsTo(AcademicTerm::class);
    }
}
