<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 6 - Blockchain Audit, Logging & AI Management
 * Description: Extended shared Log Eloquent model supporting blockchain hash anchoring,
 *              hash-chain integrity tracking, verification history, and AI summaries.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

class Log extends Model
{
    public const VERIFICATION_PENDING = 'pending';
    public const VERIFICATION_VERIFIED = 'verified';
    public const VERIFICATION_TAMPERED = 'tampered';
    public const VERIFICATION_UNANCHORED = 'unanchored';
    public const VERIFICATION_FAILED = 'failed';

    public const VERIFICATION_STATUSES = [
        self::VERIFICATION_PENDING,
        self::VERIFICATION_VERIFIED,
        self::VERIFICATION_TAMPERED,
        self::VERIFICATION_UNANCHORED,
        self::VERIFICATION_FAILED,
    ];

    public const AI_STATUS_PENDING = 'pending';
    public const AI_STATUS_GENERATED = 'generated';
    public const AI_STATUS_FALLBACK = 'fallback';
    public const AI_STATUS_FAILED = 'failed';

    public const AI_SUMMARY_STATUSES = [
        self::AI_STATUS_PENDING,
        self::AI_STATUS_GENERATED,
        self::AI_STATUS_FALLBACK,
        self::AI_STATUS_FAILED,
    ];

    public $timestamps = true;

    protected $fillable = [
        'user_id',
        'request_id',
        'module',
        'event_type',
        'actor_role',
        'action',
        'action_payload',
        'summarize_message',
        'ip',
        'ua',
        'timestamp',
        'payload_hash',
        'previous_hash',
        'blockchain_tx_hash',
        'blockchain_block_index',
        'blockchain_provider',
        'verification_status',
        'verified_at',
        'ai_provider',
        'ai_summary_status',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'action_payload' => 'array',
            'blockchain_block_index' => 'integer',
            'timestamp' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    /** The authenticated user who performed the action. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** All cryptographic and blockchain verification records for this log. */
    public function verifications(): HasMany
    {
        return $this->hasMany(AuditVerification::class, 'log_id')->orderByDesc('verified_at')->orderByDesc('id');
    }

    /** The most recent verification check for this audit log. */
    public function latestVerification(): HasOne
    {
        return $this->hasOne(AuditVerification::class, 'log_id')->latestOfMany('id');
    }

    public function scopeForModule(Builder $query, ?string $module): Builder
    {
        if ($module === null || trim($module) === '') {
            return $query;
        }

        return $query->where('module', trim($module));
    }

    public function scopeForEventType(Builder $query, ?string $eventType): Builder
    {
        if ($eventType === null || trim($eventType) === '') {
            return $query;
        }

        return $query->where('event_type', trim($eventType));
    }

    public function scopeWithVerificationStatus(Builder $query, ?string $status): Builder
    {
        if ($status === null || trim($status) === '') {
            return $query;
        }

        return $query->where('verification_status', trim($status));
    }

    public function scopeForActor(Builder $query, ?int $userId): Builder
    {
        if ($userId === null) {
            return $query;
        }

        return $query->where('user_id', $userId);
    }

    public function scopeInDateRange(Builder $query, ?string $dateFrom, ?string $dateTo): Builder
    {
        if ($dateFrom !== null && trim($dateFrom) !== '') {
            $query->where('timestamp', '>=', Carbon::parse($dateFrom)->startOfDay());
        }

        if ($dateTo !== null && trim($dateTo) !== '') {
            $query->where('timestamp', '<=', Carbon::parse($dateTo)->endOfDay());
        }

        return $query;
    }

    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        if ($search === null || trim($search) === '') {
            return $query;
        }

        $escaped = addcslashes(trim($search), '%_\\');
        $term = '%'.$escaped.'%';

        return $query->where(function (Builder $builder) use ($term): void {
            $builder->where('action', 'like', $term)
                ->orWhere('summarize_message', 'like', $term)
                ->orWhere('module', 'like', $term)
                ->orWhere('event_type', 'like', $term)
                ->orWhere('request_id', 'like', $term)
                ->orWhere('blockchain_tx_hash', 'like', $term)
                ->orWhere('payload_hash', 'like', $term);
        });
    }
}
