<?php

namespace App\Services;

use App\Models\Criterion;
use App\Models\Series;
use App\Services\Model\FormulaEngine;

/** Contrôles sur le catalogue des rubriques (séries) : validité des formules et dépendances avant suppression. */
class SeriesCatalogService
{
    public function __construct(private FormulaEngine $engine)
    {
    }

    /** @return string[] liste d'erreurs (vide si la formule est valide) */
    public function checkFormula(string $formula, string $selfCode): array
    {
        try {
            $this->engine->parse($formula);
            $refs = $this->engine->references($formula);
        } catch (\InvalidArgumentException $e) {
            return ['Formule invalide : ' . $e->getMessage()];
        }
        $known = Series::pluck('code')->all();
        $errors = [];
        foreach ($refs as [$code]) {
            if ($code !== $selfCode && !in_array($code, $known, true)) {
                $errors[] = "Série inconnue dans la formule : « $code ».";
            }
        }
        return array_values(array_unique($errors));
    }

    /** Éléments qui dépendent de la série : formules d'autres séries, critères, séries enfants. @return string[] */
    public function dependents(Series $series): array
    {
        $out = [];
        foreach (Series::whereNotNull('formula')->where('id', '!=', $series->id)->get(['code', 'formula']) as $s) {
            foreach ($this->engine->references($s->formula) as [$code]) {
                if ($code === $series->code) {
                    $out[] = "formule de {$s->code}";
                    break;
                }
            }
        }
        foreach (Criterion::where('series_code', $series->code)->get() as $c) {
            $out[] = "critère {$c->code}";
        }
        foreach (Series::where('parent_id', $series->id)->get(['code']) as $c) {
            $out[] = "rubrique enfant {$c->code}";
        }
        return $out;
    }
}
