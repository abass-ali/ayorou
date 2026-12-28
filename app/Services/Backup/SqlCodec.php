<?php

namespace App\Services\Backup;

use InvalidArgumentException;

/**
 * Format SQL des sauvegardes AYOROU : une instruction par ligne, uniquement des littéraux (NULL, TRUE/FALSE, nombres, chaînes E'...').
 * Le même format est lu par la restauration SANS exécuter de SQL : chaque ligne INSERT est analysée puis insérée avec des paramètres liés,
 * ce qui interdit toute instruction cachée dans un fichier modifié. Le fichier reste utilisable tel quel avec psql.
 * Classe pure (aucune dépendance Laravel).
 */
final class SqlCodec
{
    private const NUMERIC_TYPES = ['integer', 'smallint', 'bigint', 'numeric', 'double precision', 'real', 'decimal'];
    private const NUM_RE = '/^-?\d+(?:\.\d+)?(?:[eE][+-]?\d+)?$/';

    public static function ident(string $name): string
    {
        if (!preg_match('/^[a-z_][a-z0-9_]*$/', $name)) {
            throw new InvalidArgumentException("Identifiant SQL non autorisé : $name");
        }
        return '"' . $name . '"';
    }

    /** Chaîne littérale PostgreSQL en syntaxe E'...' : une seule ligne, \\ ' \n \r \t échappés. */
    public static function str(string $s): string
    {
        return "E'" . strtr($s, ['\\' => '\\\\', "'" => "''", "\n" => '\\n', "\r" => '\\r', "\t" => '\\t']) . "'";
    }

    public static function literal(mixed $v, string $type = 'text'): string
    {
        if ($v === null) {
            return 'NULL';
        }
        if (is_bool($v)) {
            return $v ? 'TRUE' : 'FALSE';
        }
        if (is_int($v)) {
            return (string) $v;
        }
        if (is_float($v)) {
            return is_finite($v) ? sprintf('%.17g', $v) : self::str((string) $v);
        }
        $s = (string) $v;
        if ($type === 'boolean') {
            return in_array(strtolower($s), ['t', 'true', '1'], true) ? 'TRUE' : 'FALSE';
        }
        if (in_array($type, self::NUMERIC_TYPES, true) && preg_match(self::NUM_RE, $s)) {
            return $s;
        }
        return self::str($s);
    }

    /** @param string[] $columns  @param array<string,mixed> $row  @param array<string,string> $types colonne => data_type */
    public static function insertLine(string $table, array $columns, array $row, array $types): string
    {
        $vals = [];
        foreach ($columns as $c) {
            $vals[] = self::literal($row[$c] ?? null, $types[$c] ?? 'text');
        }
        return 'INSERT INTO ' . self::ident($table) . ' (' . implode(', ', array_map([self::class, 'ident'], $columns)) . ') VALUES (' . implode(', ', $vals) . ');';
    }

    public static function deleteLine(string $table): string
    {
        return 'DELETE FROM ' . self::ident($table) . ';';
    }

    public static function setvalLine(string $table): string
    {
        $t = self::ident($table);
        return "SELECT setval(pg_get_serial_sequence('$t', 'id'), GREATEST((SELECT COALESCE(MAX(id), 0) FROM $t), 1), (SELECT COUNT(*) > 0 FROM $t));";
    }

    /**
     * Analyse une ligne INSERT. @param string[] $allowedTables
     * @return array{0:string,1:string[],2:array} [table, colonnes, valeurs]
     * @throws InvalidArgumentException si la ligne n'est pas exactement au format produit par insertLine()
     */
    public static function parseInsert(string $line, array $allowedTables): array
    {
        $line = rtrim($line, "\r\n");
        if (!preg_match('/^INSERT INTO "([a-z_][a-z0-9_]*)" \(((?:"[a-z_][a-z0-9_]*"(?:, )?)+)\) VALUES \(/', $line, $m)) {
            throw new InvalidArgumentException('instruction INSERT non reconnue');
        }
        if (!in_array($m[1], $allowedTables, true)) {
            throw new InvalidArgumentException("table non autorisée : {$m[1]}");
        }
        preg_match_all('/"([a-z_][a-z0-9_]*)"/', $m[2], $cols);
        $columns = $cols[1];
        $pos = strlen($m[0]);
        $len = strlen($line);
        $values = [];

        while (true) {
            if ($pos >= $len) {
                throw new InvalidArgumentException('ligne tronquée');
            }
            if (substr($line, $pos, 4) === 'NULL') {
                $values[] = null;
                $pos += 4;
            } elseif (substr($line, $pos, 4) === 'TRUE') {
                $values[] = true;
                $pos += 4;
            } elseif (substr($line, $pos, 5) === 'FALSE') {
                $values[] = false;
                $pos += 5;
            } elseif (substr($line, $pos, 2) === "E'") {
                $pos += 2;
                $buf = '';
                while (true) {
                    $n = strcspn($line, "'\\", $pos);
                    $buf .= substr($line, $pos, $n);
                    $pos += $n;
                    if ($pos >= $len) {
                        throw new InvalidArgumentException('chaîne non terminée');
                    }
                    if ($line[$pos] === "'") {
                        if (($line[$pos + 1] ?? '') === "'") {
                            $buf .= "'";
                            $pos += 2;
                            continue;
                        }
                        $pos++;
                        break;
                    }
                    $esc = $line[$pos + 1] ?? '';
                    $map = ['\\' => '\\', 'n' => "\n", 'r' => "\r", 't' => "\t"];
                    if (!isset($map[$esc])) {
                        throw new InvalidArgumentException('séquence d\'échappement non autorisée');
                    }
                    $buf .= $map[$esc];
                    $pos += 2;
                }
                $values[] = $buf;
            } elseif (preg_match('/\G-?\d+(?:\.\d+)?(?:[eE][+-]?\d+)?/', $line, $n, 0, $pos)) {
                $tok = $n[0];
                $values[] = (preg_match('/^-?\d{1,18}$/', $tok)) ? (int) $tok : $tok;
                $pos += strlen($tok);
            } else {
                throw new InvalidArgumentException('valeur non autorisée (seuls NULL, TRUE, FALSE, nombres et chaînes sont acceptés)');
            }

            if (substr($line, $pos, 2) === ', ') {
                $pos += 2;
                continue;
            }
            if (substr($line, $pos) === ');') {
                break;
            }
            throw new InvalidArgumentException('caractères inattendus après une valeur');
        }
        if (count($values) !== count($columns)) {
            throw new InvalidArgumentException('nombre de valeurs différent du nombre de colonnes');
        }
        return [$m[1], $columns, $values];
    }
}
