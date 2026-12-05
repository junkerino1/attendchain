<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: Creates the audit_verifications table recording every hash-chain and
 *              blockchain integrity verification attempt and discrepancy evidence.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_verifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('log_id')->constrained('logs')->cascadeOnDelete();
            $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('request_id', 64)->nullable();
            $table->char('computed_hash', 64);
            $table->string('blockchain_hash', 128)->nullable();
            $table->boolean('previous_hash_valid');
            $table->boolean('blockchain_match');
            $table->boolean('is_valid');
            $table->text('discrepancy_reason')->nullable();
            $table->string('provider', 50);
            $table->timestamp('verified_at');
            $table->timestamps();

            $table->index(['log_id', 'verified_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_verifications');
    }
};
