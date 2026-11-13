<?php

namespace App\Models;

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
}
