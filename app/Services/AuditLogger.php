<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class AuditLogger
{
    public function log(
        string $action,
        Model $subject,
        ?array $details = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?Request $request = null,
    ): AuditLog {
        $actor = $request?->user();

        return AuditLog::create([
            'actor_id' => $actor?->id,
            'actor_name' => $actor?->name,
            'action' => $action,
            'auditable_type' => $subject::class,
            'auditable_id' => $subject->getKey(),
            'details' => $this->withoutSecrets($details),
            'old_values' => $this->withoutSecrets($oldValues),
            'new_values' => $this->withoutSecrets($newValues),
            'ip_address' => $request?->ip(),
        ]);
    }

    public function logWithoutModel(
        string $action,
        string $subjectType,
        ?int $subjectId = null,
        ?array $details = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?Request $request = null,
    ): AuditLog {
        $actor = $request?->user();

        return AuditLog::create([
            'actor_id' => $actor?->id,
            'actor_name' => $actor?->name,
            'action' => $action,
            'auditable_type' => $subjectType,
            'auditable_id' => $subjectId,
            'details' => $this->withoutSecrets($details),
            'old_values' => $this->withoutSecrets($oldValues),
            'new_values' => $this->withoutSecrets($newValues),
            'ip_address' => $request?->ip(),
        ]);
    }

    /**
     * @param  array<string|int, mixed>|null  $values
     * @return array<string|int, mixed>|null
     */
    private function withoutSecrets(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        foreach ($values as $key => $value) {
            if (is_string($key)) {
                $normalizedKey = strtolower(str_replace(['_', '-'], '', $key));
                if (
                    str_contains($normalizedKey, 'password') ||
                    str_contains($normalizedKey, 'token') ||
                    str_contains($normalizedKey, 'secret') ||
                    str_contains($normalizedKey, 'apikey') ||
                    $normalizedKey === 'authorization'
                ) {
                    unset($values[$key]);

                    continue;
                }
            }

            if (is_array($value)) {
                $values[$key] = $this->withoutSecrets($value);
            }
        }

        return $values;
    }
}
