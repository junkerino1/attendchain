<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Log extends Model
{
    // Audit records have one event timestamp.
    public $timestamps = false;

    protected $fillable = [
        'action',
        'summarize_message',
        'ip',
        'ua',
        'timestamp',
    ];

    protected function casts(): array
    {
        return ['timestamp' => 'datetime'];
    }

    /** The authenticated user who performed the action. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
