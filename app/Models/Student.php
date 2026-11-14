<?php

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
        'name',
    ];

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

