<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Course extends Model
{
    protected $table = 'courses';

    protected $fillable = [
        'code',
        'name',
        'faculty_id',
        'lecture_hours', 'tutorial_hours', 'practical_hours',
    ];

    protected function casts(): array
    {
        return ['lecture_hours' => 'float', 'tutorial_hours' => 'float', 'practical_hours' => 'float'];
    }

    /** Faculty responsible for offering this course. */
    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    public function academicLevelCourses(): HasMany
    {
        return $this->hasMany(AcademicLevelCourse::class, 'course_id');
    }

    public function courseOfferings(): HasMany
    {
        return $this->hasMany(CourseOffering::class, 'course_id');
    }

    public function academicLevels(): BelongsToMany
    {
        return $this->belongsToMany(AcademicLevel::class, 'academic_level_courses', 'course_id', 'academic_level_id')
            ->withPivot(['id', 'requirement_type'])->withTimestamps();
    }

    public function eligibletutors(): BelongsToMany
    {
        return $this->belongsToMany(Tutor::class, 'course_tutor')->withTimestamps();
    }
}
