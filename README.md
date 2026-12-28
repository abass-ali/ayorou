# Plateforme AYOROU — cadrage macroéconomique et budgétaire (Laravel 11 / PostgreSQL)

Squelette complet d'une plateforme destinée à remplacer le classeur Excel AYOROU : modules **Hypothèses, PIB, TRE, TOFE, Dette,
Balance des paiements, Situation monétaire, Cadre budgétaire, Synthèse**, critères de convergence, **fiches de synthèse**
imprimables, comparaison de scénarios, journal d'audit, et **import / export Excel**.

> ⚠️ **Ce dépôt contient un mini-modèle pédagogique** : données et équations FICTIVES qui reproduisent la *structure* d'AYOROU
> (hypothèses → PIB → TOFE → dette → BdP → monnaie → synthèse, circularité sur les intérêts, TRE équilibré par itérations).
> Les équations réelles du classeur doivent être saisies dans la table `series` (colonne `formula`) puis validées contre
> Excel : voir `docs/MIGRATION_EXCEL.md`.

## Ce qui a été testé, et ce qui ne l'a pas été

| Élément | Statut |
|---|---|
| Moteur de formules, calcul itératif, solveur TRE (`php scripts/standalone_test.php`, tests unitaires) | testé (PHP 8.3, hors Laravel) |
| Schéma SQL (`database/schema.sql`) | exécuté sur PostgreSQL 16 sans erreur |
| Syntaxe de tous les fichiers PHP (`php -l`) | vérifiée |
| Migrations, modèles, contrôleurs, vues Blade, seeders, `ModelRunner` | **écrits mais non exécutés** (Laravel n'a pas pu être installé dans l'environnement de génération) |
| Import / export Excel (PhpSpreadsheet) | **écrits mais non exécutés** |

Prévoyez donc une première session de mise au point (messages d'erreur éventuels, ajustements de colonnes) avant tout usage.

## Installation

Prérequis : PHP ≥ 8.2 (extensions pgsql, mbstring, xml, zip, gd), Composer, PostgreSQL ≥ 14.

```bash
./install.sh ~/ayorou-app          # crée un projet Laravel 11, ajoute phpoffice/phpspreadsheet, copie les sources
cd ~/ayorou-app
# éditer .env (DB_DATABASE, DB_USERNAME, DB_PASSWORD)
php artisan migrate --seed
php artisan serve
```

Comptes de démonstration (mot de passe `AYOROU_DEMO_PASSWORD`, par défaut `ChangeMe!2026` — **à changer**) :
`admin@ayorou.local`, `analyste@ayorou.local`, `lecteur@ayorou.local`.

Alternative sans migrations Laravel : `psql -f database/schema.sql` crée directement les tables et vues (hors tables techniques de Laravel).

## Architecture

- **Données** : modèle générique « séries × années » : `series` (catalogue + colonne `formula`), `series_values` (scenario, série, année),
  `tre_cells` (TRE par produit et colonne), `scenarios`, `criteria`, `model_runs`, `import_batches`, `audit_logs`, `fiche_syntheses`.
  Les ratios sont stockés en fractions (0,045) et affichés en %.
- **Moteur** (`app/Services/Model`, PHP pur, sans dépendance Laravel) :
  `FormulaEngine` (interpréteur de formules : `+ - * / ^`, `X[-1]`, `SUM ABS MAX MIN ROUND IF IFERR`),
  `ModelCalculator` (année par année, itérations de type Gauss-Seidel jusqu'à convergence, comme l'option d'itération d'Excel),
  `TreSolver` (équilibre du TRE : ModCal 1 par solde, ModCal 2 par itérations sur la consommation des ménages),
  `ModelRunner` (lit/écrit en base, journalise).
- **Excel** (`app/Services/Excel`) : `ExcelExporter` (une feuille par module + TRE à plat + critères) et `ExcelImporter`
  (contrôle sans écriture puis application, erreurs ligne par ligne, séries calculées des années projetées ignorées).
- **Rôles** : `admin` (tout), `analyste` (saisie, import, calcul), `lecteur` (consultation, export).

## Utilisation

1. *Scénarios* : dupliquer BASE pour créer une variante (hypothèses modifiables).
2. *Hypothèses* : modifier les cellules jaunes (ratios en %), enregistrer, puis **Lancer le calcul**.
3. *Synthèse* : indicateurs, critères de convergence en vert/rouge, graphique, **fiche de synthèse** imprimable (Ctrl+P → PDF).
4. *Excel* : exporter un classeur, le modifier hors ligne, le réimporter (aperçu puis application).
5. *Comparaison* : un indicateur, plusieurs scénarios.

## Tests

```bash
php scripts/standalone_test.php      # sans Laravel
vendor/bin/phpunit                   # tests unitaires
```
