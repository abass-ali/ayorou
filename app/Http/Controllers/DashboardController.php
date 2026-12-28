<?php

namespace App\Http\Controllers;

use App\Models\ModelRun;
use App\Models\Scenario;
use App\Services\Model\SyntheseService;

class DashboardController extends Controller
{
    public function index(SyntheseService $synthese)
    {
        $scenarios = Scenario::orderBy('id')->get();
        $current = $scenarios->firstWhere('code', 'BASE') ?? $scenarios->first();
        $kpis = [];
        $years = [];
        if ($current) {
            $years = range($current->first_projection_year, $current->last_year);
            foreach (['S_G_PIB', 'S_INFL', 'S_SOLDE_PIB', 'S_DETTE_PIB', 'S_SOLDE_COUR'] as $code) {
                $kpis[$code] = $synthese->seriesByScenario([$current->id], $code)[$current->id] ?? [];
            }
        }
        $runs = ModelRun::with('scenario')->latest()->limit(5)->get();
        return view('dashboard', compact('scenarios', 'current', 'kpis', 'years', 'runs'));
    }
}
