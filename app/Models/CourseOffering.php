<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CourseOffering extends Model
{
    protected $table = 'course_offerings';

    protected $fillable = [
        'course_id',
        'academic_term_id',
        'offering_code',
    ];

    protected function casts(): array
    {
        return [
            'course_id' => 'integer',
            'academic_term_id' => 'integer',
            'staff_assigned_at' => 'datetime',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id');
    }

    public function academicTerm(): BelongsTo
    {
        return $this->belongsTo(AcademicTerm::class, 'academic_term_id');
    }

    public function courseOfferingLevels(): HasMany
    {
        return $this->hasMany(CourseOfferingLevel::class, 'course_offering_id');
    }

    public function classes(): HasMany
    {
        return $this->hasMany(TeachingClass::class, 'course_offering_id');
    }

    public function academicLevels(): BelongsToMany
    {
        return $this->belongsToMany(AcademicLevel::class, 'course_offering_levels', 'course_offering_id', 'academic_level_id')
            ->withPivot(['id'])->withTimestamps();
    }
}
