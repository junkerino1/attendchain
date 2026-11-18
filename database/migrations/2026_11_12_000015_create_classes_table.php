<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_offering_id')->constrained()->restrictOnDelete();
            // Required: the tutor is assigned before timetable generation.
            $table->foreignId('tutor_id')->constrained()->restrictOnDelete();
            $table->string('class_code', 50);
            $table->enum('class_type', ['lecture', 'tutorial', 'practical']);
            $table->unsignedSmallInteger('duration_minutes');
            $table->unsignedSmallInteger('sessions_per_week')->default(1);
            $table->enum('required_venue_type', ['hall', 'classroom', 'lab']);
            $table->unique(['course_offering_id', 'class_code']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classes');
    }
};

