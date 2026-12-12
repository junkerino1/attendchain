<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tutor extends Model
{
    protected $table = 'tutors';

    protected $fillable = [
        'user_id',
        'faculty_id',
        'staff_number',
    ];

    protected $appends = ['name'];

    /** Use the account name, with the institutional number for unlinked profiles. */
    public function getNameAttribute(): string
    {
        return $this->user?->name ?? $this->staff_number;
    }

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'faculty_id' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class, 'faculty_id');
    }

    public function scopeTeachingInFaculty(Builder $query, int $facultyId): Builder
    {
        return $query->whereHas('classes.courseOffering.course', fn ($course) => $course->where('faculty_id', $facultyId));
    }

    public function classes(): HasMany
    {
        return $this->hasMany(TeachingClass::class, 'tutor_id');
    }

    public function tutorAvailabilities(): HasMany
    {
        return $this->hasMany(TutorAvailability::class, 'tutor_id');
    }

    public function tutorPreferences(): HasMany
    {
        return $this->hasMany(TutorPreference::class);
    }

    public function eligibleCourses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'course_tutor')->withTimestamps();
    }

    public function classReplacementRequests(): HasMany
    {
        return $this->hasMany(ClassReplacementRequest::class, 'teacher_id');
    }
}
