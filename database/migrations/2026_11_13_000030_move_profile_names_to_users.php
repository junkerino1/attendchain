<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            foreach (['tutors' => 'tutor', 'students' => 'student'] as $table => $role) {
                // Preserve names of existing profiles that have no account. Pending
                // placeholders cannot authenticate and can be provisioned later.
                DB::table($table)->whereNull('user_id')->select('id', 'name')->chunkById(250, function ($profiles) use ($table, $role) {
                    foreach ($profiles as $profile) {
                        $userId = DB::table('users')->insertGetId([
                            'name' => $profile->name,
                            'email' => "{$role}-".bin2hex(random_bytes(16)).'@profiles.invalid',
                            'role' => $role,
                            'status' => 'pending',
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        DB::table($table)->where('id', $profile->id)->update(['user_id' => $userId]);
                    }
                });
            }
        });

        foreach (['tutors', 'students'] as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn('name'));
        }
    }

    public function down(): void
    {
        foreach (['tutors' => 'staff_number', 'students' => 'student_number'] as $table => $number) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->string('name')->default(''));
            DB::table($table)->update(['name' => DB::raw($number)]);
            DB::table($table)->whereNotNull('user_id')->update([
                'name' => DB::table('users')->select('name')->whereColumn('users.id', "{$table}.user_id"),
            ]);
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->string('name')->change());
        }
    }
};
