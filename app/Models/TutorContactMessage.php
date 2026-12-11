<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TutorContactMessage extends Model
{
    protected $table = 'student_tutor_messages';

    protected $fillable = ['sender_user_id', 'client_message_id', 'body'];
}
