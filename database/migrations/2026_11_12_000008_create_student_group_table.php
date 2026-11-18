<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_group', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_group_id');
            $table->foreignId('academic_term_id')->constrained()->restrictOnDelete();
            $table->unique(['student_id', 'academic_term_id'], 'student_group_student_term_unique');
            // Ensures membership and academic group belong to the same term.
            $table->foreign(['academic_group_id', 'academic_term_id'], 'student_group_group_term_fk')
                ->references(['id', 'academic_term_id'])->on('academic_groups')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_group');
    }
};

