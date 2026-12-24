<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PublicationDelegation extends Model
{
    protected $fillable = [
        'journalist_id',
        'granted_by',
        'revoked_by',
        'scope',
        'starts_at',
        'expires_at',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'scope' => 'array',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function journalist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'journalist_id');
    }

    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }

    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }
}
