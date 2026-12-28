<?php

namespace App\Http\Controllers;

use App\Models\Scenario;
use App\Services\AuditService;
use App\Services\ScenarioService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ScenarioController extends Controller
{
    public function index()
    {
        return view('scenarios.index', ['scenarios' => Scenario::orderBy('id')->get()]);
    }

    public function store(Request $request, ScenarioService $service)
    {
        $this->authorize('edit-data');
        $data = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:40', 'unique:scenarios,code'],
            'name' => 'required|string|max:150',
            'description' => 'nullable|string',
            'copy_from' => 'nullable|exists:scenarios,id',
            'mod_cal' => 'required|in:1,2',
            'start_year' => 'nullable|integer|min:1960|max:2100',
            'first_projection_year' => 'nullable|integer|min:1960|max:2100',
            'last_year' => 'nullable|integer|min:1960|max:2100',
        ]);
        $from = !empty($data['copy_from']) ? Scenario::findOrFail($data['copy_from']) : null;
        if ($from) {
            $years = ['start_year' => $from->start_year, 'first_projection_year' => $from->first_projection_year, 'last_year' => $from->last_year];
        } else {
            // scénario vide (ex. après un vidage de la base) : la période est saisie
            $years = array_map('intval', array_filter([
                'start_year' => $data['start_year'] ?? null, 'first_projection_year' => $data['first_projection_year'] ?? null, 'last_year' => $data['last_year'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''));
            if (count($years) < 3 || !($years['start_year'] < $years['first_projection_year'] && $years['first_projection_year'] <= $years['last_year'])) {
                return back()->withErrors(['start_year' => "Pour un scénario vide, renseignez : première année < première année de projection ≤ dernière année."])->withInput();
            }
        }
        $scenario = $service->create([
            'code' => strtoupper($data['code']), 'name' => $data['name'], 'description' => $data['description'] ?? null,
            'mod_cal' => (int) $data['mod_cal'], 'status' => 'brouillon',
        ] + $years, $request->user()->id, $from);
        return redirect()->route('modules.show', [$scenario, 'HYPO'])->with('ok', $from ? "Scénario {$scenario->code} créé à partir de {$from->code}." : "Scénario vide {$scenario->code} créé : saisissez les hypothèses et l'historique (ou importez un classeur Excel).");
    }

    public function update(Request $request, Scenario $scenario)
    {
        $this->authorize('edit-data');
        $data = $request->validate([
            'status' => ['required', Rule::in(['brouillon', 'valide', 'archive'])],
            'mod_cal' => 'required|in:1,2',
        ]);
        $scenario->update(['status' => $data['status'], 'mod_cal' => (int) $data['mod_cal']]);
        AuditService::log('scenario_update', $scenario, $request->user()->id, null, null, null, null, $data);
        return back()->with('ok', 'Scénario mis à jour. Relancez le calcul si le mode de calcul a changé.');
    }

    public function destroy(Request $request, Scenario $scenario)
    {
        $this->authorize('admin');
        if ($scenario->code === 'BASE') {
            return back()->withErrors(['scenario' => 'Le scénario de base ne peut pas être supprimé.']);
        }
        $scenario->delete();
        return redirect()->route('scenarios.index')->with('ok', 'Scénario supprimé.');
    }
}
