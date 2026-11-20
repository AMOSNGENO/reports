<?php

namespace App\Support;

use App\Models\AuditLog as AuditRecord;

class Audit
{
    public static function record(?int $actorId, string $event, ?string $entityType = null, ?int $entityId = null, ?array $before = null, ?array $after = null): void
    {
        AuditRecord::create([
            'actor_id' => $actorId,
            'event' => $event,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'before_values' => $before,
            'after_values' => $after,
            'ip_address' => app()->bound('request') ? request()->ip() : null,
        ]);
    }
}
