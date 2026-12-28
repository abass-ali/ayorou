<?php

namespace App\Http\Controllers;

use App\Models\Module;
use App\Models\Scenario;
use App\Models\Series;
use App\Services\AuditService;
use App\Services\Model\SyntheseService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ModuleController extends Controller
{
    public function show(Scenario $scenario, string $module, SyntheseService $synthese)
    {
        $mod = Module::findOrFail(strtoupper($module));
        if ($mod->code === 'TRE') {
            return redirect()->route('tre.show', $scenario);
        }
        $data = $synthese->module($scenario, $mod->code);
        return view('modules.show', [
            'scenario' => $scenario, 'module' => $mod, 'modules' => $synthese->modules(),
            'years' => $scenario->years(), 'series' => $data['series'], 'values' => $data['values'], 'status' => $data['status'],
        ]);
    }

    /** Enregistre les cellules modifiées (valeurs saisies en % pour les ratios). */
    public function update(Request $request, Scenario $scenario, string $module)
    {
        $this->authorize('edit-data');
        abort_unless($scenario->isEditable(), 403, 'Scénario archivé.');
        $input = $request->input('values', []);
        $series = Series::where('module_code', strtoupper($module))->get()->keyBy('id');
        $userId = $request->user()->id;
        $changed = 0;
        $errors = [];

        DB::transaction(function () use ($input, $series, $scenario, $userId, &$changed, &$errors) {
            foreach ($input as $sid => $byYear) {
                $s = $series[(int) $sid] ?? null;
                if (!$s || !is_array($byYear)) {
                    continue;
                }
                foreach ($byYear as $year => $raw) {
                    $year = (int) $year;
                    $projection = $scenario->isProjection($year);
                    $editable = $s->kind !== 'solver' && ($s->kind === 'input' || !$projection);
                    if (!$editable || $year < $scenario->start_year || $year > $scenario->last_year) {
                        continue;
                    }
                    $raw = trim(str_replace([' ', "\u{00A0}", ','], ['', '', '.'], (string) $raw));
                    $old = DB::table('series_values')->where(['scenario_id' => $scenario->id, 'series_id' => $s->id, 'year' => $year])->value('value');
                    if ($raw === '') {
                        continue;
                    }
                    if (!is_numeric($raw)) {
                        $errors[] = "{$s->code} $year : « $raw » n'est pas un nombre.";
                        continue;
                    }
                    $new = $s->is_percentage ? (float) $raw / 100 : (float) $raw;
                    if ($old !== null && abs((float) $old - $new) < 1e-9) {
                        continue;
                    }
                    DB::table('series_values')->upsert([[
                        'scenario_id' => $scenario->id, 'series_id' => $s->id, 'year' => $year, 'value' => $new,
                        'status' => $projection ? 'hypothese' : 'historique', 'updated_by' => $userId, 'updated_at' => now(),
                    ]], ['scenario_id', 'series_id', 'year'], ['value', 'status', 'updated_by', 'updated_at']);
                    AuditService::log('edit', $scenario, $userId, $s->code, $year, $old === null ? null : (float) $old, $new);
                    $changed++;
                }
            }
        });

        $back = back()->with('ok', $changed ? "$changed valeur(s) enregistrée(s). Relancez le calcul pour mettre à jour les résultats." : 'Aucune modification.');
        return $errors ? $back->withErrors($errors) : $back;
    }
}
