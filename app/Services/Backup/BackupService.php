<?php

namespace App\Services\Backup;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Sauvegarde logique (fichier .sql), restauration et vidage des données.
 * La restauration n'exécute jamais le SQL du fichier : elle l'analyse (SqlCodec) puis insère avec des paramètres liés.
 */
class BackupService
{
    public const FORMAT = 1;
    /** Ordre parents -> enfants (clés étrangères). */
    public const TABLES = ['users', 'modules', 'tre_products', 'tre_columns', 'series', 'criteria', 'scenarios',
        'series_values', 'tre_cells', 'model_runs', 'import_batches', 'audit_logs', 'fiche_syntheses'];
    private const ID_TABLES = ['users', 'series', 'scenarios', 'tre_products', 'criteria', 'model_runs', 'import_batches', 'audit_logs', 'fiche_syntheses'];
    private const USER_FK = ['created_by', 'updated_by', 'user_id'];

    public function tables(bool $withUsers = true): array
    {
        return $withUsers ? self::TABLES : array_values(array_diff(self::TABLES, ['users']));
    }

    // ------------------------------------------------------------------ sauvegarde
    /** Écrit la sauvegarde dans $out (ressource). @return array<string,int> lignes par table */
    public function dump($out, bool $withUsers = true): array
    {
        $tables = $this->tables($withUsers);
        $counts = [];
        fwrite($out, "-- AYOROU backup\n-- format: " . self::FORMAT . "\n-- created: " . now()->toIso8601String() . "\n-- tables: " . implode(',', $tables) . "\n");
        fwrite($out, "-- Sauvegarde logique des données AYOROU : restaurable depuis l'interface (Administration > Sauvegarde) ou avec psql.\nBEGIN;\n");
        foreach (array_reverse($tables) as $t) {
            fwrite($out, SqlCodec::deleteLine($t) . "\n");
        }
        foreach ($tables as $t) {
            $types = $this->columnTypes($t);
            $columns = array_keys($types);
            $q = DB::table($t);
            if (in_array($t, self::ID_TABLES, true)) {
                $q->orderBy('id');
            }
            $n = 0;
            $rows = $t === 'series' ? $this->parentsFirst($q->get()->map(fn ($r) => (array) $r)->all()) : $q->cursor();
            foreach ($rows as $row) {
                fwrite($out, SqlCodec::insertLine($t, $columns, (array) $row, $types) . "\n");
                $n++;
            }
            $counts[$t] = $n;
        }
        foreach ($tables as $t) {
            if (in_array($t, self::ID_TABLES, true)) {
                fwrite($out, SqlCodec::setvalLine($t) . "\n");
            }
        }
        fwrite($out, "COMMIT;\n");
        return $counts;
    }

    // ------------------------------------------------------------------ fichiers sur le serveur
    public function saveToServer(string $prefix = 'sauvegarde', bool $withUsers = true): string
    {
        Storage::makeDirectory('backups');
        $name = $prefix . '_' . now()->format('Ymd_His') . '.sql';
        $fh = fopen(Storage::path('backups/' . $name), 'wb');
        try {
            $this->dump($fh, $withUsers);
        } finally {
            fclose($fh);
        }
        return $name;
    }

    /** @return array<int,array{name:string,size:int,date:int}> */
    public function listServer(): array
    {
        $out = [];
        foreach (Storage::files('backups') as $f) {
            if (str_ends_with($f, '.sql')) {
                $out[] = ['name' => basename($f), 'size' => Storage::size($f), 'date' => Storage::lastModified($f)];
            }
        }
        usort($out, fn ($a, $b) => $b['date'] <=> $a['date']);
        return $out;
    }

    public function serverPath(string $name): string
    {
        if (!preg_match('/^[A-Za-z0-9_.-]+\.sql$/', $name) || !Storage::exists('backups/' . $name)) {
            throw new InvalidArgumentException('Sauvegarde introuvable.');
        }
        return Storage::path('backups/' . $name);
    }

    // ------------------------------------------------------------------ contrôle d'un fichier
    /**
     * Passe 1 : valide TOUT le fichier sans toucher à la base.
     * @return array{tables:string[],counts:array<string,int>,created:string,format:int}
     * @throws InvalidArgumentException avec le numéro de ligne fautive
     */
    public function inspect(string $path): array
    {
        $fh = @fopen($path, 'rb');
        if (!$fh) {
            throw new InvalidArgumentException('Fichier illisible.');
        }
        try {
            $first = rtrim((string) fgets($fh), "\r\n");
            if ($first !== '-- AYOROU backup') {
                throw new InvalidArgumentException("Ce fichier n'est pas une sauvegarde AYOROU (première ligne attendue : « -- AYOROU backup »).");
            }
            $format = null;
            $created = '';
            $tables = null;
            $counts = [];
            $columnsOf = [];
            $begin = $commit = false;
            $admins = 0;
            $lineNo = 1;
            $setvalSeen = [];

            while (($raw = fgets($fh)) !== false) {
                $lineNo++;
                $line = rtrim($raw, "\r\n");
                if ($line === '') {
                    continue;
                }
                if (str_starts_with($line, '--')) {
                    if (preg_match('/^-- format: (\d+)$/', $line, $m)) {
                        $format = (int) $m[1];
                    } elseif (preg_match('/^-- created: (.+)$/', $line, $m)) {
                        $created = $m[1];
                    } elseif (preg_match('/^-- tables: ([a-z_,]+)$/', $line, $m)) {
                        $tables = explode(',', $m[1]);
                        if (array_diff($tables, self::TABLES)) {
                            throw new InvalidArgumentException('Ligne ' . $lineNo . ' : liste de tables non autorisée.');
                        }
                        $counts = array_fill_keys($tables, 0);
                    }
                    continue;
                }
                if ($format !== self::FORMAT || $tables === null) {
                    throw new InvalidArgumentException('En-tête incomplet ou format non pris en charge (attendu : format ' . self::FORMAT . ').');
                }
                if ($line === 'BEGIN;') {
                    $begin = true;
                    continue;
                }
                if ($line === 'COMMIT;') {
                    $commit = true;
                    continue;
                }
                if (preg_match('/^DELETE FROM "([a-z_]+)";$/', $line, $m) && in_array($m[1], $tables, true)) {
                    continue;
                }
                if (str_starts_with($line, 'SELECT setval(')) {
                    $ok = false;
                    foreach ($tables as $t) {
                        if (in_array($t, self::ID_TABLES, true) && $line === SqlCodec::setvalLine($t)) {
                            $ok = true;
                            $setvalSeen[] = $t;
                        }
                    }
                    if (!$ok) {
                        throw new InvalidArgumentException("Ligne $lineNo : instruction non reconnue.");
                    }
                    continue;
                }
                try {
                    [$t, $cols, $vals] = SqlCodec::parseInsert($line, $tables);
                } catch (InvalidArgumentException $e) {
                    throw new InvalidArgumentException("Ligne $lineNo : " . $e->getMessage() . '.');
                }
                $columnsOf[$t] ??= Schema::getColumnListing($t);
                if ($unknown = array_diff($cols, $columnsOf[$t])) {
                    throw new InvalidArgumentException("Ligne $lineNo : colonne inconnue dans la table $t : " . implode(', ', $unknown) . ' (sauvegarde d\'une autre version de la plateforme ?).');
                }
                $counts[$t]++;
                if ($t === 'users' && ($i = array_search('role', $cols, true)) !== false && $vals[$i] === 'admin') {
                    $admins++;
                }
            }
            if (!$begin || !$commit) {
                throw new InvalidArgumentException('Fichier incomplet ou tronqué (BEGIN/COMMIT absents).');
            }
            if (in_array('users', $tables, true) && $admins === 0) {
                throw new InvalidArgumentException('La sauvegarde ne contient aucun administrateur : la restauration vous empêcherait de vous reconnecter.');
            }
            return ['tables' => $tables, 'counts' => $counts, 'created' => $created, 'format' => $format];
        } finally {
            fclose($fh);
        }
    }

    // ------------------------------------------------------------------ restauration
    /** Passe 2 : remplace le contenu des tables du fichier (transaction unique : tout ou rien). @param array $info résultat de inspect() */
    public function restore(string $path, array $info): array
    {
        $tables = $info['tables'];
        $nullUserFk = !in_array('users', $tables, true);
        $fh = fopen($path, 'rb');
        $seriesParents = [];
        try {
            DB::transaction(function () use ($fh, $tables, $nullUserFk, &$seriesParents) {
                foreach (array_reverse(self::TABLES) as $t) {
                    if (in_array($t, $tables, true)) {
                        DB::table($t)->delete();
                    }
                }
                $buffer = [];
                $bufTable = null;
                $flush = function () use (&$buffer, &$bufTable) {
                    if ($buffer) {
                        $max = max(1, intdiv(60000, max(1, count($buffer[0]))));
                        foreach (array_chunk($buffer, $max) as $chunk) {
                            DB::table($bufTable)->insert($chunk);
                        }
                        $buffer = [];
                    }
                };
                while (($raw = fgets($fh)) !== false) {
                    if (!str_starts_with($raw, 'INSERT INTO ')) {
                        continue;
                    }
                    [$t, $cols, $vals] = SqlCodec::parseInsert($raw, $tables);
                    $row = array_combine($cols, $vals);
                    if ($nullUserFk) {
                        foreach (self::USER_FK as $c) {
                            if (array_key_exists($c, $row)) {
                                $row[$c] = null;
                            }
                        }
                    }
                    if ($t === 'series' && ($row['parent_id'] ?? null) !== null) {   // auto-référence : rattachement après insertion
                        $seriesParents[$row['id']] = $row['parent_id'];
                        $row['parent_id'] = null;
                    }
                    if ($bufTable !== $t || count($buffer) >= 1000) {
                        $flush();
                        $bufTable = $t;
                    }
                    $buffer[] = $row;
                }
                $flush();
                foreach ($seriesParents as $id => $parent) {
                    DB::table('series')->where('id', $id)->update(['parent_id' => $parent]);
                }
                foreach ($tables as $t) {
                    if (in_array($t, self::ID_TABLES, true)) {
                        DB::statement(SqlCodec::setvalLine($t));
                    }
                }
            });
        } finally {
            fclose($fh);
        }
        return $info['counts'];
    }

    // ------------------------------------------------------------------ vidage
    /** Supprime tous les scénarios et leurs données (valeurs, TRE, calculs, imports, fiches). Conserve utilisateurs et catalogue. */
    public function purge(bool $withAuditLog): array
    {
        $counts = [];
        DB::transaction(function () use ($withAuditLog, &$counts) {
            foreach (['fiche_syntheses', 'import_batches', 'model_runs', 'series_values', 'tre_cells'] as $t) {
                $counts[$t] = DB::table($t)->delete();
            }
            if ($withAuditLog) {
                $counts['audit_logs'] = DB::table('audit_logs')->delete();
            }
            $counts['scenarios'] = DB::table('scenarios')->delete();
            foreach (['scenarios', 'model_runs', 'import_batches', 'fiche_syntheses'] as $t) {
                DB::statement(SqlCodec::setvalLine($t));
            }
        });
        Storage::deleteDirectory('imports');   // fichiers Excel téléversés
        return $counts;
    }

    // ------------------------------------------------------------------ utilitaires
    /** Ordonne les séries pour que chaque rubrique parente précède ses enfants (le fichier reste exécutable tel quel avec psql). @return array[] */
    private function parentsFirst(array $rows): array
    {
        $byId = [];
        foreach ($rows as $r) {
            $byId[$r['id']] = $r;
        }
        $out = [];
        $done = [];
        $visit = function ($id, $depth = 0) use (&$visit, &$out, &$done, $byId) {
            if (isset($done[$id]) || !isset($byId[$id]) || $depth > 50) {
                return;
            }
            $parent = $byId[$id]['parent_id'] ?? null;
            if ($parent !== null) {
                $visit($parent, $depth + 1);
            }
            if (!isset($done[$id])) {
                $done[$id] = true;
                $out[] = $byId[$id];
            }
        };
        foreach (array_keys($byId) as $id) {
            $visit($id);
        }
        return $out;
    }

    /** @return array<string,string> colonne => data_type, dans l'ordre des colonnes */
    private function columnTypes(string $table): array
    {
        $rows = DB::select('SELECT column_name, data_type FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ? ORDER BY ordinal_position', [$table]);
        $out = [];
        foreach ($rows as $r) {
            $out[$r->column_name] = $r->data_type;
        }
        return $out;
    }
}
