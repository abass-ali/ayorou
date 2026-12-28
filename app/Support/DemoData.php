<?php

namespace App\Support;

/**
 * Données FICTIVES de démonstration (mêmes unités qu'AYOROU : milliards de FCFA, ratios en fraction).
 * Servent à amorcer un scénario "BASE" pour tester la plateforme ; à remplacer par l'import du classeur AYOROU.
 */
final class DemoData
{
    public const BASE_YEAR = 2018;          // année de départ (valeurs retardées)
    public const FIRST_YEAR = 2019;
    public const LAST_HISTORICAL = 2022;    // dernière année "historique" fictive
    public const LAST_YEAR = 2027;

    /** Valeurs de l'année de base nécessaires aux formules retardées [code => valeur 2018]. */
    public static function baseState(): array
    {
        return [
            'PIB_REEL' => 8000.0, 'DEFL' => 1.15, 'PIB_NOM' => 9200.0, 'REC_NF' => 120.0, 'DEP_SAL' => 450.0,
            'DETTE_ENC' => 3900.0, 'AEN' => 600.0, 'CNG' => 700.0, 'M2' => 3066.7,
        ];
    }

    /** Hypothèses par année 2019..2027 [code => [valeurs]]. */
    public static function hypotheses(): array
    {
        $constant = fn (float $v) => array_fill(0, 9, $v);
        return [
            'H_G_PIB'      => [0.059, 0.036, 0.014, 0.024, 0.024, 0.085, 0.065, 0.060, 0.055],
            'H_DEFL'       => [0.003, 0.005, 0.040, 0.045, 0.030, 0.025, 0.020, 0.020, 0.020],
            'H_INFL'       => [-0.025, 0.029, 0.038, 0.042, 0.037, 0.032, 0.028, 0.025, 0.025],
            'H_PART_PRIM'  => $constant(0.40),
            'H_PART_SEC'   => $constant(0.17),
            'H_PF'         => [0.100, 0.098, 0.095, 0.093, 0.100, 0.105, 0.110, 0.115, 0.120],
            'H_G_MS'       => [0.060, 0.050, 0.050, 0.050, 0.040, 0.040, 0.040, 0.035, 0.035],
            'H_DEP_BS'     => [0.040, 0.042, 0.043, 0.045, 0.040, 0.039, 0.038, 0.037, 0.036],
            'H_DEP_CAP'    => [0.075, 0.080, 0.078, 0.078, 0.075, 0.072, 0.070, 0.068, 0.066],
            'H_DONS'       => [0.020, 0.030, 0.028, 0.025, 0.025, 0.024, 0.023, 0.022, 0.020],
            'H_TX_INT'     => [0.030, 0.030, 0.031, 0.032, 0.032, 0.032, 0.032, 0.032, 0.032],
            'H_PART_EXT'   => $constant(0.60),
            'H_EXP_PIB'    => [0.18, 0.17, 0.18, 0.19, 0.19, 0.21, 0.22, 0.23, 0.23],
            'H_IMP_PIB'    => [0.26, 0.25, 0.27, 0.28, 0.27, 0.27, 0.26, 0.26, 0.25],
            'H_SERV_NET'   => $constant(-0.04),
            'H_TRANSF'     => $constant(0.03),
            'H_IDE'        => $constant(0.04),
            'H_AUTRES_FIN' => $constant(0.005),
            'H_VITESSE'    => $constant(3.0),
            'H_C_PROP'     => $constant(0.835),
            'H_T_PREL'     => $constant(0.15),
        ];
    }

    /** Cellules du TRE de l'année de base : [produit => [colonne => valeur]], CF_MEN calculée comme résidu. */
    public static function treBase(): array
    {
        $raw = [
            //        PROD   IMP  TAXES    CI  CF_APU  FBCF STOCKS  EXP
            'AGR' => [4200,   60,   30, 1000,      0,  250,    20, 300],
            'ELE' => [2600,   20,   10,  560,      0,   80,    20, 400],
            'PET' => [ 500,   80,   10,  180,      0,  200,     0, 200],
            'OR'  => [ 250,   10,    5,   70,      0,   20,     0, 150],
            'COM' => [3300,  500,  200, 1200,      0,  600,    10,  80],
            'ADM' => [1800,   70,   15,  440,   1100,  250,     0,   0],
        ];
        $cells = [];
        foreach ($raw as $p => [$prod, $imp, $tax, $ci, $apu, $fbcf, $stocks, $exp]) {
            $cells[$p] = ['PROD' => (float) $prod, 'IMP' => (float) $imp, 'TAXES' => (float) $tax, 'CI' => (float) $ci, 'CF_APU' => (float) $apu,
                'FBCF' => (float) $fbcf, 'STOCKS' => (float) $stocks, 'EXP' => (float) $exp];
            $cells[$p]['CF_MEN'] = $prod + $imp + $tax - ($ci + $apu + $fbcf + $stocks + $exp);
        }
        return $cells;
    }
}
