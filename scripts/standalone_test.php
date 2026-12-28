<?php
// Test autonome du moteur (sans Laravel) :  php scripts/standalone_test.php
spl_autoload_register(function ($c) {
    $f = __DIR__ . '/../app/' . str_replace(['App\\', '\\'], ['', '/'], $c) . '.php';
    if (is_file($f)) require $f;
});
use App\Services\Model\{FormulaEngine, ModelCalculator, TreSolver};
use App\Support\DemoData;

$fails = 0;
function check(string $name, bool $ok, string $info = ''): void { global $fails; echo ($ok ? '  OK   ' : '  ECHEC') . " $name $info\n"; if (!$ok) $fails++; }
function near(float $a, float $b, float $t = 1e-6): bool { return abs($a - $b) <= $t * max(1.0, abs($b)); }

echo "FormulaEngine\n";
$fe = new FormulaEngine();
$vals = ['A' => [2020 => 10.0, 2021 => 12.0], 'B' => [2021 => 4.0], 'Z' => [2021 => 0.0]];
$ev = fn (string $f) => $fe->evaluate($f, fn ($c, $l) => $vals[$c][2021 + $l] ?? null);
check('priorité * sur +', $ev('1 + 2 * 3') === 7.0);
check('parenthèses', $ev('(1 + 2) * 3') === 9.0);
check('puissance droite-assoc', $ev('2 ^ 3 ^ 2') === 512.0);
check('moins unaire', $ev('-B + 10') === 6.0);
check('retard', $ev('A[-1] * (1 + 0.2)') === 12.0);
check('ratio', $ev('A / B') === 3.0);
check('division par zéro -> null', $ev('A / Z') === null);
check('IFERR', $ev('IFERR(A / Z, 99)') === 99.0);
check('IF', $ev('IF(A > 5, 1, 2)') === 1.0);
check('SUM/MAX/MIN/ABS/ROUND', $ev('SUM(1,2,3) + MAX(1,5) + MIN(4,2) + ABS(-1) + ROUND(2.567, 1)') === 6.0 + 5.0 + 2.0 + 1.0 + 2.6);
check('manquant -> null', $ev('A + INCONNU') === null);
check('séparateur ;', $ev('MAX(1;7)') === 7.0);
check('références', $fe->references('A[-1] + B * A') === [['A', -1], ['B', 0], ['A', 0]]);
try { $fe->parse('1 + * 2'); check('syntaxe invalide', false); } catch (InvalidArgumentException $e) { check('syntaxe invalide détectée', true); }

echo "ModelCalculator (catalogue de démonstration)\n";
$catalog = require __DIR__ . '/../database/seeders/data/catalog.php';
$formulas = array_values(array_map(fn ($s) => ['code' => $s['code'], 'formula' => $s['formula']], array_filter($catalog['series'], fn ($s) => $s['formula'])));
$values = [];
foreach (DemoData::baseState() as $c => $v) $values[$c][DemoData::BASE_YEAR] = $v;
foreach (DemoData::hypotheses() as $c => $arr) foreach ($arr as $i => $v) $values[$c][DemoData::FIRST_YEAR + $i] = $v;
$codes = array_column($catalog['series'], 'code');
foreach ($formulas as $f) foreach ($fe->references($f['formula']) as [$c]) if (!in_array($c, $codes, true)) { check("référence inconnue $c", false); }
$calc = new ModelCalculator($fe);
$t0 = microtime(true);
$st = $calc->calculate($formulas, $values, DemoData::FIRST_YEAR, DemoData::LAST_YEAR);
printf("  calcul en %.1f ms, itérations max %d, écart max %.2e\n", (microtime(true) - $t0) * 1000, $st['iterations'], $st['max_error']);
check('convergence', $st['converged'], implode(' | ', $st['warnings']));
foreach (range(2019, 2027) as $y) {
    $v = fn ($c) => $values[$c][$y];
    $ok = near($v('PIB_NOM'), $v('PIB_REEL') * $v('DEFL'))
        && near($v('SOLDE_GLOBAL'), $v('RECETTES') + $v('DONS') - $v('DEP_TOT'))
        && near($v('DETTE_ENC'), $values['DETTE_ENC'][$y - 1] - $v('SOLDE_GLOBAL'))
        && near($v('DEP_INT'), $v('H_TX_INT') * ($values['DETTE_ENC'][$y - 1] + $v('DETTE_ENC')) / 2)   // circularité résolue
        && near($v('M2'), $v('CRED_INT') + $v('AEN'))
        && near($v('PIB_PRIM') + $v('PIB_SEC') + $v('PIB_TER'), $v('PIB_NOM'));
    check("identités $y", $ok);
}
printf("  %-6s %9s %9s %9s %9s %9s %9s\n", 'Année', 'PIB nom', 'Solde/PIB', 'Dette/PIB', 'PF', 'Cour./PIB', 'AEN');
foreach (range(2019, 2027) as $y) printf("  %-6d %9.0f %8.1f%% %8.1f%% %8.1f%% %8.1f%% %9.0f\n", $y, $values['PIB_NOM'][$y], 100 * $values['SOLDE_PIB'][$y], 100 * $values['DETTE_PIB'][$y], 100 * $values['PF'][$y], 100 * $values['SOLDE_COUR_PIB'][$y], $values['AEN'][$y]);

echo "TreSolver\n";
$tre = new TreSolver();
$base = DemoData::treBase();
$sb = $tre->balance($base, 1, 0.835, 0.15);
check('base : écart nul (ModCal 1)', abs($sb['ecart']) < 1e-9 && $sb['converged']);
check('base : PIB TRE = PIB 2018', near($sb['pib'], 9200.0, 1e-9), sprintf('(%.1f)', $sb['pib']));
$prev = $base;
foreach ([2019, 2020, 2021] as $y) {
    $g = $values['PIB_NOM'][$y] / $values['PIB_NOM'][$y - 1] - 1;
    $proj = $tre->project($prev, $g);
    $r1 = $tre->balance($proj, 1, 0.835, 0.15);
    $r2 = $tre->balance($proj, 2, $values['H_C_PROP'][$y], $values['H_T_PREL'][$y]);
    check("ModCal 1 $y : équilibre immédiat", abs($r1['ecart']) < 1e-9 && $r1['iterations'] === 1);
    check("ModCal 2 $y : convergence en {$r2['iterations']} itérations", $r2['converged'] && $r2['ecart_emploi'] <= 0.06, sprintf('(écart %.4f)', $r2['ecart']));
    $prev = $r2['cells'];
}

echo "SqlCodec (sauvegarde SQL)\n";
use App\Services\Backup\SqlCodec;
$row = ['id' => 7, 'label' => "L'État \\ \"PIB\"\nligne2\tTab — é ü 中", 'value' => '123.45000000', 'ok' => true, 'note' => null];
$types = ['id' => 'integer', 'label' => 'character varying', 'value' => 'numeric', 'ok' => 'boolean', 'note' => 'text'];
$line = SqlCodec::insertLine('series', array_keys($row), $row, $types);
[$tb, $cl, $vl] = SqlCodec::parseInsert($line, ['series']);
check('aller-retour (quotes, antislash, retours à la ligne, unicode)', $vl === [7, $row['label'], '123.45000000', true, null] && strpos($line, "\n") === false);
foreach (['INSERT INTO "series" ("a") VALUES (1); DROP TABLE users;', 'INSERT INTO "series" ("a") VALUES ((SELECT 1));', 'INSERT INTO "pg_authid" ("a") VALUES (1);',
          'INSERT INTO "series" ("a") VALUES (pg_sleep(10));', "INSERT INTO \"series\" (\"a\") VALUES (E'\\x41');", 'INSERT INTO "series" ("a", "b") VALUES (1);'] as $bad) {
    try { SqlCodec::parseInsert($bad, ['series']); check('ligne malveillante refusée', false, $bad); } catch (InvalidArgumentException $e) { check('ligne malveillante refusée', true); }
}

echo $fails === 0 ? "\nTOUS LES TESTS PASSENT\n" : "\n$fails ECHEC(S)\n";
exit($fails ? 1 : 0);
