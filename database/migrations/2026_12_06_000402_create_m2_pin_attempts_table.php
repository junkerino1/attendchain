<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_pin_attempts', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('attendance_window_id')->constrained('attendance_windows')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('minute_bucket');
            $table->unsignedInteger('failures')->default(0);
            $table->unique(['attendance_window_id', 'user_id', 'minute_bucket'], 'm2_pin_attempt_scope_unique');
            $table->index(['attendance_window_id', 'minute_bucket'], 'm2_pin_window_minute_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_pin_attempts');
    }
};
