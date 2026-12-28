<?php

namespace App\Http\Controllers;

use App\Models\Module;
use App\Models\Series;
use App\Services\AuditService;
use App\Services\SeriesCatalogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Gestion des intitulés et des rubriques (séries) de chaque module.
 * Le catalogue est commun à tous les scénarios : renommer une rubrique la renomme partout.
 * - analyste/admin : intitulés, unités, décimales, niveau d'indentation, ordre, description, nouvelles rubriques saisies ;
 * - admin : type, formule, nouvelles rubriques calculées, suppression.
 */
class CatalogController extends Controller
{
    public function index(Request $request, ?string $module = null)
    {
        $modules = Module::orderBy('sort')->get();
        $current = $modules->firstWhere('code', strtoupper($module ?? $request->query('module', 'PIB'))) ?? $modules->first();
        $series = Series::where('module_code', $current->code)->orderBy('sort')->get();
        $solverLocked = $current->code === 'TRE';
        return view('catalogue.index', compact('modules', 'current', 'series', 'solverLocked'));
    }

    public function update(Request $request, string $module, SeriesCatalogService $catalog)
    {
        $this->authorize('edit-data');
        $mod = Module::findOrFail(strtoupper($module));
        $isAdmin = $request->user()->can('admin');
        $errors = [];
        $changes = 0;

        DB::transaction(function () use ($request, $mod, $catalog, $isAdmin, &$errors, &$changes) {
            $name = trim((string) $request->input('module_name', $mod->name));
            if ($name !== '' && ($name !== $mod->name || $request->input('module_description') !== $mod->description)) {
                $mod->update(['name' => mb_substr($name, 0, 100), 'description' => $request->input('module_description')]);
                AuditService::log('module_update', null, $request->user()->id, null, null, null, null, ['module' => $mod->code, 'name' => $name]);
                $changes++;
            }

            $series = Series::where('module_code', $mod->code)->get()->keyBy('id');
            foreach ((array) $request->input('series', []) as $id => $in) {
                $s = $series[(int) $id] ?? null;
                if (!$s || !is_array($in)) {
                    continue;
                }
                $label = trim((string) ($in['label'] ?? ''));
                if ($label === '' || mb_strlen($label) > 200) {
                    $errors[] = "{$s->code} : l'intitulé est obligatoire (200 caractères maximum).";
                    continue;
                }
                $new = [
                    'label' => $label,
                    'unit' => ($in['unit'] ?? '') === '' ? null : mb_substr(trim($in['unit']), 0, 30),
                    'decimals' => max(0, min(6, (int) ($in['decimals'] ?? $s->decimals))),
                    'level' => max(0, min(3, (int) ($in['level'] ?? $s->level))),
                    'sort' => (int) ($in['sort'] ?? $s->sort),
                    'description' => ($in['description'] ?? '') === '' ? null : trim($in['description']),
                ];
                if ($isAdmin && $s->kind !== 'solver') {
                    $kind = $in['kind'] ?? $s->kind;
                    $formula = trim((string) ($in['formula'] ?? ''));
                    if (!in_array($kind, ['input', 'calculated', 'ratio', 'total'], true)) {
                        $kind = $s->kind;
                    }
                    if ($kind === 'input') {
                        $formula = null;
                    } elseif ($formula === '') {
                        $errors[] = "{$s->code} : une rubrique calculée doit avoir une formule.";
                        continue;
                    } else {
                        $fe = $catalog->checkFormula($formula, $s->code);
                        if ($fe) {
                            $errors[] = "{$s->code} : " . implode(' ', $fe);
                            continue;
                        }
                    }
                    $new += ['kind' => $kind, 'formula' => $formula];
                }
                $diff = array_filter($new, fn ($v, $k) => $s->{$k} != $v, ARRAY_FILTER_USE_BOTH);
                if ($diff) {
                    $s->update($new);
                    AuditService::log('series_update', null, $request->user()->id, $s->code, null, null, null, ['changes' => array_keys($diff)]);
                    $changes++;
                }
            }
        });

        $back = back()->with('ok', $changes ? "$changes modification(s) enregistrée(s)." . ($isAdmin ? ' Si vous avez modifié des formules, relancez le calcul.' : '') : 'Aucune modification.');
        return $errors ? $back->withErrors($errors) : $back;
    }

    public function store(Request $request, string $module, SeriesCatalogService $catalog)
    {
        $this->authorize('edit-data');
        $mod = Module::findOrFail(strtoupper($module));
        $data = $request->validate([
            'code' => ['required', 'regex:/^[A-Z][A-Z0-9_]{1,59}$/', 'unique:series,code'],
            'label' => 'required|string|max:200',
            'unit' => 'nullable|string|max:30',
            'kind' => 'required|in:input,calculated,ratio,total',
            'formula' => 'nullable|string',
            'decimals' => 'required|integer|min:0|max:6',
            'level' => 'required|integer|min:0|max:3',
            'is_percentage' => 'nullable|boolean',
        ], ['code.regex' => 'Le code doit commencer par une lettre majuscule et ne contenir que A-Z, 0-9 et _ (ex. EXPORT_OR).']);

        $formula = trim((string) ($data['formula'] ?? ''));
        if ($data['kind'] !== 'input') {
            $this->authorize('admin');
            if ($formula === '') {
                return back()->withErrors(['formula' => 'Une rubrique calculée doit avoir une formule.'])->withInput();
            }
            if ($fe = $catalog->checkFormula($formula, $data['code'])) {
                return back()->withErrors(['formula' => implode(' ', $fe)])->withInput();
            }
        } else {
            $formula = null;
        }
        $sort = (int) Series::where('module_code', $mod->code)->max('sort') + 10;
        $series = Series::create([
            'module_code' => $mod->code, 'code' => $data['code'], 'label' => $data['label'], 'unit' => $data['unit'] ?? null,
            'kind' => $data['kind'], 'formula' => $formula, 'decimals' => $data['decimals'], 'level' => $data['level'],
            'is_percentage' => (bool) ($data['is_percentage'] ?? false), 'sort' => $sort,
        ]);
        AuditService::log('series_create', null, $request->user()->id, $series->code, null, null, null, ['module' => $mod->code]);
        return back()->with('ok', "Rubrique {$series->code} ajoutée en fin de module. Renseignez ses valeurs dans l'onglet du module" . ($formula ? ', puis relancez le calcul.' : '.'));
    }

    public function destroy(Request $request, Series $series, SeriesCatalogService $catalog)
    {
        $this->authorize('admin');
        if ($series->kind === 'solver') {
            return back()->withErrors(['series' => 'Les rubriques du solveur TRE ne peuvent pas être supprimées.']);
        }
        if ($dep = $catalog->dependents($series)) {
            return back()->withErrors(['series' => "Suppression impossible : {$series->code} est utilisée par " . implode(', ', $dep) . '.']);
        }
        $code = $series->code;
        $series->delete();   // les valeurs associées sont supprimées en cascade
        AuditService::log('series_delete', null, $request->user()->id, $code);
        return back()->with('ok', "Rubrique $code supprimée (ainsi que ses valeurs dans tous les scénarios).");
    }
}
