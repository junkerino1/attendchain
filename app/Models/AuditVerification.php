<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: Eloquent ORM model representing a cryptographic hash-chain and blockchain
 *              verification check performed against an audit log entry.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditVerification extends Model
{
    protected $table = 'audit_verifications';

    protected $fillable = [
        'log_id',
        'verified_by_user_id',
        'request_id',
        'computed_hash',
        'blockchain_hash',
        'previous_hash_valid',
        'blockchain_match',
        'is_valid',
        'discrepancy_reason',
        'provider',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'log_id' => 'integer',
            'verified_by_user_id' => 'integer',
            'previous_hash_valid' => 'boolean',
            'blockchain_match' => 'boolean',
            'is_valid' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    /** The audit log record that was verified. */
    public function log(): BelongsTo
    {
        return $this->belongsTo(Log::class, 'log_id');
    }

    /** The administrator (or null for automated checks) who ran verification. */
    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by_user_id');
    }
}
