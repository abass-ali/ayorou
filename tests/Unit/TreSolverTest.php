<?php

namespace Tests\Unit;

use App\Services\Model\TreSolver;
use App\Support\DemoData;
use PHPUnit\Framework\TestCase;

class TreSolverTest extends TestCase
{
    public function test_tre_de_base_est_equilibre_et_pib_coherent(): void
    {
        $r = (new TreSolver())->balance(DemoData::treBase(), 1, 0.835, 0.15);
        $this->assertTrue($r['converged']);
        $this->assertEqualsWithDelta(0.0, $r['ecart'], 1e-9);
        $this->assertEqualsWithDelta(9200.0, $r['pib'], 1e-6);
    }

    public function test_modcal2_converge_sous_la_tolerance(): void
    {
        $s = new TreSolver();
        $proj = $s->project(DemoData::treBase(), 0.08);
        $r = $s->balance($proj, 2, 0.835, 0.15);
        $this->assertTrue($r['converged']);
        $this->assertLessThanOrEqual(0.01 + 1e-9, abs($r['ecart']));
    }
}
