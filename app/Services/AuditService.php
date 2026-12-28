<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Scenario;

class AuditService
{
    public static function log(string $action, ?Scenario $scenario, ?int $userId, ?string $seriesCode = null, ?int $year = null, ?float $old = null, ?float $new = null, array $context = []): void
    {
        AuditLog::create([
            'user_id' => $userId,
            'scenario_id' => $scenario?->id,
            'action' => $action,
            'series_code' => $seriesCode,
            'year' => $year,
            'old_value' => $old,
            'new_value' => $new,
            'context' => $context ?: null,
        ]);
    }
}
