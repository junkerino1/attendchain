<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management
 * Description: Migration for leave_requests table tracking student leave applications,
 *              supporting document references, Faculty Admin review decisions, and Module 2 attendance sync.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->string('reference_code', 40)->unique();
            $table->foreignId('student_id')
                ->constrained('students')
                ->cascadeOnDelete();
            $table->foreignId('academic_term_id')
                ->nullable()
                ->constrained('academic_terms')
                ->nullOnDelete();
            $table->foreignId('course_offering_id')
                ->nullable()
                ->constrained('course_offerings')
                ->nullOnDelete();
            $table->foreignId('class_session_id')
                ->nullable()
                ->constrained('class_sessions')
                ->nullOnDelete();
            $table->enum('leave_type', [
                'medical',
                'compassionate',
                'academic_event',
                'personal',
                'other',
            ]);
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedSmallInteger('total_days');
            $table->text('reason');
            $table->string('attachment_name', 255)->nullable();
            $table->string('attachment_reference', 255)->nullable();
            $table->enum('status', [
                'pending',
                'approved',
                'rejected',
                'cancelled',
            ])->default('pending');
            $table->foreignId('reviewed_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->text('review_remarks')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('attendance_synced_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'status'], 'leave_requests_student_status_idx');
            $table->index(['academic_term_id', 'status'], 'leave_requests_term_status_idx');
            $table->index(['course_offering_id', 'status'], 'leave_requests_offering_status_idx');
            $table->index(['start_date', 'end_date'], 'leave_requests_dates_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_requests');
    }
};
