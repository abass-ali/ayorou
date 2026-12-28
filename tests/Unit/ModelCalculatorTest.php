<?php

namespace Tests\Unit;

use App\Services\Model\FormulaEngine;
use App\Services\Model\ModelCalculator;
use App\Support\DemoData;
use PHPUnit\Framework\TestCase;

class ModelCalculatorTest extends TestCase
{
    public function test_modele_de_demonstration_converge_et_respecte_les_identites(): void
    {
        $catalog = require __DIR__ . '/../../database/seeders/data/catalog.php';
        $formulas = array_values(array_map(fn ($s) => ['code' => $s['code'], 'formula' => $s['formula']], array_filter($catalog['series'], fn ($s) => $s['formula'])));
        $values = [];
        foreach (DemoData::baseState() as $c => $v) {
            $values[$c][DemoData::BASE_YEAR] = $v;
        }
        foreach (DemoData::hypotheses() as $c => $arr) {
            foreach ($arr as $i => $v) {
                $values[$c][DemoData::FIRST_YEAR + $i] = $v;
            }
        }
        $st = (new ModelCalculator(new FormulaEngine()))->calculate($formulas, $values, DemoData::FIRST_YEAR, DemoData::LAST_YEAR);
        $this->assertTrue($st['converged'], implode(' | ', $st['warnings']));
        foreach (range(2019, 2027) as $y) {
            $this->assertEqualsWithDelta($values['PIB_REEL'][$y] * $values['DEFL'][$y], $values['PIB_NOM'][$y], 1e-6);
            $this->assertEqualsWithDelta($values['DETTE_ENC'][$y - 1] - $values['SOLDE_GLOBAL'][$y], $values['DETTE_ENC'][$y], 1e-4);
        }
    }
}
