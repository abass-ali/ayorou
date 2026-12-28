# Migration du classeur AYOROU vers la plateforme

## 1. Principe
Chaque ligne du classeur devient une **série** (`series`) ; chaque cellule année × série devient une ligne de `series_values`.
Une cellule contenant une formule devient la colonne `formula` de la série ; une cellule saisie devient une série `kind = input`.

## 2. Étapes
1. **Inventaire** : lister, feuille par feuille, les séries (code, libellé, unité) et marquer saisies / calculées.
2. **Traduction des formules** : écrire chaque formule avec les codes de séries, par exemple
   `=PIB!E10*(1+Hypo!E5)` → `PIB_REEL = PIB_REEL[-1] * (1 + H_G_PIB)`.
   Les `INDIRECT(ADRESSE(...))` sur les feuilles TRE annuelles disparaissent : le TRE est une table à plat (`tre_cells`).
3. **Circularités** : laisser le calcul itératif résoudre les références circulaires (intérêts sur dette moyenne, etc.) ;
   réglages dans `.env` (`AYOROU_TOLERANCE`, `AYOROU_MAX_ITER`).
4. **Chargement des données historiques** : exporter les valeurs du classeur (voir mise en garde ci-dessous), les mettre au format
   de l'export de la plateforme (feuille par module, colonnes Code | Libellé | Unité | années) et les importer.
5. **TRE** : adapter `TreSolver` (colonnes, produits, règles ModCal 1/2) à la structure réelle de AYOROU.

## 3. Validation (« golden master »)
Les valeurs de référence doivent venir du **classeur d'origine (.xlsb)** ouvert dans Excel, et non d'une conversion : lors de
l'analyse initiale, la conversion .xlsb → .xlsx a cassé les noms définis et rendu les valeurs recalculées inutilisables.
Procédure : exporter de Excel les valeurs du scénario de base, les importer comme « référence », lancer le calcul de la plateforme,
comparer série par série et année par année (tolérance 1e-4 en milliards de FCFA). Un test automatisé par module est recommandé.

## 4. Points d'attention
- Fonctions Excel non couvertes par le moteur (RECHERCHEV, SOMME.SI, etc.) : les ajouter dans `FormulaEngine` ou les remplacer par des jointures SQL.
- Macros VBA (`CalculModèle`, `CalculTRE`) : leur boucle correspond à `ModelRunner` / `ModelCalculator` ; vérifier l'ordre des années et les critères d'arrêt (écarts ≤ 0,01).
- Les ratios sont stockés en fractions : attention aux séries Excel exprimées en pourcentage entier.
