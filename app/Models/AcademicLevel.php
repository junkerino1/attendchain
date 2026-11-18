<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AcademicLevel extends Model
{
    protected $table = 'academic_levels';

    protected $fillable = [
        'programme_id',
        'year_number',
        'semester_number',
    ];

    protected function casts(): array
    {
        return [
            'programme_id' => 'integer',
            'year_number' => 'integer',
            'semester_number' => 'integer',
        ];
    }

    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class, 'programme_id');
    }

    public function academicGroups(): HasMany
    {
        return $this->hasMany(AcademicGroup::class, 'academic_level_id');
    }

    public function academicLevelCourses(): HasMany
    {
        return $this->hasMany(AcademicLevelCourse::class, 'academic_level_id');
    }

    public function courseOfferingLevels(): HasMany
    {
        return $this->hasMany(CourseOfferingLevel::class, 'academic_level_id');
    }

    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'academic_level_courses', 'academic_level_id', 'course_id')
            ->withPivot(['id', 'requirement_type'])->withTimestamps();
    }

    public function courseOfferings(): BelongsToMany
    {
        return $this->belongsToMany(CourseOffering::class, 'course_offering_levels', 'academic_level_id', 'course_offering_id')
            ->withPivot(['id'])->withTimestamps();
    }
}

