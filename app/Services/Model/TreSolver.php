<?php

namespace App\Services\Model;

/**
 * Moteur d'équilibrage du TRE (tableau ressources-emplois) - version de démonstration.
 *
 * Cellules : $cells[codeProduit][codeColonne] = valeur (mrds FCFA)
 *   ressources : PROD, IMP, TAXES        emplois : CI, CF_MEN, CF_APU, FBCF, STOCKS, EXP
 *
 * ModCal 1 : équilibre par le solde  -> la consommation finale des ménages de chaque produit est le résidu
 *            (ressources - autres emplois) ; l'écart est nul par construction.
 * ModCal 2 : équilibre par itérations -> consommation des ménages = propension à consommer x revenu disponible
 *            (réparti selon les parts de l'année précédente) ; l'offre s'ajuste ensuite par les importations
 *            jusqu'à ce que |écart par produit| <= tolérance (0,01 comme dans AYOROU).
 *
 * Les équations réelles d'AYOROU (marges, TVA, subventions, EBE...) sont à substituer ici (voir docs/MIGRATION_EXCEL.md).
 */
final class TreSolver
{
    public const RES = ['PROD', 'IMP', 'TAXES'];
    public const EMP = ['CI', 'CF_MEN', 'CF_APU', 'FBCF', 'STOCKS', 'EXP'];
    public const COLS = ['PROD', 'IMP', 'TAXES', 'CI', 'CF_MEN', 'CF_APU', 'FBCF', 'STOCKS', 'EXP'];

    /** Projette les cellules de l'année précédente avec le taux de croissance nominal $g (sauf CF_MEN, recalculée). */
    public function project(array $prev, float $g): array
    {
        $out = [];
        foreach ($prev as $p => $row) {
            foreach (self::COLS as $c) {
                $out[$p][$c] = (float) ($row[$c] ?? 0.0) * (1.0 + $g);
            }
        }
        return $out;
    }

    /**
     * @return array{cells:array, ecart:float, ecart_emploi:float, iterations:int, converged:bool, pib:float}
     */
    public function balance(array $cells, int $modCal, float $propension, float $prelevement, float $tolerance = 0.01, int $maxIter = 100): array
    {
        $products = array_keys($cells);
        if ($modCal === 1) {
            foreach ($products as $p) {
                $cells[$p]['CF_MEN'] = self::resources($cells[$p]) - (self::uses($cells[$p]) - $cells[$p]['CF_MEN']);
            }
            return $this->summary($cells, 1, true);
        }

        // ModCal 2
        $totalCf = array_sum(array_map(fn ($p) => $cells[$p]['CF_MEN'], $products));
        $shares = [];
        foreach ($products as $p) {
            $shares[$p] = $totalCf > 0 ? $cells[$p]['CF_MEN'] / $totalCf : 1 / max(1, count($products));
        }
        $va = array_sum(array_map(fn ($p) => $cells[$p]['PROD'] - $cells[$p]['CI'], $products));
        $cfTot = $propension * $va * (1.0 - $prelevement);
        foreach ($products as $p) {
            $cells[$p]['CF_MEN'] = $shares[$p] * $cfTot;
        }

        $iter = 0;
        $converged = false;
        while ($iter < $maxIter) {
            $iter++;
            $maxAbs = 0.0;
            foreach ($products as $p) {
                $ecart = self::resources($cells[$p]) - self::uses($cells[$p]);
                $maxAbs = max($maxAbs, abs($ecart));
                // si l'offre dépasse la demande, les importations baissent (et inversement)
                $cells[$p]['IMP'] = max(0.0, $cells[$p]['IMP'] - 0.5 * $ecart);
            }
            if ($maxAbs <= $tolerance) {
                $converged = true;
                break;
            }
        }
        return $this->summary($cells, $iter, $converged);
    }

    /** Total des ressources d'un produit. */
    public static function resources(array $row): float
    {
        return $row['PROD'] + $row['IMP'] + $row['TAXES'];
    }

    /** Total des emplois d'un produit. */
    public static function uses(array $row): float
    {
        return $row['CI'] + $row['CF_MEN'] + $row['CF_APU'] + $row['FBCF'] + $row['STOCKS'] + $row['EXP'];
    }

    private function summary(array $cells, int $iterations, bool $converged): array
    {
        $ecart = 0.0;
        $ecartEmploi = 0.0;
        $pib = 0.0;
        foreach ($cells as $row) {
            $r = self::resources($row);
            $e = self::uses($row);
            $ecart += $r - $e;
            $ecartEmploi += abs($r - $e);
            $pib += $row['PROD'] - $row['CI'];
        }
        return ['cells' => $cells, 'ecart' => $ecart, 'ecart_emploi' => $ecartEmploi, 'iterations' => $iterations, 'converged' => $converged, 'pib' => $pib];
    }
}
