<?php

namespace App\Models;

use App\Models\Builders\ImmutableAuditLogBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class AuditLog extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'details' => 'array',
            'old_values' => 'array',
            'new_values' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Audit logs are immutable.');
        });
        static::deleting(function (): never {
            throw new LogicException('Audit logs cannot be deleted.');
        });
    }

    public function newEloquentBuilder($query): ImmutableAuditLogBuilder
    {
        return new ImmutableAuditLogBuilder($query);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
