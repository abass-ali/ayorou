<?php

namespace App\Http\Controllers;

use App\Models\Scenario;
use App\Services\AuditService;
use App\Services\Model\TreSolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TreController extends Controller
{
    public function show(Request $request, Scenario $scenario)
    {
        $years = DB::table('tre_cells')->where('scenario_id', $scenario->id)->distinct()->orderBy('year')->pluck('year')->map(fn ($y) => (int) $y)->all();
        $year = (int) $request->query('year', $years ? end($years) : $scenario->last_year);
        $products = DB::table('tre_products')->orderBy('sort')->get();
        $columns = DB::table('tre_columns')->orderBy('sort')->get();
        $cells = [];
        foreach (DB::table('tre_cells')->where(['scenario_id' => $scenario->id, 'year' => $year])->get() as $c) {
            $cells[$c->product_id][$c->column_code] = (float) $c->value;
        }
        $bal = [];
        foreach ($products as $p) {
            $row = $cells[$p->id] ?? [];
            $res = TreSolver::resources($row);
            $emp = TreSolver::uses($row);
            $bal[$p->id] = ['res' => $res, 'emp' => $emp, 'ecart' => $res - $emp];
        }
        $solver = [];
        foreach (['TRE_PIB', 'TRE_ECART', 'TRE_ECART_EMP', 'TRE_ITER'] as $code) {
            $solver[$code] = DB::table('series_values')->join('series', 'series.id', '=', 'series_values.series_id')
                ->where(['scenario_id' => $scenario->id, 'series.code' => $code, 'year' => $year])->value('value');
        }
        return view('tre.show', [
            'scenario' => $scenario, 'modules' => app(\App\Services\Model\SyntheseService::class)->modules(),
            'years' => $years, 'year' => $year, 'products' => $products, 'columns' => $columns, 'cells' => $cells,
            'bal' => $bal, 'solver' => $solver, 'editable' => !$scenario->isProjection($year),
        ]);
    }

    /** Seules les années historiques (non projetées) sont modifiables ; les années projetées sont produites par le solveur. */
    public function update(Request $request, Scenario $scenario)
    {
        $this->authorize('edit-data');
        $year = (int) $request->input('year');
        abort_if($scenario->isProjection($year), 403, 'Les années de projection du TRE sont calculées par le modèle.');
        $products = DB::table('tre_products')->pluck('id')->all();
        $cols = DB::table('tre_columns')->pluck('code')->all();
        $n = 0;
        DB::transaction(function () use ($request, $scenario, $year, $products, $cols, &$n) {
            foreach ((array) $request->input('cells', []) as $pid => $byCol) {
                if (!in_array((int) $pid, $products, true) || !is_array($byCol)) {
                    continue;
                }
                foreach ($byCol as $col => $raw) {
                    $raw = str_replace([' ', ','], ['', '.'], trim((string) $raw));
                    if (!in_array($col, $cols, true) || !is_numeric($raw)) {
                        continue;
                    }
                    DB::table('tre_cells')->upsert([['scenario_id' => $scenario->id, 'year' => $year, 'product_id' => (int) $pid, 'column_code' => $col, 'value' => (float) $raw]],
                        ['scenario_id', 'year', 'product_id', 'column_code'], ['value']);
                    $n++;
                }
            }
            AuditService::log('edit_tre', $scenario, $request->user()->id, null, $year, null, null, ['cells' => $n]);
        });
        return back()->with('ok', "$n cellule(s) du TRE $year enregistrée(s).");
    }
}
