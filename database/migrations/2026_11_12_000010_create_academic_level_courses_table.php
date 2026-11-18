<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_level_courses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_level_id')->constrained()->restrictOnDelete();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->enum('requirement_type', ['compulsory', 'elective'])->default('compulsory');
            $table->unique(['academic_level_id', 'course_id'], 'academic_level_courses_pair_unique');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_level_courses');
    }
};

