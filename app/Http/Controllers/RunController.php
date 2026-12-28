<?php

namespace App\Http\Controllers;

use App\Jobs\RunModelJob;
use App\Models\ModelRun;
use App\Models\Scenario;
use App\Services\Model\ModelRunner;
use Illuminate\Http\Request;

class RunController extends Controller
{
    public function index(Scenario $scenario)
    {
        return view('runs.index', ['scenario' => $scenario, 'runs' => $scenario->runs()->limit(30)->get(),
            'modules' => app(\App\Services\Model\SyntheseService::class)->modules()]);
    }

    public function store(Request $request, Scenario $scenario, ModelRunner $runner)
    {
        $this->authorize('edit-data');
        if (config('ayorou.run_sync')) {
            $run = $runner->run($scenario, $request->user()->id);
            $ok = in_array($run->status, ['success', 'warning'], true);
            return redirect()->route('runs.index', $scenario)->with($ok ? 'ok' : 'err',
                $run->status === 'success' ? 'Calcul terminé, modèle convergé.' : ($ok ? 'Calcul terminé avec avertissements : consultez le journal.' : 'Le calcul a échoué : consultez le journal.'));
        }
        $run = ModelRun::create(['scenario_id' => $scenario->id, 'user_id' => $request->user()->id, 'status' => 'pending', 'mod_cal' => $scenario->mod_cal]);
        RunModelJob::dispatch($run);
        return redirect()->route('runs.index', $scenario)->with('ok', 'Calcul mis en file d\'attente (php artisan queue:work).');
    }
}
