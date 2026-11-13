<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 - Academic Analytics
 * Description: Migration for analytics_alert_policies table storing configurable
 *              low-attendance thresholds, late thresholds, and cooldown rules per term.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_alert_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_term_id')
                ->nullable()
                ->constrained('academic_terms')
                ->nullOnDelete();
            $table->decimal('min_attendance_percentage', 5, 2)->default(80.00);
            $table->unsignedSmallInteger('late_warning_threshold')->default(3);
            $table->unsignedSmallInteger('alert_cooldown_days')->default(7);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique('academic_term_id', 'analytics_alert_policies_term_unique');
            $table->index(['is_active', 'academic_term_id'], 'analytics_alert_policies_active_term_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_alert_policies');
    }
};
