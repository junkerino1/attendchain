<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Require an explicit access decision before removing the faculty link.
        if (DB::table('venues')->where('access_type', '!=', 'all')->exists()) {
            throw new RuntimeException('Resolve faculty-only venue access before removing venue faculty IDs.');
        }

        Schema::table('venues', function (Blueprint $table) {
            $table->dropForeign(['faculty_id']);
        });
        Schema::table('venues', function (Blueprint $table) {
            $table->dropColumn('faculty_id');
            $table->enum('access_type', ['all', 'faculty_only'])->default('all')->change();
        });
    }

    public function down(): void
    {
        // Former faculty IDs cannot be inferred after removal.
        Schema::table('venues', function (Blueprint $table) {
            $table->foreignId('faculty_id')->nullable()->constrained()->restrictOnDelete();
        });
    }
};
