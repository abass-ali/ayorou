<?php

namespace App\Http\Controllers;

use App\Models\ImportBatch;
use App\Models\Module;
use App\Models\Scenario;
use App\Services\AuditService;
use App\Services\Excel\ExcelExporter;
use App\Services\Excel\ExcelImporter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ExcelController extends Controller
{
    public function index(Scenario $scenario)
    {
        return view('excel.index', [
            'scenario' => $scenario, 'modules' => Module::orderBy('sort')->get(),
            'batches' => ImportBatch::where('scenario_id', $scenario->id)->latest()->limit(10)->get(),
        ]);
    }

    public function export(Request $request, Scenario $scenario, ExcelExporter $exporter)
    {
        $codes = $request->query('modules') ? array_map('strtoupper', (array) $request->query('modules')) : null;
        $book = $exporter->workbook($scenario, $codes);
        $name = 'AYOROU_' . $scenario->code . '_' . now()->format('Ymd_His') . '.xlsx';
        $tmp = tempnam(sys_get_temp_dir(), 'ayo') . '.xlsx';
        $exporter->write($book, $tmp);
        AuditService::log('export', $scenario, $request->user()->id, null, null, null, null, ['modules' => $codes]);
        return response()->download($tmp, $name)->deleteFileAfterSend(true);
    }

    /** Étape 1 : téléversement et contrôle (aucune écriture en base des données). */
    public function upload(Request $request, Scenario $scenario, ExcelImporter $importer)
    {
        $this->authorize('edit-data');
        abort_unless($scenario->isEditable(), 403, 'Scénario archivé.');
        $request->validate(['file' => 'required|file|mimes:xlsx,xlsm|max:' . (config('ayorou.import_max_mb') * 1024)]);
        $file = $request->file('file');
        $path = $file->storeAs('imports', now()->format('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.xlsx');
        try {
            $parsed = $importer->parse($scenario, Storage::path($path));
        } catch (\Throwable $e) {
            Storage::delete($path);
            return back()->withErrors(['file' => 'Fichier illisible : ' . $e->getMessage()]);
        }
        $batch = ImportBatch::create([
            'scenario_id' => $scenario->id, 'user_id' => $request->user()->id, 'filename' => $file->getClientOriginalName(),
            'path' => $path, 'status' => 'preview', 'summary' => $parsed['summary'] + ['errors' => $parsed['errors']],
        ]);
        return redirect()->route('excel.preview', [$scenario, $batch]);
    }

    public function preview(Scenario $scenario, ImportBatch $batch)
    {
        abort_unless($batch->scenario_id === $scenario->id, 404);
        return view('excel.preview', ['scenario' => $scenario, 'batch' => $batch, 'modules' => Module::orderBy('sort')->get()]);
    }

    /** Étape 2 : écriture en base (le fichier est relu pour appliquer exactement ce qui a été contrôlé). */
    public function apply(Request $request, Scenario $scenario, ImportBatch $batch, ExcelImporter $importer)
    {
        $this->authorize('edit-data');
        abort_unless($batch->scenario_id === $scenario->id && $batch->status === 'preview', 404);
        $parsed = $importer->parse($scenario, Storage::path($batch->path));
        if ($parsed['errors'] && !$request->boolean('ignore_errors')) {
            return back()->withErrors(['file' => 'Le fichier contient des erreurs : corrigez-le ou cochez « importer malgré les erreurs » (les lignes en erreur seront ignorées).']);
        }
        $result = $importer->apply($scenario, $parsed, $request->user()->id);
        $batch->update(['status' => 'applied', 'summary' => ($batch->summary ?? []) + ['applied' => $result]]);
        return redirect()->route('excel.index', $scenario)->with('ok', "Import appliqué : {$result['values']} valeurs et {$result['tre_cells']} cellules TRE. Relancez le calcul.");
    }
}
