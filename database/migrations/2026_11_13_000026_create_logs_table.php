<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('logs', function (Blueprint $table) {
            $table->id();
            // Preserve audit history when a user account is removed from service.
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->longText('action');
            $table->longText('summarize_message');
            $table->string('ip', 255);
            $table->string('ua', 1000);
            $table->timestamp('timestamp')->useCurrent();
            $table->index(['user_id', 'timestamp']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('logs');
    }
};
