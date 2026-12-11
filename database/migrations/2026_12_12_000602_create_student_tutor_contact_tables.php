<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_tutor_conversations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('tutor_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('teaching_class_id')->constrained('classes')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['student_user_id', 'student_id', 'teaching_class_id', 'tutor_user_id'], 'student_tutor_participants_unique');
            $table->index(['tutor_user_id', 'updated_at']);
        });

        Schema::create('student_tutor_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversation_id')->constrained('student_tutor_conversations')->cascadeOnDelete();
            $table->foreignId('sender_user_id')->constrained('users')->cascadeOnDelete();
            $table->uuid('client_message_id');
            $table->text('body');
            $table->timestamps();
            $table->unique(['conversation_id', 'sender_user_id', 'client_message_id'], 'student_tutor_message_unique');
            $table->index(['conversation_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_tutor_messages');
        Schema::dropIfExists('student_tutor_conversations');
    }
};
