<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_tutor', function (Blueprint $table) {
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tutor_id')->constrained()->cascadeOnDelete();
            $table->primary(['course_id', 'tutor_id']);
            $table->timestamps();
        });
        Schema::table('course_offerings', function (Blueprint $table) {
            // Existing tutor IDs may be sample values. Staff must be confirmed explicitly.
            $table->timestamp('staff_assigned_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('course_offerings', function (Blueprint $table) {
            $table->dropColumn('staff_assigned_at');
        });
        Schema::dropIfExists('course_tutor');
    }
};
