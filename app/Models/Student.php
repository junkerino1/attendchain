<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Student extends Model
{
    protected $table = 'students';

    protected $fillable = [
        'user_id',
        'cohort_id',
        'student_number',
    ];

    protected $appends = ['name'];

    /** Use the account name, with the institutional number for unlinked profiles. */
    public function getNameAttribute(): string
    {
        return $this->user?->name ?? $this->student_number;
    }

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'cohort_id' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Parent accounts with an approved link to this student. */
    public function parents(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'parent_student', 'student_id', 'parent_user_id')
            ->withTimestamps();
    }

    public function cohort(): BelongsTo
    {
        return $this->belongsTo(Cohort::class, 'cohort_id');
    }

    public function groupMemberships(): HasMany
    {
        return $this->hasMany(StudentGroup::class, 'student_id');
    }

    public function academicGroups(): BelongsToMany
    {
        return $this->belongsToMany(AcademicGroup::class, 'student_group', 'student_id', 'academic_group_id')
            ->withPivot(['id', 'academic_term_id'])->withTimestamps();
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class, 'student_id');
    }

    public function leaveQuotas(): HasMany
    {
        return $this->hasMany(LeaveQuota::class, 'student_id');
    }
}
