<?php

namespace App\Services\Excel;

use App\Models\Scenario;
use App\Models\Series;
use App\Services\AuditService;
use App\Services\Model\TreSolver;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Import Excel en deux temps : parse() contrôle le fichier sans rien écrire (aperçu avec erreurs),
 * apply() écrit en base dans une transaction. Les séries calculées des années de projection sont ignorées
 * (elles sont recalculées par le modèle) ; les données historiques de toutes les séries sont acceptées.
 */
class ExcelImporter
{
    /**
     * @return array{values: array<int,array{series_id:int,code:string,year:int,value:float,status:string}>, tre: array, errors: string[], summary: array}
     */
    public function parse(Scenario $scenario, string $path): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $book = $reader->load($path);

        $series = Series::all()->keyBy('code');
        $products = DB::table('tre_products')->pluck('id', 'code')->all();
        $maxErrors = config('ayorou.import_max_errors');

        $values = [];
        $tre = [];
        $errors = [];
        $sheets = [];
        $ignored = ['calculated_projection' => 0, 'solver' => 0, 'out_of_range' => 0, 'empty' => 0];

        foreach ($book->getWorksheetIterator() as $ws) {
            $name = strtoupper(trim($ws->getTitle()));
            if ($name === 'TRE') {
                $n = $this->parseTre($ws, $scenario, $products, $tre, $errors, $maxErrors);
                $sheets[] = ['name' => $ws->getTitle(), 'type' => 'TRE', 'cells' => $n];
                continue;
            }
            if (!DB::table('modules')->where('code', $name)->exists()) {
                $sheets[] = ['name' => $ws->getTitle(), 'type' => 'ignorée', 'cells' => 0];
                continue;
            }
            $n = $this->parseModule($ws, $scenario, $series, $values, $errors, $ignored, $maxErrors);
            $sheets[] = ['name' => $ws->getTitle(), 'type' => 'module', 'cells' => $n];
        }

        $summary = [
            'sheets' => $sheets,
            'value_cells' => count($values),
            'tre_cells' => array_sum(array_map(fn ($byP) => array_sum(array_map('count', $byP)), $tre)),
            'ignored' => $ignored,
            'error_count' => count($errors),
            'sample' => array_slice(array_map(fn ($v) => ['code' => $v['code'], 'year' => $v['year'], 'value' => $v['value'], 'status' => $v['status']], $values), 0, 15),
        ];
        return ['values' => array_values($values), 'tre' => $tre, 'errors' => $errors, 'summary' => $summary];
    }

    public function apply(Scenario $scenario, array $parsed, ?int $userId): array
    {
        return DB::transaction(function () use ($scenario, $parsed, $userId) {
            $now = now();
            $rows = [];
            foreach ($parsed['values'] as $v) {
                $rows[] = ['scenario_id' => $scenario->id, 'series_id' => $v['series_id'], 'year' => $v['year'], 'value' => $v['value'],
                    'status' => $v['status'], 'updated_by' => $userId, 'updated_at' => $now];
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('series_values')->upsert($chunk, ['scenario_id', 'series_id', 'year'], ['value', 'status', 'updated_by', 'updated_at']);
            }

            $products = DB::table('tre_products')->pluck('id', 'code')->all();
            $treRows = [];
            foreach ($parsed['tre'] as $year => $byProduct) {
                foreach ($byProduct as $code => $cols) {
                    foreach ($cols as $col => $val) {
                        $treRows[] = ['scenario_id' => $scenario->id, 'year' => $year, 'product_id' => $products[$code], 'column_code' => $col, 'value' => $val];
                    }
                }
            }
            foreach (array_chunk($treRows, 500) as $chunk) {
                DB::table('tre_cells')->upsert($chunk, ['scenario_id', 'year', 'product_id', 'column_code'], ['value']);
            }

            AuditService::log('import', $scenario, $userId, null, null, null, null, ['values' => count($rows), 'tre_cells' => count($treRows)]);
            return ['values' => count($rows), 'tre_cells' => count($treRows)];
        });
    }

    // ------------------------------------------------------------------ feuille de module
    private function parseModule(Worksheet $ws, Scenario $s, $series, array &$values, array &$errors, array &$ignored, int $maxErrors): int
    {
        $rows = $ws->toArray(null, true, false, false);
        $headerRow = null;
        foreach ($rows as $i => $r) {
            if (is_string($r[0] ?? null) && strtolower(trim($r[0])) === 'code') {
                $headerRow = $i;
                break;
            }
        }
        if ($headerRow === null) {
            $this->error($errors, "Feuille {$ws->getTitle()} : en-tête « Code » introuvable (ligne d'en-tête : Code | Libellé | Unité | années).", $maxErrors);
            return 0;
        }
        $yearCols = [];
        foreach ($rows[$headerRow] as $c => $h) {
            if ($c >= 3 && is_numeric($h) && (int) $h >= 1900 && (int) $h <= 2200) {
                $yearCols[$c] = (int) $h;
            }
        }
        $count = 0;
        for ($i = $headerRow + 1; $i < count($rows); $i++) {
            $code = strtoupper(trim((string) ($rows[$i][0] ?? '')));
            if ($code === '') {
                continue;
            }
            $line = $i + 1;
            if (!isset($series[$code])) {
                $this->error($errors, "{$ws->getTitle()} ligne $line : code de série inconnu « $code »", $maxErrors);
                continue;
            }
            $serie = $series[$code];
            foreach ($yearCols as $c => $year) {
                $raw = $rows[$i][$c] ?? null;
                if ($raw === null || $raw === '') {
                    $ignored['empty']++;
                    continue;
                }
                $val = $this->toNumber($raw);
                if ($val === null) {
                    $this->error($errors, "{$ws->getTitle()} ligne $line, année $year : valeur non numérique « $raw »", $maxErrors);
                    continue;
                }
                if ($year < $s->start_year || $year > $s->last_year) {
                    $ignored['out_of_range']++;
                    continue;
                }
                $projection = $s->isProjection($year);
                if ($serie->kind === 'solver') {
                    $ignored['solver']++;
                    continue;
                }
                if ($serie->kind !== 'input' && $projection) {
                    $ignored['calculated_projection']++;
                    continue;
                }
                $values[$serie->id . '-' . $year] = ['series_id' => $serie->id, 'code' => $code, 'year' => $year, 'value' => $val, 'status' => $projection ? 'hypothese' : 'historique'];
                $count++;
            }
        }
        return $count;
    }

    // ------------------------------------------------------------------ feuille TRE
    private function parseTre(Worksheet $ws, Scenario $s, array $products, array &$tre, array &$errors, int $maxErrors): int
    {
        $rows = $ws->toArray(null, true, false, false);
        $headerRow = null;
        foreach ($rows as $i => $r) {
            $h = strtolower(trim((string) ($r[0] ?? '')));
            if (in_array($h, ['année', 'annee'], true)) {
                $headerRow = $i;
                break;
            }
        }
        if ($headerRow === null) {
            $this->error($errors, 'Feuille TRE : en-tête « Année » introuvable.', $maxErrors);
            return 0;
        }
        $colIndex = [];
        foreach ($rows[$headerRow] as $c => $h) {
            $h = strtoupper(trim((string) $h));
            if (in_array($h, TreSolver::COLS, true)) {
                $colIndex[$h] = $c;
            }
        }
        $missing = array_diff(TreSolver::COLS, array_keys($colIndex));
        if ($missing) {
            $this->error($errors, 'Feuille TRE : colonnes manquantes : ' . implode(', ', $missing), $maxErrors);
            return 0;
        }
        $n = 0;
        for ($i = $headerRow + 1; $i < count($rows); $i++) {
            $r = $rows[$i];
            if (!is_numeric($r[0] ?? null)) {
                continue;
            }
            $year = (int) $r[0];
            $code = strtoupper(trim((string) ($r[1] ?? '')));
            $line = $i + 1;
            if (!isset($products[$code])) {
                $this->error($errors, "TRE ligne $line : produit inconnu « $code »", $maxErrors);
                continue;
            }
            if ($year < $s->start_year || $year > $s->last_year) {
                continue;
            }
            foreach ($colIndex as $col => $c) {
                $val = $this->toNumber($r[$c] ?? 0);
                if ($val === null) {
                    $this->error($errors, "TRE ligne $line, colonne $col : valeur non numérique", $maxErrors);
                    continue;
                }
                $tre[$year][$code][$col] = $val;
                $n++;
            }
        }
        return $n;
    }

    // ------------------------------------------------------------------ utilitaires
    /** Convertit une cellule en nombre : accepte « 1 234,5 », « 4,5 % » (-> 0,045), les nombres natifs. */
    private function toNumber(mixed $raw): ?float
    {
        if (is_int($raw) || is_float($raw)) {
            return (float) $raw;
        }
        if (!is_string($raw)) {
            return null;
        }
        $s = str_replace(["\u{00A0}", ' '], '', trim($raw));
        $pct = str_ends_with($s, '%');
        $s = rtrim($s, '%');
        $s = str_replace(',', '.', $s);
        if ($s === '' || !is_numeric($s)) {
            return null;
        }
        return $pct ? (float) $s / 100 : (float) $s;
    }

    private function error(array &$errors, string $message, int $max): void
    {
        if (count($errors) < $max) {
            $errors[] = $message;
        } elseif (count($errors) === $max) {
            $errors[] = "… autres erreurs non listées (limite de $max atteinte).";
        }
    }
}
