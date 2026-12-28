<?php

namespace Tests\Unit;

use App\Services\Model\FormulaEngine;
use PHPUnit\Framework\TestCase;

class FormulaEngineTest extends TestCase
{
    private function ev(string $f, array $vals = []): ?float
    {
        return (new FormulaEngine())->evaluate($f, fn ($c, $lag) => $vals[$c][2021 + $lag] ?? null);
    }

    public function test_priorites_et_parentheses(): void
    {
        $this->assertSame(7.0, $this->ev('1 + 2 * 3'));
        $this->assertSame(9.0, $this->ev('(1 + 2) * 3'));
        $this->assertSame(512.0, $this->ev('2 ^ 3 ^ 2'));
    }

    public function test_retard_et_division_par_zero(): void
    {
        $vals = ['A' => [2020 => 10.0, 2021 => 12.0], 'Z' => [2021 => 0.0]];
        $this->assertSame(12.0, $this->ev('A[-1] * (1 + 0.2)', $vals));
        $this->assertNull($this->ev('A / Z', $vals));
        $this->assertSame(99.0, $this->ev('IFERR(A / Z, 99)', $vals));
    }

    public function test_valeur_manquante_se_propage(): void
    {
        $this->assertNull($this->ev('A + INCONNU', ['A' => [2021 => 1.0]]));
    }

    public function test_syntaxe_invalide(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new FormulaEngine())->parse('1 + * 2');
    }
}
