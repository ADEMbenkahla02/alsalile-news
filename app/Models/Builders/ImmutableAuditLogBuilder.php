<?php

namespace App\Models\Builders;

use Illuminate\Database\Eloquent\Builder;
use LogicException;

class ImmutableAuditLogBuilder extends Builder
{
    public function update(array $values): never
    {
        throw new LogicException('Audit logs are immutable.');
    }

    public function delete(): never
    {
        throw new LogicException('Audit logs are immutable.');
    }

    public function forceDelete(): never
    {
        throw new LogicException('Audit logs are immutable.');
    }

    public function truncate(): never
    {
        throw new LogicException('Audit logs are immutable.');
    }
}
