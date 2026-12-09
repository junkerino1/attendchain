<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Preserve existing assignments and the FK while allowing new classes to await staffing. */
    public function up(): void
    {
        Schema::table('classes', fn (Blueprint $table) => $table->unsignedBigInteger('tutor_id')->nullable()->change());
    }

    /** Refuse to erase unassigned classes or invent tutor assignments during rollback. */
    public function down(): void
    {
        if (DB::table('classes')->whereNull('tutor_id')->exists()) {
            throw new RuntimeException('Assign all class tutors before rolling back the nullable tutor migration.');
        }
        Schema::table('classes', fn (Blueprint $table) => $table->unsignedBigInteger('tutor_id')->nullable(false)->change());
    }
};
