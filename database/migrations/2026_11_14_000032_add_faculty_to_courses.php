<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            // Legacy courses remain unassigned until their owning faculty is confirmed.
            // The course API requires faculty_code for every new course.
            $table->foreignId('faculty_id')->nullable()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('courses', fn (Blueprint $table) => $table->dropForeign(['faculty_id']));
        Schema::table('courses', fn (Blueprint $table) => $table->dropColumn('faculty_id'));
    }
};
