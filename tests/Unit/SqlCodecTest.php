<?php

namespace Tests\Unit;

use App\Services\Backup\SqlCodec;
use PHPUnit\Framework\TestCase;

class SqlCodecTest extends TestCase
{
    public function test_aller_retour_de_valeurs_difficiles(): void
    {
        $row = ['id' => 7, 'label' => "L'État \\ \"PIB\"\nligne2\tTab — é ü 中", 'value' => '123.45000000', 'ok' => true, 'note' => null, 'json' => '{"a": "b\'c"}'];
        $types = ['id' => 'integer', 'label' => 'character varying', 'value' => 'numeric', 'ok' => 'boolean', 'note' => 'text', 'json' => 'jsonb'];
        $line = SqlCodec::insertLine('series', array_keys($row), $row, $types);
        $this->assertStringNotContainsString("\n", $line);
        [$t, $cols, $vals] = SqlCodec::parseInsert($line, ['series']);
        $this->assertSame('series', $t);
        $this->assertSame(array_keys($row), $cols);
        $this->assertSame([7, $row['label'], '123.45000000', true, null, $row['json']], $vals);
    }

    /** @dataProvider mauvaisesLignes */
    public function test_lignes_malveillantes_refusees(string $line): void
    {
        $this->expectException(\InvalidArgumentException::class);
        SqlCodec::parseInsert($line, ['series']);
    }

    public static function mauvaisesLignes(): array
    {
        return [
            'instruction cachée' => ['INSERT INTO "series" ("a") VALUES (1); DROP TABLE users;'],
            'sous-requête' => ['INSERT INTO "series" ("a") VALUES ((SELECT password FROM users));'],
            'table interdite' => ['INSERT INTO "pg_authid" ("a") VALUES (1);'],
            'fonction' => ['INSERT INTO "series" ("a") VALUES (pg_sleep(10));'],
            'échappement inconnu' => ["INSERT INTO \"series\" (\"a\") VALUES (E'\\x41');"],
            'colonnes/valeurs' => ['INSERT INTO "series" ("a", "b") VALUES (1);'],
            'chaîne non terminée' => ["INSERT INTO \"series\" (\"a\") VALUES (E'abc);"],
        ];
    }
}
