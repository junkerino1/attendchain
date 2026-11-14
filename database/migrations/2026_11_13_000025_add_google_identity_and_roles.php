<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Existing accounts need explicit provisioning before role-based access.
            $table->string('role', 20)->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('google_sub', 255)->nullable()->unique();
            $table->text('profile_picture_url')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->string('password')->nullable()->change();
        });

        Schema::create('parent_student', function (Blueprint $table) {
            $table->foreignId('parent_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->primary(['parent_user_id', 'student_id']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        // A rollback cannot restore a password for a Google-only account.
        if (DB::table('users')->whereNull('password')->exists()) {
            throw new RuntimeException('Cannot restore required passwords while passwordless accounts exist.');
        }

        Schema::dropIfExists('parent_student');
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['google_sub']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'status', 'google_sub', 'profile_picture_url', 'last_login_at']);
            $table->string('password')->nullable(false)->change();
        });
    }
};
