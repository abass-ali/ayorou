<?php

namespace App\Services\Excel;

use App\Models\Module;
use App\Models\Scenario;
use App\Services\Model\SyntheseService;
use App\Services\Model\TreSolver;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Export Excel d'un scénario : une feuille par module (code | libellé | unité | années...), une feuille TRE à plat,
 * une feuille CRITERES et une feuille LISEZ-MOI. Le même format est relu par ExcelImporter (aller-retour).
 */
class ExcelExporter
{
    private const NAVY = '1F3A5F';

    public function __construct(private SyntheseService $synthese)
    {
    }

    /** @param string[]|null $moduleCodes null = tous les modules */
    public function workbook(Scenario $scenario, ?array $moduleCodes = null): Spreadsheet
    {
        $book = new Spreadsheet();
        $book->getProperties()->setTitle("AYOROU — {$scenario->name}")->setCreator('Plateforme AYOROU');
        $this->readme($book->getActiveSheet(), $scenario);

        $modules = Module::orderBy('sort')->when($moduleCodes, fn ($q) => $q->whereIn('code', $moduleCodes))->get();
        foreach ($modules as $module) {
            if ($module->code === 'TRE') {
                $this->treSheet($book->createSheet(), $scenario);
                continue;
            }
            $this->moduleSheet($book->createSheet(), $scenario, $module);
        }
        if (!$moduleCodes || in_array('SYNTHESE', $moduleCodes, true)) {
            $this->criteriaSheet($book->createSheet(), $scenario);
        }
        $book->setActiveSheetIndex(0);
        return $book;
    }

    public function write(Spreadsheet $book, string $path): void
    {
        (new Xlsx($book))->save($path);
    }

    private function readme($ws, Scenario $s): void
    {
        $ws->setTitle('LISEZ-MOI');
        $lines = [
            ['PLATEFORME AYOROU — export du scénario ' . $s->name, true],
            ['Code du scénario : ' . $s->code . '   ·   ModCal : ' . $s->mod_cal . '   ·   Statut : ' . $s->status],
            ['Période : ' . $s->start_year . ' – ' . $s->last_year . '   ·   Première année de projection : ' . $s->first_projection_year],
            ['Unité des montants : ' . config('ayorou.unit') . ' ; les ratios sont des fractions affichées en %.'],
            ['Exporté le ' . now()->format('d/m/Y H:i')],
            [''],
            ['Format de réimport', true],
            ['• Une feuille par module (HYPO, PIB, TOFE, DETTE, BDP, MONNAIE, CADRE, SYNTHESE) : en-tête « Code | Libellé | Unité | années ».'],
            ['• La colonne Code identifie la série : ne la modifiez pas. Les libellés et unités sont ignorés à l\'import.'],
            ['• Seules les hypothèses (séries saisies) et les données historiques sont importées ; les séries calculées des années de projection sont recalculées par le modèle.'],
            ['• Feuille TRE : une ligne par année et par produit, colonnes PROD, IMP, TAXES, CI, CF_MEN, CF_APU, FBCF, STOCKS, EXP.'],
            ['• Cellules jaunes = saisies ; grises = calculées.'],
        ];
        foreach ($lines as $i => $l) {
            $ws->setCellValue('A' . ($i + 1), $l[0]);
            if (!empty($l[1])) {
                $ws->getStyle('A' . ($i + 1))->getFont()->setBold(true)->setSize(12);
            }
        }
        $ws->getColumnDimension('A')->setWidth(120);
    }

    private function moduleSheet($ws, Scenario $s, Module $module): void
    {
        $ws->setTitle($module->code);
        $data = $this->synthese->module($s, $module->code);
        $years = $s->years();
        $ws->setCellValue('A1', $module->name . ' — scénario ' . $s->name);
        $ws->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $ws->setCellValue('A2', $module->description);

        $headers = array_merge(['Code', 'Libellé', 'Unité'], $years);
        foreach ($headers as $i => $h) {
            $ws->setCellValue(Coordinate::stringFromColumnIndex($i + 1) . '4', $h);
        }
        $last = Coordinate::stringFromColumnIndex(count($headers));
        $ws->getStyle("A4:{$last}4")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::NAVY]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        $row = 5;
        foreach ($data['series'] as $series) {
            $ws->setCellValue("A$row", $series->code);
            $ws->setCellValue("B$row", $series->label);
            $ws->setCellValue("C$row", $series->unit);
            $ws->getStyle("B$row")->getAlignment()->setIndent(min(3, (int) $series->level));
            if ($series->kind === 'total') {
                $ws->getStyle("A$row:{$last}$row")->getFont()->setBold(true);
            }
            $format = $series->is_percentage ? '0.0%' : '#,##0' . ($series->decimals > 0 ? '.' . str_repeat('0', $series->decimals) : '');
            foreach ($years as $i => $y) {
                $col = Coordinate::stringFromColumnIndex($i + 4);
                $v = $data['values'][$series->id][$y] ?? null;
                if ($v !== null) {
                    $ws->setCellValue("$col$row", $v);
                }
                $ws->getStyle("$col$row")->getNumberFormat()->setFormatCode($format);
                $editable = $series->kind === 'input' || ($series->kind !== 'solver' && !$s->isProjection($y));
                $ws->getStyle("$col$row")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($editable ? 'FFF9DB' : 'EEEEEE');
            }
            $row++;
        }
        $ws->getColumnDimension('A')->setWidth(16);
        $ws->getColumnDimension('B')->setWidth(52);
        $ws->getColumnDimension('C')->setWidth(12);
        for ($i = 4; $i <= count($headers); $i++) {
            $ws->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setWidth(12);
        }
        $ws->freezePane('D5');
    }

    private function treSheet($ws, Scenario $s): void
    {
        $ws->setTitle('TRE');
        $ws->setCellValue('A1', 'Tableau ressources-emplois — scénario ' . $s->name . ' (' . config('ayorou.unit') . ')');
        $ws->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $cols = TreSolver::COLS;
        $headers = array_merge(['Année', 'Produit', 'Libellé'], $cols, ['Total ressources', 'Total emplois', 'Écart']);
        foreach ($headers as $i => $h) {
            $ws->setCellValue(Coordinate::stringFromColumnIndex($i + 1) . '3', $h);
        }
        $last = Coordinate::stringFromColumnIndex(count($headers));
        $ws->getStyle("A3:{$last}3")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::NAVY]],
        ]);
        $products = DB::table('tre_products')->orderBy('sort')->get()->keyBy('id');
        $cells = [];
        foreach (DB::table('tre_cells')->where('scenario_id', $s->id)->get() as $c) {
            $cells[(int) $c->year][$c->product_id][$c->column_code] = (float) $c->value;
        }
        ksort($cells);
        $row = 4;
        foreach ($cells as $year => $byProduct) {
            foreach ($products as $pid => $p) {
                if (!isset($byProduct[$pid])) {
                    continue;
                }
                $ws->setCellValue("A$row", $year);
                $ws->setCellValue("B$row", $p->code);
                $ws->setCellValue("C$row", $p->label);
                foreach ($cols as $i => $col) {
                    $ws->setCellValue(Coordinate::stringFromColumnIndex($i + 4) . $row, $byProduct[$pid][$col] ?? 0);
                }
                // colonnes D..L = PROD, IMP, TAXES, CI, CF_MEN, CF_APU, FBCF, STOCKS, EXP ; M = ressources, N = emplois, O = écart
                $ws->setCellValue("M$row", "=SUM(D$row:F$row)");
                $ws->setCellValue("N$row", "=SUM(G$row:L$row)");
                $ws->setCellValue("O$row", "=M$row-N$row");
                $row++;
            }
        }
        $ws->getStyle("D4:O$row")->getNumberFormat()->setFormatCode('#,##0.00');
        $ws->getColumnDimension('C')->setWidth(34);
        $ws->freezePane('D4');
    }

    private function criteriaSheet($ws, Scenario $s): void
    {
        $ws->setTitle('CRITERES');
        $years = range($s->first_projection_year, $s->last_year);
        $criteria = $this->synthese->criteria($s, $years);
        $ws->setCellValue('A1', 'Critères de convergence — scénario ' . $s->name);
        $ws->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $headers = array_merge(['Critère', 'Seuil'], $years);
        foreach ($headers as $i => $h) {
            $ws->setCellValue(Coordinate::stringFromColumnIndex($i + 1) . '3', $h);
        }
        $row = 4;
        foreach ($criteria as $c) {
            $ws->setCellValue("A$row", $c['criterion']->label);
            $ws->setCellValue("B$row", $c['criterion']->threshold);
            $ws->getStyle("B$row")->getNumberFormat()->setFormatCode('0.0%');
            foreach ($years as $i => $y) {
                $col = Coordinate::stringFromColumnIndex($i + 3);
                $cell = $c['cells'][$y];
                if ($cell['value'] !== null) {
                    $ws->setCellValue("$col$row", $cell['value']);
                    $ws->getStyle("$col$row")->getNumberFormat()->setFormatCode('0.0%');
                    $ws->getStyle("$col$row")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($cell['ok'] ? 'C6EFCE' : 'FFC7CE');
                }
            }
            $row++;
        }
        $ws->getColumnDimension('A')->setWidth(60);
        $ws->getStyle('A3:' . Coordinate::stringFromColumnIndex(count($headers)) . '3')->getFont()->setBold(true);
    }
}
