<?php

namespace App\Services\Model;

use App\Models\Criterion;
use App\Models\Module;
use App\Models\Scenario;
use App\Models\Series;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Lecture des tableaux par module, indicateurs de synthèse et contrôle des critères de convergence. */
class SyntheseService
{
    /** @return array{series: Collection<int,Series>, values: array<int,array<int,float>>, status: array<int,array<int,string>>} */
    public function module(Scenario $scenario, string $moduleCode): array
    {
        $series = Series::where('module_code', $moduleCode)->orderBy('sort')->get();
        return $this->load($scenario, $series);
    }

    public function load(Scenario $scenario, Collection $series): array
    {
        $values = [];
        $status = [];
        $rows = DB::table('series_values')->where('scenario_id', $scenario->id)->whereIn('series_id', $series->pluck('id'))->get(['series_id', 'year', 'value', 'status']);
        foreach ($rows as $r) {
            if ($r->value !== null) {
                $values[$r->series_id][(int) $r->year] = (float) $r->value;
            }
            $status[$r->series_id][(int) $r->year] = $r->status;
        }
        return ['series' => $series, 'values' => $values, 'status' => $status];
    }

    /** Valeur d'une série par code [année => valeur] pour plusieurs scénarios. */
    public function seriesByScenario(array $scenarioIds, string $seriesCode): array
    {
        $out = [];
        $rows = DB::table('series_values')->join('series', 'series.id', '=', 'series_values.series_id')
            ->whereIn('scenario_id', $scenarioIds)->where('series.code', $seriesCode)->get(['scenario_id', 'year', 'value']);
        foreach ($rows as $r) {
            $out[$r->scenario_id][(int) $r->year] = $r->value === null ? null : (float) $r->value;
        }
        return $out;
    }

    /**
     * Critères de convergence : pour chaque critère, valeur et respect par année.
     * @return array<int,array{criterion:Criterion,cells:array<int,array{value:?float,ok:?bool}>}>
     */
    public function criteria(Scenario $scenario, array $years): array
    {
        $out = [];
        foreach (Criterion::orderBy('sort')->get() as $c) {
            $vals = $this->seriesByScenario([$scenario->id], $c->series_code)[$scenario->id] ?? [];
            $cells = [];
            foreach ($years as $y) {
                $v = $vals[$y] ?? null;
                $cells[$y] = ['value' => $v, 'ok' => $c->respected($v)];
            }
            $out[] = ['criterion' => $c, 'cells' => $cells];
        }
        return $out;
    }

    /** Nombre de critères respectés par année. */
    public function score(array $criteria, array $years): array
    {
        $score = [];
        foreach ($years as $y) {
            $score[$y] = ['ok' => 0, 'total' => 0];
            foreach ($criteria as $c) {
                $ok = $c['cells'][$y]['ok'];
                if ($ok !== null) {
                    $score[$y]['total']++;
                    $score[$y]['ok'] += $ok ? 1 : 0;
                }
            }
        }
        return $score;
    }

    public function modules(): Collection
    {
        return Module::orderBy('sort')->get();
    }
}
