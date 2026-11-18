<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AcademicLevelCourse extends Model
{
    protected $table = 'academic_level_courses';

    protected $fillable = [
        'academic_level_id',
        'course_id',
        'requirement_type',
    ];

    protected function casts(): array
    {
        return [
            'academic_level_id' => 'integer',
            'course_id' => 'integer',
        ];
    }

    public function academicLevel(): BelongsTo
    {
        return $this->belongsTo(AcademicLevel::class, 'academic_level_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id');
    }
}

