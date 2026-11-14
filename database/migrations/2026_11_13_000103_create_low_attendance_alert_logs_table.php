<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 & Module 5 Integration
 * Description: Migration for low_attendance_alert_logs table preventing duplicate warning
 *              alerts within the configured cooldown window per student, course offering, and term.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('low_attendance_alert_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')
                ->constrained('students')
                ->cascadeOnDelete();
            $table->foreignId('course_offering_id')
                ->constrained('course_offerings')
                ->cascadeOnDelete();
            $table->foreignId('academic_term_id')
                ->constrained('academic_terms')
                ->cascadeOnDelete();
            $table->foreignId('notification_id')
                ->nullable()
                ->constrained('notifications')
                ->nullOnDelete();
            $table->decimal('attendance_percentage', 5, 2);
            $table->unsignedSmallInteger('late_count')->default(0);
            $table->unsignedSmallInteger('absent_count')->default(0);
            $table->timestamp('triggered_at');
            $table->timestamps();

            $table->index(
                ['student_id', 'course_offering_id', 'academic_term_id', 'triggered_at'],
                'low_att_dedup_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('low_attendance_alert_logs');
    }
};
