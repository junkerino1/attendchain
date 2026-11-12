<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TeachingClass extends Model
{
    protected $table = 'classes';

    protected $fillable = [
        'course_offering_id',
        'teacher_id',
        'class_code',
        'class_type',
        'duration_minutes',
        'sessions_per_week',
        'required_venue_type',
    ];

    protected function casts(): array
    {
        return [
            'course_offering_id' => 'integer',
            'teacher_id' => 'integer',
            'duration_minutes' => 'integer',
            'sessions_per_week' => 'integer',
        ];
    }

    public function courseOffering(): BelongsTo
    {
        return $this->belongsTo(CourseOffering::class, 'course_offering_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'teacher_id');
    }

    public function classGroups(): HasMany
    {
        return $this->hasMany(ClassGroup::class, 'class_id');
    }

    public function timetableSlots(): HasMany
    {
        return $this->hasMany(TimetableSlot::class, 'class_id');
    }

    public function academicGroups(): BelongsToMany
    {
        return $this->belongsToMany(AcademicGroup::class, 'class_groups', 'class_id', 'academic_group_id')
            ->withPivot(['id'])->withTimestamps();
    }
}

