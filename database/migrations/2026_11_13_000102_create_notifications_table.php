<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 5 - Parent Portal & Notification Management
 * Description: Migration for notifications table recording email (AWS SES) and in-app
 *              alerts for enrolment, low attendance, leave/replacement decisions, and login alerts.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recipient_user_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->foreignId('student_id')
                ->nullable()
                ->constrained('students')
                ->nullOnDelete();
            $table->foreignId('course_offering_id')
                ->nullable()
                ->constrained('course_offerings')
                ->nullOnDelete();
            // Deferred FK reference to Module 3 tables once leave_requests & class_replacement_requests are merged.
            $table->unsignedBigInteger('leave_request_id')->nullable()->index();
            $table->unsignedBigInteger('class_replacement_request_id')->nullable()->index();
            $table->enum('event_type', [
                'enrollment',
                'low_attendance',
                'leave_decision',
                'replacement_decision',
                'login_alert',
            ]);
            $table->enum('channel', ['email_ses', 'in_app', 'both'])->default('both');
            $table->string('recipient_email', 255);
            $table->string('subject', 255);
            $table->text('message');
            $table->json('metadata')->nullable();
            $table->enum('status', ['pending', 'sent', 'failed'])->default('pending');
            $table->string('ses_message_id', 255)->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['recipient_user_id', 'read_at'], 'notifications_recipient_read_idx');
            $table->index(['event_type', 'status'], 'notifications_event_status_idx');
            $table->index(['student_id', 'created_at'], 'notifications_student_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
