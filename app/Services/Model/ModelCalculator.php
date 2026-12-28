<?php

namespace App\Services\Model;

/**
 * Calcul itératif année par année (équivalent de l'itération d'Excel dans AYOROU : 100 itérations, écart max 0,0001).
 *
 * - $formulas : liste ordonnée de ['code' => string, 'formula' => string]
 * - $values   : [code][année] => float, modifié par référence (séries saisies + séries calculées)
 *
 * Pour chaque année de $from à $to, les séries à formule sont recalculées en boucle (Gauss-Seidel, dans l'ordre
 * donné) jusqu'à ce que la variation maximale soit <= $tolerance (ou $maxIter atteint). Les références circulaires
 * (ex. intérêts sur dette moyenne) sont donc résolues comme dans Excel. Valeur de départ d'une série :
 * sa valeur de l'année précédente (ou 0).
 */
final class ModelCalculator
{
    public function __construct(
        private FormulaEngine $engine,
        private float $tolerance = 1e-6,
        private int $maxIter = 100,
    ) {
    }

    /**
     * @return array{years: array<int,array{iterations:int,max_change:float,converged:bool,unresolved:array<int,string>}>, converged:bool, iterations:int, max_error:float, warnings:array<int,string>}
     */
    public function calculate(array $formulas, array &$values, int $from, int $to): array
    {
        $stats = ['years' => [], 'converged' => true, 'iterations' => 0, 'max_error' => 0.0, 'warnings' => []];

        for ($year = $from; $year <= $to; $year++) {
            // valeur de départ = valeur de l'année précédente, sinon 0 (comme une cellule vide dans Excel)
            foreach ($formulas as $f) {
                $values[$f['code']][$year] = $values[$f['code']][$year - 1] ?? 0.0;
            }
            // closure (et non fn) : $values doit être lu par référence à chaque évaluation
            $resolve = function (string $code, int $lag) use (&$values, $year): ?float {
                return $values[$code][$year + $lag] ?? null;
            };

            $iter = 0;
            $maxChange = INF;
            $unresolved = [];
            while ($iter < $this->maxIter) {
                $iter++;
                $maxChange = 0.0;
                $unresolved = [];
                foreach ($formulas as $f) {
                    $v = $this->engine->evaluate($f['formula'], $resolve);
                    if ($v === null) {
                        $unresolved[] = $f['code'];
                        continue;
                    }
                    $old = $values[$f['code']][$year] ?? 0.0;
                    $maxChange = max($maxChange, abs($v - $old));
                    $values[$f['code']][$year] = $v;
                }
                if ($iter >= 2 && $maxChange <= $this->tolerance) {
                    break;
                }
            }
            $converged = $maxChange <= $this->tolerance;

            // les séries restées sans valeur (donnée manquante, division par zéro) sont retirées
            foreach ($unresolved as $code) {
                unset($values[$code][$year]);
            }
            if ($unresolved) {
                $stats['warnings'][] = "$year : valeur manquante ou division par zéro pour " . implode(', ', array_slice($unresolved, 0, 8)) . (count($unresolved) > 8 ? '…' : '');
            }
            if (!$converged) {
                $stats['warnings'][] = "$year : pas de convergence après {$this->maxIter} itérations (écart max " . sprintf('%.6g', $maxChange) . ')';
            }
            $stats['years'][$year] = ['iterations' => $iter, 'max_change' => $maxChange, 'converged' => $converged, 'unresolved' => $unresolved];
            $stats['converged'] = $stats['converged'] && $converged;
            $stats['iterations'] = max($stats['iterations'], $iter);
            $stats['max_error'] = max($stats['max_error'], $maxChange);
        }
        return $stats;
    }
}
