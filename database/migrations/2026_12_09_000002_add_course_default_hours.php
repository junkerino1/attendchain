<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            foreach (['lecture', 'tutorial', 'practical'] as $type) $table->decimal($type.'_hours', 3, 1)->nullable();
        });
        // Existing classes remain unchanged. Seed defaults from the earliest existing class of each type.
        DB::table('courses')->orderBy('id')->chunkById(100, function ($courses) {
            foreach ($courses as $course) {
                $classes = DB::table('classes')->join('course_offerings', 'course_offerings.id', '=', 'classes.course_offering_id')
                    ->where('course_offerings.course_id', $course->id)->orderBy('classes.id')->get(['class_type', 'duration_minutes']);
                if ($classes->isEmpty()) continue; // Unknown legacy defaults must be configured explicitly.
                $defaults = [];
                foreach (['lecture', 'tutorial', 'practical'] as $type) {
                    $defaults[$type.'_hours'] = ($classes->firstWhere('class_type', $type)?->duration_minutes ?? 0) / 60;
                }
                DB::table('courses')->where('id', $course->id)->update($defaults);
            }
        });
    }

    public function down(): void
    {
        Schema::table('courses', fn (Blueprint $table) => $table->dropColumn(['lecture_hours', 'tutorial_hours', 'practical_hours']));
    }
};
