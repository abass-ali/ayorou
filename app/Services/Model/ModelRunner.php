<?php

namespace App\Services\Model;

use App\Models\ModelRun;
use App\Models\Scenario;
use App\Models\Series;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Exécute le modèle pour un scénario : lit les valeurs en base, calcule année par année (formules + itérations),
 * équilibre le TRE, enregistre les résultats et journalise l'exécution (table model_runs).
 */
class ModelRunner
{
    public function __construct(private FormulaEngine $engine, private TreSolver $tre)
    {
    }

    public function run(Scenario $scenario, ?int $userId = null, ?ModelRun $run = null): ModelRun
    {
        $run ??= ModelRun::create(['scenario_id' => $scenario->id, 'user_id' => $userId, 'status' => 'pending', 'mod_cal' => $scenario->mod_cal]);
        $run->update(['status' => 'running', 'started_at' => now(), 'mod_cal' => $scenario->mod_cal]);

        try {
            $log = DB::transaction(fn () => $this->execute($scenario));
            $run->update([
                'status' => $log['warnings'] ? 'warning' : 'success',
                'iterations' => $log['iterations'],
                'max_error' => $log['max_error'],
                'finished_at' => now(),
                'log' => $log,
            ]);
        } catch (Throwable $e) {
            $run->update(['status' => 'failed', 'finished_at' => now(), 'log' => ['error' => $e->getMessage()]]);
            report($e);
        }
        return $run->fresh();
    }

    /** @return array{warnings:array,iterations:int,max_error:float,years:array,tre:array} */
    private function execute(Scenario $scenario): array
    {
        $series = Series::query()
            ->join('modules', 'modules.code', '=', 'series.module_code')
            ->orderBy('modules.sort')->orderBy('series.sort')
            ->get(['series.*']);
        $idByCode = $series->pluck('id', 'code')->all();
        $formulas = $series->filter(fn ($s) => $s->formula)->map(fn ($s) => ['code' => $s->code, 'formula' => $s->formula])->values()->all();

        // contrôle des références : un code inconnu fausserait silencieusement le calcul
        $warnings = [];
        foreach ($formulas as $f) {
            foreach ($this->engine->references($f['formula']) as [$ref]) {
                if (!isset($idByCode[$ref])) {
                    throw new \RuntimeException("Formule de {$f['code']} : série inconnue « $ref »");
                }
            }
        }

        // valeurs actuelles [code][année]
        $values = [];
        $rows = DB::table('series_values')->join('series', 'series.id', '=', 'series_values.series_id')
            ->where('scenario_id', $scenario->id)->whereNotNull('value')->get(['series.code', 'series_values.year', 'series_values.value']);
        foreach ($rows as $r) {
            $values[$r->code][(int) $r->year] = (float) $r->value;
        }

        $from = $scenario->first_projection_year;
        $to = $scenario->last_year;
        $calc = new ModelCalculator($this->engine, config('ayorou.tolerance'), config('ayorou.max_iterations'));
        $stats = $calc->calculate($formulas, $values, $from, $to);
        $warnings = array_merge($warnings, $stats['warnings']);

        // enregistrement des séries calculées (les anciennes valeurs de ces séries sur la période sont remplacées)
        $formulaIds = array_map(fn ($f) => $idByCode[$f['code']], $formulas);
        DB::table('series_values')->where('scenario_id', $scenario->id)->whereIn('series_id', $formulaIds)->whereBetween('year', [$from, $to])->delete();
        $now = now();
        $batch = [];
        foreach ($formulas as $f) {
            for ($y = $from; $y <= $to; $y++) {
                if (isset($values[$f['code']][$y])) {
                    $batch[] = ['scenario_id' => $scenario->id, 'series_id' => $idByCode[$f['code']], 'year' => $y, 'value' => $values[$f['code']][$y], 'status' => 'calcule', 'updated_at' => $now];
                }
            }
        }
        foreach (array_chunk($batch, 500) as $chunk) {
            DB::table('series_values')->insert($chunk);
        }

        // TRE
        $treLog = $this->runTre($scenario, $values, $idByCode, $warnings);

        return [
            'warnings' => $warnings,
            'iterations' => $stats['iterations'],
            'max_error' => $stats['max_error'],
            'years' => $stats['years'],
            'tre' => $treLog,
        ];
    }

    private function runTre(Scenario $scenario, array $values, array $idByCode, array &$warnings): array
    {
        $products = DB::table('tre_products')->orderBy('sort')->pluck('code', 'id')->all();   // id => code
        $cells = [];
        foreach (DB::table('tre_cells')->where('scenario_id', $scenario->id)->get() as $c) {
            $cells[(int) $c->year][$products[$c->product_id]][$c->column_code] = (float) $c->value;
        }
        $log = [];
        $now = now();
        $tolerance = config('ayorou.tre_tolerance');

        for ($y = $scenario->first_projection_year; $y <= $scenario->last_year; $y++) {
            $prev = $cells[$y - 1] ?? null;
            $pibNow = $values['PIB_NOM'][$y] ?? null;
            $pibPrev = $values['PIB_NOM'][$y - 1] ?? null;
            if (!$prev || !$pibNow || !$pibPrev) {
                $warnings[] = "TRE $y : calcul impossible (TRE ou PIB nominal de l'année précédente manquant)";
                continue;
            }
            $projected = $this->tre->project($prev, $pibNow / $pibPrev - 1);
            $res = $this->tre->balance(
                $projected,
                $scenario->mod_cal,
                $values['H_C_PROP'][$y] ?? 0.8,
                $values['H_T_PREL'][$y] ?? 0.15,
                $tolerance,
                config('ayorou.max_iterations')
            );
            $cells[$y] = $res['cells'];
            if (!$res['converged']) {
                $warnings[] = "TRE $y : pas d'équilibre après {$res['iterations']} itérations (écart " . round($res['ecart'], 3) . ')';
            }
            $log[$y] = ['iterations' => $res['iterations'], 'ecart' => $res['ecart'], 'ecart_emploi' => $res['ecart_emploi'], 'converged' => $res['converged']];

            // cellules du TRE
            $rows = [];
            foreach ($res['cells'] as $code => $row) {
                $pid = array_search($code, $products, true);
                foreach (TreSolver::COLS as $col) {
                    $rows[] = ['scenario_id' => $scenario->id, 'year' => $y, 'product_id' => $pid, 'column_code' => $col, 'value' => $row[$col]];
                }
            }
            DB::table('tre_cells')->upsert($rows, ['scenario_id', 'year', 'product_id', 'column_code'], ['value']);

            // séries "solver" du module TRE
            $solver = ['TRE_PIB' => $res['pib'], 'TRE_ECART' => $res['ecart'], 'TRE_ECART_EMP' => $res['ecart_emploi'], 'TRE_ITER' => (float) $res['iterations']];
            $sv = [];
            foreach ($solver as $code => $v) {
                if (isset($idByCode[$code])) {
                    $sv[] = ['scenario_id' => $scenario->id, 'series_id' => $idByCode[$code], 'year' => $y, 'value' => $v, 'status' => 'calcule', 'updated_at' => $now];
                }
            }
            DB::table('series_values')->upsert($sv, ['scenario_id', 'series_id', 'year'], ['value', 'status', 'updated_at']);
        }
        return $log;
    }
}
