<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('timetables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_term_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->enum('status', ['draft', 'published', 'archived'])->default('draft');
            $table->unique(['academic_term_id', 'version']);
            // Publish in a transaction locking the academic term row.
            $table->index(['academic_term_id', 'status']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timetables');
    }
};

