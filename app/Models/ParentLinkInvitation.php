<?php

/**
 * Author: Leong Kai Sheng
 * Module: Module 7 - User Module & Parent-Student Linking
 * Description: Eloquent ORM model representing a single-use, SHA-256 hashed parent-student link invitation.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParentLinkInvitation extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_REVOKED = 'revoked';

    public const STATUS_EXPIRED = 'expired';

    /** @var list<string> */
    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_ACCEPTED,
        self::STATUS_REVOKED,
        self::STATUS_EXPIRED,
    ];

    protected $table = 'parent_link_invitations';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'student_id',
        'created_by_user_id',
        'parent_email',
        'code_hash',
        'code_prefix',
        'status',
        'expires_at',
        'accepted_by_parent_user_id',
        'accepted_at',
        'revoked_at',
    ];

    /**
     * Never expose the SHA-256 hash of an invitation code in serialized API responses.
     *
     * @var list<string>
     */
    protected $hidden = [
        'code_hash',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'student_id' => 'integer',
            'created_by_user_id' => 'integer',
            'accepted_by_parent_user_id' => 'integer',
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function acceptedByParent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by_parent_user_id');
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isUsable(): bool
    {
        return $this->status === self::STATUS_PENDING
            && ! $this->isExpired()
            && $this->revoked_at === null
            && $this->accepted_at === null;
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeActivePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING)
            ->where('expires_at', '>', now())
            ->whereNull('revoked_at')
            ->whereNull('accepted_at');
    }
}
