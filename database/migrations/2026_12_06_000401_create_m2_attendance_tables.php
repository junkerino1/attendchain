<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_windows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('class_session_id')->unique()->constrained('class_sessions')->restrictOnDelete();
            $table->enum('state', ['not_opened', 'open', 'closed'])->default('not_opened');
            $table->foreignId('assigned_tutor_id')->constrained('tutors')->restrictOnDelete();
            $table->foreignId('assigned_tutor_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('scheduled_starts_at');
            $table->dateTime('scheduled_ends_at');
            $table->string('schedule_timezone', 40);
            $table->string('schedule_semantics', 30);
            $table->dateTime('correction_deadline_at');
            $table->dateTime('first_opened_at')->nullable();
            $table->foreignId('opened_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('late_deadline_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->foreignId('closed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('close_reason', 1000)->nullable();
            $table->dateTime('roster_frozen_at')->nullable();
            $table->dateTime('finalized_at')->nullable();
            $table->string('pin_hash')->nullable();
            $table->text('pin_ciphertext')->nullable();
            $table->unsignedInteger('pin_version')->default(0);
            $table->unsignedInteger('credential_version')->default(0);
            $table->dateTime('suspended_at')->nullable();
            $table->string('suspension_reason', 1000)->nullable();
            $table->timestamps();
            // Composite target permits a DB-enforced window/session pair below.
            $table->unique(['id', 'class_session_id'], 'm2_windows_id_session_unique');
            $table->index(['state', 'scheduled_ends_at'], 'm2_windows_expiry_index');
        });

        Schema::create('attendance_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('attendance_window_id');
            $table->foreignId('class_session_id')->constrained('class_sessions')->restrictOnDelete();
            $table->foreign(['attendance_window_id', 'class_session_id'], 'm2_records_window_session_fk')
                ->references(['id', 'class_session_id'])->on('attendance_windows')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('student_group_id')->constrained('student_group')->restrictOnDelete();
            $table->foreignId('academic_group_id')->constrained('academic_groups')->restrictOnDelete();
            $table->foreignId('faculty_id')->constrained('faculties')->restrictOnDelete();
            $table->json('academic_snapshot');
            $table->enum('outcome', ['present', 'late', 'absent', 'excused'])->nullable();
            $table->enum('verification_status', ['pending', 'verified'])->default('pending');
            $table->enum('recording_method', ['qr', 'pin', 'manual', 'automatic', 'leave'])->nullable();
            $table->dateTime('checked_in_at')->nullable();
            $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('recorded_at')->nullable();
            $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('verified_at')->nullable();
            $table->foreignId('leave_request_id')->nullable()->constrained('leave_requests')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['student_id', 'class_session_id'], 'm2_student_session_unique');
            $table->unique(['id', 'attendance_window_id'], 'm2_records_id_window_unique');
            $table->index(['attendance_window_id', 'outcome', 'verification_status'], 'm2_records_roster_index');
            $table->index(['student_id', 'created_at'], 'm2_records_history_index');
        });

        Schema::create('attendance_record_changes', function (Blueprint $table): void {
            $table->id();
            $table->uuid('event_id')->unique();
            $table->foreignId('attendance_window_id')->constrained('attendance_windows')->restrictOnDelete();
            $table->foreignId('attendance_record_id')->nullable();
            $table->foreign(['attendance_record_id', 'attendance_window_id'], 'm2_changes_record_window_fk')
                ->references(['id', 'attendance_window_id'])->on('attendance_records')->restrictOnDelete();
            $table->uuid('operation_id')->index();
            $table->string('event_type', 80);
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->enum('actor_type', ['human', 'system']);
            $table->json('before_values')->nullable();
            $table->json('after_values');
            $table->text('reason')->nullable();
            $table->foreignId('leave_request_id')->nullable()->constrained('leave_requests')->restrictOnDelete();
            $table->dateTime('occurred_at');
            $table->enum('audit_delivery_status', ['pending', 'delivered', 'failed'])->default('pending');
            // Optional external M6 reference; avoids requiring the newer M6 schema to migrate M2.
            $table->unsignedBigInteger('audit_log_id')->nullable()->index();
            $table->unsignedInteger('attempts')->default(0);
            $table->dateTime('next_attempt_at')->nullable();
            $table->string('delivery_error', 500)->nullable();
            $table->timestamps();
            $table->index(['audit_delivery_status', 'next_attempt_at'], 'm2_changes_delivery_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_record_changes');
        Schema::dropIfExists('attendance_records');
        Schema::dropIfExists('attendance_windows');
    }
};
