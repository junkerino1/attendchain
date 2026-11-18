<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AcademicTerm extends Model
{
    protected $table = 'academic_terms';

    protected $fillable = [
        'code',
        'start_date',
        'end_date',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    public function academicGroups(): HasMany
    {
        return $this->hasMany(AcademicGroup::class, 'academic_term_id');
    }

    public function groupMemberships(): HasMany
    {
        return $this->hasMany(StudentGroup::class, 'academic_term_id');
    }

    public function courseOfferings(): HasMany
    {
        return $this->hasMany(CourseOffering::class, 'academic_term_id');
    }

    public function timetables(): HasMany
    {
        return $this->hasMany(Timetable::class, 'academic_term_id');
    }

    public function tutorPreferences(): HasMany
    {
        return $this->hasMany(TutorPreference::class);
    }
}
