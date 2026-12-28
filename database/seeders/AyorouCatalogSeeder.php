<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Charge le catalogue (modules, séries, critères, produits et colonnes du TRE) depuis database/seeders/data/catalog.php. Idempotent. */
class AyorouCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $catalog = require __DIR__ . '/data/catalog.php';

        DB::transaction(function () use ($catalog) {
            foreach ($catalog['modules'] as $m) {
                DB::table('modules')->updateOrInsert(['code' => $m['code']], $m);
            }
            foreach ($catalog['tre_products'] as $p) {
                DB::table('tre_products')->updateOrInsert(['code' => $p['code']], $p);
            }
            foreach ($catalog['tre_columns'] as $c) {
                DB::table('tre_columns')->updateOrInsert(['code' => $c['code']], $c);
            }

            // séries : 1re passe sans parent, 2e passe pour résoudre les parents (référencés par code)
            $sort = [];
            foreach ($catalog['series'] as $s) {
                $sort[$s['module']] = ($sort[$s['module']] ?? 0) + 10;
                DB::table('series')->updateOrInsert(['code' => $s['code']], [
                    'module_code' => $s['module'], 'label' => $s['label'], 'unit' => $s['unit'], 'kind' => $s['kind'],
                    'formula' => $s['formula'], 'decimals' => $s['decimals'], 'is_percentage' => $s['is_percentage'],
                    'sort' => $sort[$s['module']], 'level' => 0, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $ids = DB::table('series')->pluck('id', 'code')->all();
            foreach ($catalog['series'] as $s) {
                if ($s['parent']) {
                    DB::table('series')->where('code', $s['code'])->update([
                        'parent_id' => $ids[$s['parent']] ?? null,
                        'level' => 1,
                    ]);
                }
            }

            foreach ($catalog['criteria'] as $c) {
                DB::table('criteria')->updateOrInsert(['code' => $c['code']], $c);
            }
        });
    }
}
