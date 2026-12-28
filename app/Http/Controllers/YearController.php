<?php

namespace App\Http\Controllers;

use App\Models\Scenario;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Gestion de la période d'un scénario : ajout d'années (à la fin ou au début) et choix de la première année de projection. */
class YearController extends Controller
{
    private const MIN_YEAR = 1960;
    private const MAX_YEAR = 2100;

    public function show(Scenario $scenario)
    {
        return view('scenarios.years', ['scenario' => $scenario, 'modules' => app(\App\Services\Model\SyntheseService::class)->modules()]);
    }

    public function store(Request $request, Scenario $scenario)
    {
        $this->authorize('edit-data');
        abort_unless($scenario->isEditable(), 403, 'Scénario archivé.');
        $data = $request->validate(['where' => 'required|in:fin,debut', 'count' => 'required|integer|min:1|max:10', 'copy_hypotheses' => 'nullable|boolean']);
        $userId = $request->user()->id;
        $n = (int) $data['count'];

        if ($data['where'] === 'fin') {
            $target = $scenario->last_year + $n;
            if ($target > self::MAX_YEAR) {
                return back()->withErrors(['count' => 'Année maximale : ' . self::MAX_YEAR . '.']);
            }
            DB::transaction(function () use ($scenario, $n, $data, $userId) {
                for ($y = $scenario->last_year + 1; $y <= $scenario->last_year + $n; $y++) {
                    if (!empty($data['copy_hypotheses'])) {
                        // reprend les hypothèses (séries saisies) de l'année précédente comme point de départ à ajuster
                        DB::statement(
                            "INSERT INTO series_values (scenario_id, series_id, year, value, status, updated_by, updated_at)
                             SELECT v.scenario_id, v.series_id, ?, v.value, 'hypothese', ?, NOW()
                             FROM series_values v JOIN series s ON s.id = v.series_id
                             WHERE v.scenario_id = ? AND v.year = ? AND s.kind = 'input' AND v.value IS NOT NULL
                             ON CONFLICT (scenario_id, series_id, year) DO NOTHING",
                            [$y, $userId, $scenario->id, $y - 1]
                        );
                    }
                }
                $scenario->update(['last_year' => $scenario->last_year + $n]);
                AuditService::log('add_years', $scenario, $userId, null, null, null, null, ['where' => 'fin', 'count' => $n, 'copy' => !empty($data['copy_hypotheses'])]);
            });
            $msg = "Période prolongée jusqu'en {$scenario->last_year}. Complétez les hypothèses des nouvelles années dans les modules, puis lancez le calcul.";
        } else {
            $target = $scenario->start_year - $n;
            if ($target < self::MIN_YEAR) {
                return back()->withErrors(['count' => 'Année minimale : ' . self::MIN_YEAR . '.']);
            }
            $scenario->update(['start_year' => $target]);
            AuditService::log('add_years', $scenario, $userId, null, null, null, null, ['where' => 'debut', 'count' => $n]);
            $msg = "Période étendue dès {$scenario->start_year} : toutes les rubriques (sauf le solveur) sont saisissables pour ces années historiques.";
        }
        return back()->with('ok', $msg);
    }

    /**
     * Fixe la première année de projection (= dernière année observée + 1).
     * Les années antérieures deviennent « historiques » (valeurs saisies, non recalculées) ; les suivantes sont projetées.
     */
    public function updateProjection(Request $request, Scenario $scenario)
    {
        $this->authorize('edit-data');
        abort_unless($scenario->isEditable(), 403, 'Scénario archivé.');
        $data = $request->validate(['first_projection_year' => "required|integer|min:" . ($scenario->start_year + 1) . "|max:{$scenario->last_year}"]);
        $new = (int) $data['first_projection_year'];
        $old = $scenario->first_projection_year;
        if ($new === $old) {
            return back()->with('ok', 'Aucun changement.');
        }
        DB::transaction(function () use ($scenario, $new) {
            $scenario->update(['first_projection_year' => $new]);
            // années observées : toutes les valeurs deviennent « historique »
            DB::statement("UPDATE series_values SET status = 'historique' WHERE scenario_id = ? AND year < ?", [$scenario->id, $new]);
            // années projetées : séries saisies = hypothèse, séries calculées = calcul (seront recalculées)
            DB::statement("UPDATE series_values v SET status = CASE WHEN s.kind = 'input' THEN 'hypothese' ELSE 'calcule' END
                           FROM series s WHERE s.id = v.series_id AND v.scenario_id = ? AND v.year >= ?", [$scenario->id, $new]);
        });
        AuditService::log('set_projection_year', $scenario, $request->user()->id, null, null, $old, $new);
        $msg = $new > $old
            ? "Les années $old à " . ($new - 1) . " sont maintenant observées : vous pouvez corriger leurs valeurs (y compris les séries calculées). Relancez le calcul pour la projection."
            : "Les années $new à " . ($old - 1) . " sont maintenant projetées : leurs séries calculées seront recalculées au prochain calcul (les valeurs saisies à la main sur ces séries seront écrasées).";
        return back()->with('ok', $msg);
    }
}
