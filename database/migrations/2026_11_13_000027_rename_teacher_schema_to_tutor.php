<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tables = [
            'teachers' => 'tutors',
            'teacher_availabilities' => 'tutor_availabilities',
            'teacher_preferences' => 'tutor_preferences',
            'course_teacher' => 'course_tutor',
        ];

        // Check for conflicting names before running any MySQL DDL.
        foreach ($tables as $old => $new) {
            if (Schema::hasTable($old) === Schema::hasTable($new)) {
                throw new RuntimeException("Expected exactly one of {$old} and {$new}.");
            }
        }
        foreach (['classes', ...array_values(array_slice($tables, 1))] as $new) {
            $old = array_search($new, $tables, true);
            $table = Schema::hasTable($new) ? $new : $old;
            if ($table === false || Schema::hasColumn($table, 'teacher_id') === Schema::hasColumn($table, 'tutor_id')) {
                throw new RuntimeException("Expected exactly one tutor reference column for {$new}.");
            }
        }

        // Native renames preserve data, indexes, and foreign key relationships.
        foreach ($tables as $old => $new) {
            if (Schema::hasTable($old)) {
                Schema::rename($old, $new);
            }
        }
        foreach (['classes', 'tutor_availabilities', 'tutor_preferences', 'course_tutor'] as $table) {
            if (Schema::hasColumn($table, 'teacher_id')) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->renameColumn('teacher_id', 'tutor_id'));
            }
        }
    }

    public function down(): void
    {
        // Earlier migration files already expect tutor names. Reversing them here
        // would break fresh installations and cannot restore a mixed starting state.
        throw new RuntimeException('This schema reconciliation is irreversible. Restore a backup to revert.');
    }
};
