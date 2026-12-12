<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_record_changes', function (Blueprint $table): void {
            // Acceptance and verified proof remain separate from existing delivery states.
            $table->string('audit_verification_status', 16)->default('pending');
            $table->string('audit_tx_hash', 1024)->nullable();
            $table->string('audit_payload_hash', 64)->nullable();
            $table->unsignedBigInteger('audit_verification_id')->nullable();
            $table->json('audit_receipt')->nullable();
            $table->dateTime('audit_submitted_at')->nullable();
            $table->dateTime('audit_verified_at')->nullable();
            $table->dateTime('audit_response_at')->nullable();
            $table->dateTime('audit_last_attempt_at')->nullable();
            $table->uuid('audit_lease_token')->nullable();
            $table->index(['audit_verification_status', 'next_attempt_at'], 'm2_audit_retry_index');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_record_changes', function (Blueprint $table): void {
            $table->dropIndex('m2_audit_retry_index');
            $table->dropColumn(['audit_verification_status', 'audit_tx_hash', 'audit_payload_hash',
                'audit_verification_id', 'audit_receipt', 'audit_submitted_at', 'audit_verified_at',
                'audit_response_at', 'audit_last_attempt_at', 'audit_lease_token']);
        });
    }
};
