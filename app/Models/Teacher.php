<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Teacher extends Model
{
    protected $table = 'teachers';

    protected $fillable = [
        'user_id',
        'faculty_id',
        'staff_number',
        'name',
    ];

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

    public function classes(): HasMany
    {
        return $this->hasMany(TeachingClass::class, 'teacher_id');
    }

    public function teacherAvailabilities(): HasMany
    {
        return $this->hasMany(TeacherAvailability::class, 'teacher_id');
    }

    public function teacherPreferences(): HasMany
    {
        return $this->hasMany(TeacherPreference::class);
    }

    public function eligibleCourses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'course_teacher')->withTimestamps();
    }

    public function classReplacementRequests(): HasMany
    {
        return $this->hasMany(ClassReplacementRequest::class, 'teacher_id');
    }
}
