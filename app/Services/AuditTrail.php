<?php

namespace App\Services;

use App\Models\AuditLog;

class AuditTrail
{
    public static function log(string $action, string $entityType, $entityId = null, ?array $old = null, ?array $new = null): void
    {
        $request = request();

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => $request?->ip(),
            'user_agent' => substr((string) $request?->userAgent(), 0, 500),
        ]);
    }
}
