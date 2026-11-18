<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourseOfferingLevel extends Model
{
    protected $table = 'course_offering_levels';

    protected $fillable = [
        'course_offering_id',
        'academic_level_id',
    ];

    protected function casts(): array
    {
        return [
            'course_offering_id' => 'integer',
            'academic_level_id' => 'integer',
        ];
    }

    public function courseOffering(): BelongsTo
    {
        return $this->belongsTo(CourseOffering::class, 'course_offering_id');
    }

    public function academicLevel(): BelongsTo
    {
        return $this->belongsTo(AcademicLevel::class, 'academic_level_id');
    }
}

