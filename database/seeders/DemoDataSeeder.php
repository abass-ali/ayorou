<?php

namespace Database\Seeders;

use App\Models\Scenario;
use App\Models\User;
use App\Services\Model\FormulaEngine;
use App\Services\Model\ModelCalculator;
use App\Services\Model\ModelRunner;
use App\Services\Model\TreSolver;
use App\Support\DemoData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Données FICTIVES : utilisateurs, scénario BASE (2018-2027, projection dès 2023), historique 2019-2022 fabriqué
 * par le moteur lui-même, TRE 2018-2022, puis un premier calcul des années 2023-2027 via ModelRunner.
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $users = [
            ['admin@ayorou.local', 'Administrateur', 'admin'],
            ['analyste@ayorou.local', 'Analyste', 'analyste'],
            ['lecteur@ayorou.local', 'Lecteur', 'lecteur'],
        ];
        foreach ($users as [$email, $name, $role]) {
            User::updateOrCreate(['email' => $email], ['name' => $name, 'role' => $role, 'password' => Hash::make(env('AYOROU_DEMO_PASSWORD', 'ChangeMe!2026'))]);
        }
        $admin = User::where('email', 'admin@ayorou.local')->first();

        if (Scenario::where('code', 'BASE')->exists()) {
            $this->command?->info('Scénario BASE déjà présent : données de démonstration non rechargées.');
            return;
        }

        $scenario = Scenario::create([
            'code' => 'BASE', 'name' => 'Scénario de base (données fictives)', 'description' => 'Jeu de démonstration — à remplacer par les données AYOROU réelles.',
            'mod_cal' => 1, 'start_year' => DemoData::BASE_YEAR, 'first_projection_year' => DemoData::LAST_HISTORICAL + 1,
            'last_year' => DemoData::LAST_YEAR, 'status' => 'valide', 'created_by' => $admin?->id,
        ]);

        $idByCode = DB::table('series')->pluck('id', 'code')->all();
        $formulas = DB::table('series')->join('modules', 'modules.code', '=', 'series.module_code')->whereNotNull('formula')
            ->orderBy('modules.sort')->orderBy('series.sort')->get(['series.code', 'series.formula'])
            ->map(fn ($s) => ['code' => $s->code, 'formula' => $s->formula])->all();

        // 1) valeurs de l'année de base + hypothèses
        $values = [];
        foreach (DemoData::baseState() as $code => $v) {
            $values[$code][DemoData::BASE_YEAR] = $v;
        }
        foreach (DemoData::hypotheses() as $code => $arr) {
            foreach ($arr as $i => $v) {
                $values[$code][DemoData::FIRST_YEAR + $i] = $v;
            }
        }

        // 2) historique fabriqué : on calcule 2019..2022 avec le moteur
        $calc = new ModelCalculator(new FormulaEngine(), config('ayorou.tolerance'), config('ayorou.max_iterations'));
        $calc->calculate($formulas, $values, DemoData::FIRST_YEAR, DemoData::LAST_HISTORICAL);

        $rows = [];
        $now = now();
        $inputs = array_keys(DemoData::hypotheses());
        foreach ($values as $code => $byYear) {
            if (!isset($idByCode[$code])) {
                continue;
            }
            foreach ($byYear as $year => $v) {
                $isInput = in_array($code, $inputs, true);
                if ($year > DemoData::LAST_HISTORICAL && !$isInput) {
                    continue;   // les valeurs calculées des années de projection seront produites par ModelRunner
                }
                $rows[] = ['scenario_id' => $scenario->id, 'series_id' => $idByCode[$code], 'year' => $year, 'value' => $v,
                    'status' => $year > DemoData::LAST_HISTORICAL ? 'hypothese' : 'historique', 'updated_by' => $admin?->id, 'updated_at' => $now];
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('series_values')->insert($chunk);
        }

        // 3) TRE : année de base équilibrée puis 2019..2022 projetés avec la croissance du PIB nominal (ModCal 1)
        $products = DB::table('tre_products')->pluck('id', 'code')->all();
        $tre = new TreSolver();
        $cells = DemoData::treBase();
        $treRows = [];
        $push = function (int $year, array $cells) use (&$treRows, $products, $scenario) {
            foreach ($cells as $p => $row) {
                foreach (TreSolver::COLS as $col) {
                    $treRows[] = ['scenario_id' => $scenario->id, 'year' => $year, 'product_id' => $products[$p], 'column_code' => $col, 'value' => $row[$col]];
                }
            }
        };
        $push(DemoData::BASE_YEAR, $cells);
        for ($y = DemoData::FIRST_YEAR; $y <= DemoData::LAST_HISTORICAL; $y++) {
            $g = $values['PIB_NOM'][$y] / $values['PIB_NOM'][$y - 1] - 1;
            $res = $tre->balance($tre->project($cells, $g), 1, 0.835, 0.15);
            $cells = $res['cells'];
            $push($y, $cells);
        }
        foreach (array_chunk($treRows, 500) as $chunk) {
            DB::table('tre_cells')->insert($chunk);
        }

        // 4) premier calcul des années de projection
        $run = app(ModelRunner::class)->run($scenario, $admin?->id);
        $this->command?->info('Premier calcul : ' . $run->status);
    }
}
