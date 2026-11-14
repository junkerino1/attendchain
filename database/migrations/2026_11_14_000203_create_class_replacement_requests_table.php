<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management
 * Description: Migration for class_replacement_requests table tracking tutor replacement
 *              requests for ClassSessions, conflict flags, and Faculty Admin approval decisions.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_replacement_requests', function (Blueprint $table) {
            $table->id();
            $table->string('reference_code', 40)->unique();
            $table->foreignId('class_session_id')
                ->constrained('class_sessions')
                ->cascadeOnDelete();
            $table->foreignId('replacement_session_id')
                ->nullable()
                ->constrained('class_sessions')
                ->nullOnDelete();
            $table->foreignId('teacher_id')
                ->constrained('teachers')
                ->cascadeOnDelete();
            $table->foreignId('course_offering_id')
                ->nullable()
                ->constrained('course_offerings')
                ->nullOnDelete();
            $table->foreignId('proposed_venue_id')
                ->nullable()
                ->constrained('venues')
                ->nullOnDelete();
            $table->date('proposed_date');
            $table->time('proposed_start_time');
            $table->time('proposed_end_time');
            $table->text('reason');
            $table->enum('status', [
                'pending',
                'approved',
                'rejected',
                'cancelled',
            ])->default('pending');
            $table->boolean('has_venue_conflict')->default(false);
            $table->boolean('has_tutor_conflict')->default(false);
            $table->foreignId('reviewed_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->text('review_remarks')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['teacher_id', 'status'], 'class_rep_teacher_status_idx');
            $table->index(['class_session_id', 'status'], 'class_rep_session_status_idx');
            $table->index(['course_offering_id', 'status'], 'class_rep_offering_status_idx');
            $table->index(['proposed_date', 'proposed_venue_id'], 'class_rep_date_venue_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_replacement_requests');
    }
};
