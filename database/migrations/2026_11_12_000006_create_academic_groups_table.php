<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cohort_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_level_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_term_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('group_number');
            $table->unique(['cohort_id', 'academic_level_id', 'academic_term_id', 'group_number'], 'academic_groups_identity_unique');
            // Referenced by the composite membership FK below.
            $table->unique(['id', 'academic_term_id'], 'academic_groups_id_term_unique');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_groups');
    }
};

