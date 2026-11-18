<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AcademicGroup extends Model
{
    protected $table = 'academic_groups';

    protected $fillable = [
        'cohort_id',
        'academic_level_id',
        'academic_term_id',
        'group_number',
    ];

    protected function casts(): array
    {
        return [
            'cohort_id' => 'integer',
            'academic_level_id' => 'integer',
            'academic_term_id' => 'integer',
            'group_number' => 'integer',
        ];
    }

    public function cohort(): BelongsTo
    {
        return $this->belongsTo(Cohort::class, 'cohort_id');
    }

    public function academicLevel(): BelongsTo
    {
        return $this->belongsTo(AcademicLevel::class, 'academic_level_id');
    }

    public function academicTerm(): BelongsTo
    {
        return $this->belongsTo(AcademicTerm::class, 'academic_term_id');
    }

    public function groupMemberships(): HasMany
    {
        return $this->hasMany(StudentGroup::class, 'academic_group_id');
    }

    public function classGroups(): HasMany
    {
        return $this->hasMany(ClassGroup::class, 'academic_group_id');
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'student_group', 'academic_group_id', 'student_id')
            ->withPivot(['id', 'academic_term_id'])->withTimestamps();
    }

    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(TeachingClass::class, 'class_groups', 'academic_group_id', 'class_id')
            ->withPivot(['id'])->withTimestamps();
    }
}

