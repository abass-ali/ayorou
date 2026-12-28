<?php

namespace App\Services\Model;

use InvalidArgumentException;

/**
 * Mini-interpréteur de formules (sans eval) pour les équations du modèle.
 *
 * Grammaire :  nombres, CODE_SERIE, CODE_SERIE[-1] (retard d'une ou plusieurs années), + - * / ^,
 *              comparaisons (< > <= >= == != <>), parenthèses, fonctions SUM, ABS, MAX, MIN, ROUND, IF, IFERR.
 * Séparateur d'arguments : "," ou ";".
 * Résultat : float, ou null (valeur manquante ou division par zéro) ; null se propage, sauf dans IFERR et SUM.
 *
 * Classe sans dépendance au framework : testable seule.
 */
final class FormulaEngine
{
    /** @var array<string,array> */
    private array $cache = [];

    /** @var array<int,array{0:string,1:string}> */
    private array $tokens = [];
    private int $pos = 0;

    private const BINARY = [
        '<' => [1, false], '>' => [1, false], '<=' => [1, false], '>=' => [1, false],
        '==' => [1, false], '!=' => [1, false], '<>' => [1, false],
        '+' => [2, false], '-' => [2, false],
        '*' => [3, false], '/' => [3, false],
        '^' => [5, true],
    ];

    public function parse(string $formula): array
    {
        if (isset($this->cache[$formula])) {
            return $this->cache[$formula];
        }
        $this->tokens = $this->tokenize($formula);
        $this->pos = 0;
        $ast = $this->parseExpression(0);
        if ($this->pos < count($this->tokens)) {
            throw new InvalidArgumentException("Formule invalide près de « {$this->tokens[$this->pos][1]} » : $formula");
        }
        return $this->cache[$formula] = $ast;
    }

    /**
     * Évalue une formule.
     * @param callable(string,int):(float|null) $resolve  fn(code, lag) => valeur ou null
     */
    public function evaluate(string $formula, callable $resolve): ?float
    {
        return $this->eval($this->parse($formula), $resolve);
    }

    /** Liste des références [code, lag] d'une formule (pour contrôler les codes inconnus ou construire un graphe). */
    public function references(string $formula): array
    {
        $out = [];
        $walk = function (array $n) use (&$walk, &$out) {
            switch ($n[0]) {
                case 'ref': $out[$n[1] . '[' . $n[2] . ']'] = [$n[1], $n[2]]; break;
                case 'neg': $walk($n[1]); break;
                case 'bin': $walk($n[2]); $walk($n[3]); break;
                case 'call': foreach ($n[2] as $a) { $walk($a); } break;
            }
        };
        $walk($this->parse($formula));
        return array_values($out);
    }

    // ------------------------------------------------------------------ évaluation
    private function eval(array $n, callable $resolve): ?float
    {
        switch ($n[0]) {
            case 'num':
                return $n[1];
            case 'ref':
                $v = $resolve($n[1], $n[2]);
                return ($v === null || is_nan($v)) ? null : (float) $v;
            case 'neg':
                $v = $this->eval($n[1], $resolve);
                return $v === null ? null : -$v;
            case 'bin':
                $a = $this->eval($n[2], $resolve);
                $b = $this->eval($n[3], $resolve);
                if ($a === null || $b === null) {
                    return null;
                }
                return match ($n[1]) {
                    '+' => $a + $b,
                    '-' => $a - $b,
                    '*' => $a * $b,
                    '/' => abs($b) < 1e-300 ? null : $a / $b,
                    '^' => $this->power($a, $b),
                    '<' => (float) ($a < $b),
                    '>' => (float) ($a > $b),
                    '<=' => (float) ($a <= $b),
                    '>=' => (float) ($a >= $b),
                    '==' => (float) (abs($a - $b) < 1e-12),
                    '!=', '<>' => (float) (abs($a - $b) >= 1e-12),
                };
            case 'call':
                return $this->call($n[1], $n[2], $resolve);
        }
        throw new InvalidArgumentException('Nœud inconnu');
    }

    private function power(float $a, float $b): ?float
    {
        $r = $a ** $b;
        return (is_nan($r) || is_infinite($r)) ? null : $r;
    }

    private function call(string $name, array $args, callable $resolve): ?float
    {
        if ($name === 'IFERR') {
            $this->arity($name, $args, 2, 2);
            $v = $this->eval($args[0], $resolve);
            return $v === null ? $this->eval($args[1], $resolve) : $v;
        }
        if ($name === 'IF') {
            $this->arity($name, $args, 3, 3);
            $c = $this->eval($args[0], $resolve);
            if ($c === null) {
                return null;
            }
            return $this->eval($c != 0.0 ? $args[1] : $args[2], $resolve);
        }
        $vals = array_map(fn ($a) => $this->eval($a, $resolve), $args);
        switch ($name) {
            case 'SUM':
                return array_sum(array_map(fn ($v) => $v ?? 0.0, $vals));
            case 'ABS':
                $this->arity($name, $args, 1, 1);
                return $vals[0] === null ? null : abs($vals[0]);
            case 'MAX':
            case 'MIN':
                $this->arity($name, $args, 1, 99);
                if (in_array(null, $vals, true)) {
                    return null;
                }
                return $name === 'MAX' ? max($vals) : min($vals);
            case 'ROUND':
                $this->arity($name, $args, 1, 2);
                if ($vals[0] === null) {
                    return null;
                }
                return round($vals[0], (int) ($vals[1] ?? 0));
        }
        throw new InvalidArgumentException("Fonction inconnue : $name");
    }

    private function arity(string $name, array $args, int $min, int $max): void
    {
        if (count($args) < $min || count($args) > $max) {
            throw new InvalidArgumentException("Nombre d'arguments invalide pour $name");
        }
    }

    // ------------------------------------------------------------------ analyse syntaxique (Pratt)
    private function parseExpression(int $minPrec): array
    {
        $left = $this->parsePrefix();
        while ($this->pos < count($this->tokens)) {
            [$type, $val] = $this->tokens[$this->pos];
            if ($type !== 'op' || !isset(self::BINARY[$val])) {
                break;
            }
            [$prec, $rightAssoc] = self::BINARY[$val];
            if ($prec < $minPrec) {
                break;
            }
            $this->pos++;
            $right = $this->parseExpression($rightAssoc ? $prec : $prec + 1);
            $left = ['bin', $val, $left, $right];
        }
        return $left;
    }

    private function parsePrefix(): array
    {
        if ($this->pos >= count($this->tokens)) {
            throw new InvalidArgumentException('Formule incomplète');
        }
        [$type, $val] = $this->tokens[$this->pos++];
        switch ($type) {
            case 'num':
                return ['num', (float) $val];
            case 'op':
                if ($val === '-') {
                    return ['neg', $this->parseExpression(4)];   // l'opérateur ^ (5) lie plus fort que le moins unaire
                }
                if ($val === '+') {
                    return $this->parseExpression(4);
                }
                if ($val === '(') {
                    $e = $this->parseExpression(0);
                    $this->expect(')');
                    return $e;
                }
                break;
            case 'id':
                if ($this->peek('(')) {
                    $this->pos++;
                    $args = [];
                    if (!$this->peek(')')) {
                        do {
                            $args[] = $this->parseExpression(0);
                        } while ($this->accept(','));
                    }
                    $this->expect(')');
                    return ['call', strtoupper($val), $args];
                }
                $lag = 0;
                if ($this->peek('[')) {
                    $this->pos++;
                    $sign = 1;
                    if ($this->accept('-')) { $sign = -1; } elseif ($this->accept('+')) { $sign = 1; }
                    if (($this->tokens[$this->pos][0] ?? '') !== 'num') {
                        throw new InvalidArgumentException('Retard attendu entre crochets');
                    }
                    $lag = $sign * (int) $this->tokens[$this->pos++][1];
                    $this->expect(']');
                }
                return ['ref', $val, $lag];
        }
        throw new InvalidArgumentException("Élément inattendu « $val »");
    }

    private function peek(string $op): bool
    {
        return ($this->tokens[$this->pos][0] ?? '') === 'op' && $this->tokens[$this->pos][1] === $op;
    }

    private function accept(string $op): bool
    {
        if ($this->peek($op)) { $this->pos++; return true; }
        return false;
    }

    private function expect(string $op): void
    {
        if (!$this->accept($op)) {
            throw new InvalidArgumentException("« $op » attendu");
        }
    }

    private function tokenize(string $s): array
    {
        $re = '/\s*(?:(\d+(?:\.\d+)?(?:[eE][+-]?\d+)?)|([A-Za-z_][A-Za-z0-9_]*)|(<=|>=|==|!=|<>|[-+*\/^(),;<>=\[\]]))/A';
        $tokens = [];
        $offset = 0;
        $len = strlen($s);
        while ($offset < $len) {
            if (preg_match('/\s*$/A', $s, $m, 0, $offset) && $offset + strlen($m[0]) >= $len) {
                break;
            }
            if (!preg_match($re, $s, $m, 0, $offset)) {
                throw new InvalidArgumentException('Caractère invalide à la position ' . $offset . " dans : $s");
            }
            $offset += strlen($m[0]);
            if (($m[1] ?? '') !== '') {
                $tokens[] = ['num', $m[1]];
            } elseif (($m[2] ?? '') !== '') {
                $tokens[] = ['id', $m[2]];
            } else {
                $op = $m[3];
                $op = $op === ';' ? ',' : ($op === '=' ? '==' : $op);
                $tokens[] = ['op', $op];
            }
        }
        return $tokens;
    }
}
