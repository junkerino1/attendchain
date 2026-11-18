<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassGroup extends Model
{
    protected $table = 'class_groups';

    protected $fillable = [
        'class_id',
        'academic_group_id',
    ];

    protected function casts(): array
    {
        return [
            'class_id' => 'integer',
            'academic_group_id' => 'integer',
        ];
    }

    public function class(): BelongsTo
    {
        return $this->belongsTo(TeachingClass::class, 'class_id');
    }

    public function academicGroup(): BelongsTo
    {
        return $this->belongsTo(AcademicGroup::class, 'academic_group_id');
    }
}

