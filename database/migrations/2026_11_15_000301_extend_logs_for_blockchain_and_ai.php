<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: Extends the shared logs table with blockchain anchoring, hash-chain linking,
 *              integrity verification metadata, and AI summary tracking columns.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('logs', function (Blueprint $table): void {
            $table->string('request_id', 64)->nullable()->unique();
            $table->string('module', 60)->default('system')->index();
            $table->string('event_type', 80)->default('general')->index();
            $table->string('actor_role', 30)->nullable();
            $table->json('action_payload')->nullable();
            $table->char('payload_hash', 64)->nullable()->index();
            $table->char('previous_hash', 64)->nullable();
            $table->string('blockchain_tx_hash', 128)->nullable()->index();
            $table->unsignedBigInteger('blockchain_block_index')->nullable();
            $table->string('blockchain_provider', 50)->nullable();
            $table->string('verification_status', 30)->default('pending')->index();
            $table->timestamp('verified_at')->nullable();
            $table->string('ai_provider', 50)->nullable();
            $table->string('ai_summary_status', 30)->default('pending');
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('logs', function (Blueprint $table): void {
            $table->dropUnique(['request_id']);
            $table->dropIndex(['module']);
            $table->dropIndex(['event_type']);
            $table->dropIndex(['payload_hash']);
            $table->dropIndex(['blockchain_tx_hash']);
            $table->dropIndex(['verification_status']);

            $table->dropColumn([
                'request_id',
                'module',
                'event_type',
                'actor_role',
                'action_payload',
                'payload_hash',
                'previous_hash',
                'blockchain_tx_hash',
                'blockchain_block_index',
                'blockchain_provider',
                'verification_status',
                'verified_at',
                'ai_provider',
                'ai_summary_status',
                'created_at',
                'updated_at',
            ]);
        });
    }
};
