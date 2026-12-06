<?php

/** Author: LIM SHEREEN (2509846) | M2 central resolution mutex and student attempt counters. */
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_check_in_guards', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->string('guard_key', 120)->primary();
            $table->unsignedInteger('failures')->default(0);
            $table->unsignedBigInteger('minute_bucket')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_check_in_guards');
    }
};
