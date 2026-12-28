<?php

namespace App\Services;

use App\Models\Scenario;
use Illuminate\Support\Facades\DB;

class ScenarioService
{
    /** Crée un scénario ; s'il est dérivé d'un autre, copie toutes ses valeurs et son TRE (INSERT ... SELECT, rapide sous PostgreSQL). */
    public function create(array $data, ?int $userId, ?Scenario $copyFrom = null): Scenario
    {
        return DB::transaction(function () use ($data, $userId, $copyFrom) {
            $scenario = Scenario::create($data + ['created_by' => $userId, 'base_scenario_id' => $copyFrom?->id]);
            if ($copyFrom) {
                DB::statement(
                    'INSERT INTO series_values (scenario_id, series_id, year, value, status, updated_by, updated_at)
                     SELECT ?, series_id, year, value, status, ?, NOW() FROM series_values WHERE scenario_id = ?',
                    [$scenario->id, $userId, $copyFrom->id]
                );
                DB::statement(
                    'INSERT INTO tre_cells (scenario_id, year, product_id, column_code, value)
                     SELECT ?, year, product_id, column_code, value FROM tre_cells WHERE scenario_id = ?',
                    [$scenario->id, $copyFrom->id]
                );
            }
            AuditService::log($copyFrom ? 'duplicate' : 'create', $scenario, $userId, null, null, null, null, ['from' => $copyFrom?->code]);
            return $scenario;
        });
    }
}
