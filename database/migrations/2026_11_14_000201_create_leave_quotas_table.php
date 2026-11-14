<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management
 * Description: Migration for leave_quotas table storing term-default and per-student
 *              leave quota policies, used days, pending days, and category caps.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_quotas', function (Blueprint $table) {
            $table->id();
            // Nullable student_id: NULL represents the academic term default quota policy;
            // non-null represents an individual student's quota ledger/override for that term.
            $table->foreignId('student_id')
                ->nullable()
                ->constrained('students')
                ->cascadeOnDelete();
            $table->foreignId('academic_term_id')
                ->nullable()
                ->constrained('academic_terms')
                ->cascadeOnDelete();
            $table->unsignedSmallInteger('annual_limit')->default(10);
            $table->unsignedSmallInteger('medical_limit')->default(14);
            $table->unsignedSmallInteger('emergency_limit')->default(5);
            $table->unsignedSmallInteger('used_days')->default(0);
            $table->unsignedSmallInteger('pending_days')->default(0);
            $table->unsignedSmallInteger('carry_forward_days')->default(0);
            $table->boolean('is_active')->default(true);
            $table->string('remarks', 255)->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'academic_term_id'], 'leave_quotas_student_term_unique');
            $table->index(['academic_term_id', 'is_active'], 'leave_quotas_term_active_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_quotas');
    }
};
