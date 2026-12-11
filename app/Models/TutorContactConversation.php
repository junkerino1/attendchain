<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TutorContactConversation extends Model
{
    protected $table = 'student_tutor_conversations';

    protected $fillable = ['student_user_id', 'tutor_user_id', 'student_id', 'teaching_class_id'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function teachingClass(): BelongsTo
    {
        return $this->belongsTo(TeachingClass::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TutorContactMessage::class, 'conversation_id');
    }
}
