<?php

namespace App\Http\Controllers;

use App\Models\FicheSynthese;
use App\Models\Scenario;
use App\Services\AuditService;
use App\Services\Model\SyntheseService;
use Illuminate\Http\Request;

class SyntheseController extends Controller
{
    private const INDICATORS = ['S_PIB_REEL', 'S_G_PIB', 'S_PIB_NOM', 'S_INFL', 'S_SOLDE_PIB', 'S_DETTE_PIB', 'S_PF', 'S_MS_REC', 'S_SOLDE_COUR'];

    public function show(Scenario $scenario, SyntheseService $synthese)
    {
        $years = range($scenario->first_projection_year, $scenario->last_year);
        $criteria = $synthese->criteria($scenario, $years);
        $indicators = $this->indicators($scenario, $synthese, $years);
        return view('synthese.show', [
            'scenario' => $scenario, 'modules' => $synthese->modules(), 'years' => $years, 'criteria' => $criteria,
            'score' => $synthese->score($criteria, $years), 'indicators' => $indicators, 'fiches' => $scenario->fiches()->latest()->get(),
        ]);
    }

    public function storeFiche(Request $request, Scenario $scenario)
    {
        $this->authorize('edit-data');
        $data = $request->validate(['title' => 'required|string|max:200', 'year_from' => 'required|integer', 'year_to' => 'required|integer|gte:year_from', 'commentary' => 'nullable|string']);
        $fiche = FicheSynthese::create($data + ['scenario_id' => $scenario->id, 'created_by' => $request->user()->id]);
        AuditService::log('fiche', $scenario, $request->user()->id, null, null, null, null, ['fiche' => $fiche->id]);
        return redirect()->route('fiches.show', $fiche)->with('ok', 'Fiche de synthèse créée.');
    }

    /** Page imprimable (Ctrl+P → PDF) : indicateurs, critères et commentaire. */
    public function fiche(FicheSynthese $fiche, SyntheseService $synthese)
    {
        $scenario = $fiche->scenario;
        $years = range($fiche->year_from, $fiche->year_to);
        $criteria = $synthese->criteria($scenario, $years);
        return view('synthese.fiche', [
            'fiche' => $fiche, 'scenario' => $scenario, 'years' => $years, 'criteria' => $criteria,
            'score' => $synthese->score($criteria, $years), 'indicators' => $this->indicators($scenario, $synthese, $years),
        ]);
    }

    public function compare(Request $request, SyntheseService $synthese)
    {
        $all = Scenario::orderBy('id')->get();
        $ids = collect($request->query('s', $all->take(2)->pluck('id')->all()))->map(fn ($i) => (int) $i)->all();
        $selected = $all->whereIn('id', $ids)->values();
        $code = $request->query('serie', 'S_DETTE_PIB');
        $series = \App\Models\Series::where('module_code', 'SYNTHESE')->orderBy('sort')->get();
        $serie = $series->firstWhere('code', $code) ?? $series->first();
        $data = $synthese->seriesByScenario($selected->pluck('id')->all(), $serie->code);
        $years = $selected->isEmpty() ? [] : range($selected->min('first_projection_year'), $selected->max('last_year'));
        return view('compare.index', compact('all', 'selected', 'series', 'serie', 'data', 'years'));
    }

    private function indicators(Scenario $scenario, SyntheseService $synthese, array $years): array
    {
        $series = \App\Models\Series::whereIn('code', self::INDICATORS)->orderBy('sort')->get();
        $out = [];
        foreach ($series as $s) {
            $vals = $synthese->seriesByScenario([$scenario->id], $s->code)[$scenario->id] ?? [];
            $out[] = ['series' => $s, 'values' => array_intersect_key($vals, array_flip($years))];
        }
        return $out;
    }
}
