<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->char('api_token_hash', 64)->nullable()->unique());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropUnique(['api_token_hash']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('api_token_hash'));
    }
};
