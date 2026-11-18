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
        if (! Schema::hasTable('session_schedule_locks')) {
            Schema::create('session_schedule_locks', function (Blueprint $table) {
                $table->unsignedTinyInteger('id')->primary();
            });
        }
        DB::table('session_schedule_locks')->insertOrIgnore(['id' => 1]);
        if (! Schema::hasTable('academic_holidays')) {
            Schema::create('academic_holidays', function (Blueprint $table) {
                $table->id();
                $table->foreignId('academic_term_id')->constrained()->restrictOnDelete();
                $table->date('date');
                $table->string('reason', 1000);
                $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
                $table->timestamps();
                $table->unique(['academic_term_id', 'date']);
            });
        }
        Schema::table('class_sessions', fn (Blueprint $table) =>
            $table->enum('status', ['scheduled', 'completed', 'cancelled', 'replacement'])->default('scheduled')->change());
        // MySQL commits DDL immediately, so each operation must also work after a partial run.
        $columns = [
            'venue_id' => fn (Blueprint $table) => $table->foreignId('venue_id')->nullable(),
            'replacement_for_session_id' => fn (Blueprint $table) => $table->foreignId('replacement_for_session_id')->nullable(),
            'requires_replacement' => fn (Blueprint $table) => $table->boolean('requires_replacement')->default(false),
            'cancellation_reason' => fn (Blueprint $table) => $table->text('cancellation_reason')->nullable(),
            'cancelled_by' => fn (Blueprint $table) => $table->foreignId('cancelled_by')->nullable(),
            'cancelled_at' => fn (Blueprint $table) => $table->timestamp('cancelled_at')->nullable(),
            'occurrence_key' => fn (Blueprint $table) => $table->string('occurrence_key', 100)->nullable(),
        ];
        foreach ($columns as $column => $definition) {
            if (! Schema::hasColumn('class_sessions', $column)) {
                Schema::table('class_sessions', $definition);
            }
        }
        foreach (['venue_id' => 'venues', 'replacement_for_session_id' => 'class_sessions', 'cancelled_by' => 'users'] as $column => $target) {
            if (! collect(Schema::getForeignKeys('class_sessions'))->contains(fn ($key) => $key['columns'] === [$column])) {
                Schema::table('class_sessions', fn (Blueprint $table) =>
                    $table->foreign($column)->references('id')->on($target)->restrictOnDelete());
            }
        }
        foreach (['replacement_for_session_id', 'occurrence_key'] as $column) {
            if (! Schema::hasIndex('class_sessions', [$column], 'unique')) {
                Schema::table('class_sessions', fn (Blueprint $table) => $table->unique($column));
            }
        }
        DB::table('class_sessions')->whereNull('replacement_for_session_id')->whereNull('occurrence_key')->orderBy('id')->chunkById(250, function ($sessions) {
            foreach ($sessions as $session) {
                DB::table('class_sessions')->where('id', $session->id)->update([
                    'occurrence_key' => $session->timetable_slot_id.':'.substr($session->session_date, 0, 10),
                ]);
            }
        });
        // A replacement may share a date with a regular occurrence of the same class.
        // The old composite unique index also supports the slot FK in MySQL.
        // Give that FK a standalone index before removing the composite index.
        if (! Schema::hasIndex('class_sessions', 'class_sessions_slot_fk_index')) {
            Schema::table('class_sessions', fn (Blueprint $table) => $table->index('timetable_slot_id', 'class_sessions_slot_fk_index'));
        }
        if (Schema::hasIndex('class_sessions', 'class_sessions_timetable_slot_id_session_date_unique')) {
            Schema::table('class_sessions', fn (Blueprint $table) => $table->dropUnique(['timetable_slot_id', 'session_date']));
        }
        if (! Schema::hasTable('class_session_requests')) {
            Schema::create('class_session_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('class_session_id')->constrained()->restrictOnDelete();
                $table->enum('type', ['cancellation', 'replacement']);
                $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
                $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
                $table->string('reason', 1000);
                $table->foreignId('venue_id')->nullable()->constrained()->restrictOnDelete();
                $table->dateTime('starts_at')->nullable();
                $table->dateTime('ends_at')->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->string('review_reason', 1000)->nullable();
                $table->foreignId('result_session_id')->nullable()->constrained('class_sessions')->restrictOnDelete();
                $table->timestamps();
                $table->index(['class_session_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        if (DB::table('class_sessions')->whereNotNull('replacement_for_session_id')->exists()
            || DB::table('class_session_requests')->exists() || DB::table('academic_holidays')->exists()) {
            throw new RuntimeException('Replacement history exists. Restore a backup to revert this migration.');
        }
        Schema::dropIfExists('class_session_requests');
        Schema::dropIfExists('academic_holidays');
        Schema::table('class_sessions', function (Blueprint $table) {
            $table->dropForeign(['venue_id']);
            $table->dropForeign(['replacement_for_session_id']);
            $table->dropForeign(['cancelled_by']);
            $table->dropUnique(['replacement_for_session_id']);
            $table->dropUnique(['occurrence_key']);
        });
        Schema::table('class_sessions', function (Blueprint $table) {
            $table->dropColumn(['venue_id', 'replacement_for_session_id', 'requires_replacement',
                'cancellation_reason', 'cancelled_by', 'cancelled_at', 'occurrence_key']);
            $table->unique(['timetable_slot_id', 'session_date']);
            $table->enum('status', ['scheduled', 'completed', 'cancelled'])->default('scheduled')->change();
        });
        Schema::dropIfExists('session_schedule_locks');
    }
};
