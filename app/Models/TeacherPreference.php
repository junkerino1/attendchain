<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherPreference extends Model
{
    protected $fillable = [
        'teacher_id', 'academic_term_id', 'day_of_week', 'start_time', 'end_time',
    ];

    protected function casts(): array
    {
        return [
            'teacher_id' => 'integer',
            'academic_term_id' => 'integer',
            'day_of_week' => 'integer',
        ];
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function academicTerm(): BelongsTo
    {
        return $this->belongsTo(AcademicTerm::class);
    }
}
