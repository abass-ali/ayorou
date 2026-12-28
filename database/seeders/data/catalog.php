<?php

/**
 * Catalogue de démonstration de la plateforme AYOROU.
 *
 * ATTENTION : il s'agit d'un MINI-MODÈLE pédagogique (données et équations fictives) qui reproduit la
 * STRUCTURE d'AYOROU : hypothèses -> PIB -> TOFE -> dette -> balance des paiements -> situation monétaire
 * -> cadre budgétaire -> synthèse, avec une circularité (intérêts sur dette moyenne) résolue par itérations.
 * Les équations réelles du modèle Excel doivent être saisies/ajustées dans la table `series` (colonne formula)
 * puis validées contre les valeurs du classeur d'origine (voir docs/MIGRATION_EXCEL.md).
 *
 * Syntaxe des formules : codes de séries, retard X[-1], opérateurs + - * / ^, comparaisons,
 * fonctions SUM, ABS, MAX, MIN, ROUND, IF, IFERR.
 *
 * kind : input (saisi) | calculated (formule) | ratio (formule, affiché en %) | total (formule, gras) | solver (calculé par le moteur TRE)
 */

$S = fn(string $module, string $code, string $label, string $unit, string $kind, ?string $formula = null, ?string $parent = null, int $dec = 1, bool $pct = false) => [
    'module' => $module, 'code' => $code, 'label' => $label, 'unit' => $unit, 'kind' => $kind,
    'formula' => $formula, 'parent' => $parent, 'decimals' => $dec, 'is_percentage' => $pct,
];

$MD = 'mrds FCFA';

return [
    'modules' => [
        ['code' => 'HYPO', 'name' => 'Hypothèses', 'description' => 'Hypothèses macroéconomiques et budgétaires du scénario', 'sort' => 1],
        ['code' => 'PIB', 'name' => 'PIB', 'description' => 'Produit intérieur brut réel, déflateur, PIB nominal et par secteur', 'sort' => 2],
        ['code' => 'TRE', 'name' => 'TRE', 'description' => 'Tableau ressources-emplois par produit', 'sort' => 3],
        ['code' => 'TOFE', 'name' => 'TOFE', 'description' => 'Tableau des opérations financières de l\'État', 'sort' => 4],
        ['code' => 'DETTE', 'name' => 'Dette', 'description' => 'Encours et service de la dette publique', 'sort' => 5],
        ['code' => 'BDP', 'name' => 'Balance des paiements', 'description' => 'Compte courant, compte financier, variation des avoirs extérieurs', 'sort' => 6],
        ['code' => 'MONNAIE', 'name' => 'Situation monétaire', 'description' => 'Masse monétaire, avoirs extérieurs nets, crédit intérieur', 'sort' => 7],
        ['code' => 'CADRE', 'name' => 'Cadre budgétaire', 'description' => 'Ratios budgétaires en % du PIB', 'sort' => 8],
        ['code' => 'SYNTHESE', 'name' => 'Synthèse', 'description' => 'Indicateurs de synthèse et critères de convergence', 'sort' => 9],
    ],

    'series' => [
        // ------------------------------------------------------------------ HYPOTHESES (saisies)
        $S('HYPO', 'H_G_PIB', 'Croissance du PIB réel', '%', 'input', null, null, 1, true),
        $S('HYPO', 'H_DEFL', 'Variation du déflateur du PIB', '%', 'input', null, null, 1, true),
        $S('HYPO', 'H_INFL', 'Inflation moyenne (IHPC)', '%', 'input', null, null, 1, true),
        $S('HYPO', 'H_PART_PRIM', 'Part du secteur primaire dans le PIB', '%', 'input', null, null, 1, true),
        $S('HYPO', 'H_PART_SEC', 'Part du secteur secondaire dans le PIB', '%', 'input', null, null, 1, true),
        $S('HYPO', 'H_PF', 'Pression fiscale (recettes fiscales / PIB)', '%', 'input', null, null, 1, true),
        $S('HYPO', 'H_G_MS', 'Croissance de la masse salariale', '%', 'input', null, null, 1, true),
        $S('HYPO', 'H_DEP_BS', 'Biens et services (% du PIB)', '%', 'input', null, null, 1, true),
        $S('HYPO', 'H_DEP_CAP', 'Dépenses en capital (% du PIB)', '%', 'input', null, null, 1, true),
        $S('HYPO', 'H_DONS', 'Dons (% du PIB)', '%', 'input', null, null, 1, true),
        $S('HYPO', 'H_TX_INT', 'Taux d\'intérêt apparent sur la dette', '%', 'input', null, null, 2, true),
        $S('HYPO', 'H_PART_EXT', 'Part du financement du déficit obtenue à l\'extérieur', '%', 'input', null, null, 0, true),
        $S('HYPO', 'H_EXP_PIB', 'Exportations de biens et services (% du PIB)', '%', 'input', null, null, 1, true),
        $S('HYPO', 'H_IMP_PIB', 'Importations de biens et services (% du PIB)', '%', 'input', null, null, 1, true),
        $S('HYPO', 'H_SERV_NET', 'Balance des services et revenus (% du PIB)', '%', 'input', null, null, 1, true),
        $S('HYPO', 'H_TRANSF', 'Transferts courants privés nets (% du PIB)', '%', 'input', null, null, 1, true),
        $S('HYPO', 'H_IDE', 'Investissements directs étrangers (% du PIB)', '%', 'input', null, null, 1, true),
        $S('HYPO', 'H_AUTRES_FIN', 'Autres flux financiers nets (% du PIB)', '%', 'input', null, null, 1, true),
        $S('HYPO', 'H_VITESSE', 'Vitesse de circulation de la monnaie (PIB / M2)', 'indice', 'input', null, null, 2, false),
        $S('HYPO', 'H_C_PROP', 'Propension à consommer (TRE, ModCal 2)', 'coeff.', 'input', null, null, 3, false),
        $S('HYPO', 'H_T_PREL', 'Taux de prélèvement sur le revenu des ménages (TRE)', 'coeff.', 'input', null, null, 3, false),

        // ------------------------------------------------------------------ PIB
        $S('PIB', 'PIB_REEL', 'PIB réel', $MD, 'calculated', 'PIB_REEL[-1] * (1 + H_G_PIB)', null, 0),
        $S('PIB', 'DEFL', 'Déflateur du PIB (indice)', 'indice', 'calculated', 'DEFL[-1] * (1 + H_DEFL)', null, 4),
        $S('PIB', 'PIB_NOM', 'PIB nominal', $MD, 'total', 'PIB_REEL * DEFL', null, 0),
        $S('PIB', 'PIB_PRIM', 'Secteur primaire', $MD, 'calculated', 'H_PART_PRIM * PIB_NOM', 'PIB_NOM', 0),
        $S('PIB', 'PIB_SEC', 'Secteur secondaire', $MD, 'calculated', 'H_PART_SEC * PIB_NOM', 'PIB_NOM', 0),
        $S('PIB', 'PIB_TER', 'Secteur tertiaire (solde)', $MD, 'calculated', 'PIB_NOM - PIB_PRIM - PIB_SEC', 'PIB_NOM', 0),
        $S('PIB', 'G_PIB_NOM', 'Croissance du PIB nominal', '%', 'ratio', 'IFERR(PIB_NOM / PIB_NOM[-1] - 1, 0)', null, 1, true),

        // ------------------------------------------------------------------ TOFE
        $S('TOFE', 'REC_FISC', 'Recettes fiscales', $MD, 'calculated', 'H_PF * PIB_NOM', 'RECETTES', 0),
        $S('TOFE', 'REC_NF', 'Recettes non fiscales', $MD, 'calculated', 'REC_NF[-1] * (1 + H_G_PIB + H_DEFL)', 'RECETTES', 0),
        $S('TOFE', 'RECETTES', 'Recettes totales (hors dons)', $MD, 'total', 'REC_FISC + REC_NF', null, 0),
        $S('TOFE', 'DONS', 'Dons', $MD, 'calculated', 'H_DONS * PIB_NOM', null, 0),
        $S('TOFE', 'DEP_SAL', 'Masse salariale', $MD, 'calculated', 'DEP_SAL[-1] * (1 + H_G_MS)', 'DEP_COUR', 0),
        $S('TOFE', 'DEP_BS', 'Biens et services', $MD, 'calculated', 'H_DEP_BS * PIB_NOM', 'DEP_COUR', 0),
        $S('TOFE', 'DEP_INT', 'Intérêts sur la dette', $MD, 'calculated', 'H_TX_INT * (DETTE_ENC[-1] + DETTE_ENC) / 2', 'DEP_COUR', 0),
        $S('TOFE', 'DEP_COUR', 'Dépenses courantes', $MD, 'total', 'DEP_SAL + DEP_BS + DEP_INT', 'DEP_TOT', 0),
        $S('TOFE', 'DEP_CAP', 'Dépenses en capital', $MD, 'calculated', 'H_DEP_CAP * PIB_NOM', 'DEP_TOT', 0),
        $S('TOFE', 'DEP_TOT', 'Dépenses totales', $MD, 'total', 'DEP_COUR + DEP_CAP', null, 0),
        $S('TOFE', 'SOLDE_GLOBAL', 'Solde global (dons compris)', $MD, 'total', 'RECETTES + DONS - DEP_TOT', null, 0),
        $S('TOFE', 'SOLDE_PRIM', 'Solde primaire', $MD, 'calculated', 'SOLDE_GLOBAL + DEP_INT', null, 0),
        $S('TOFE', 'FINANCEMENT', 'Besoin de financement', $MD, 'calculated', '-SOLDE_GLOBAL', null, 0),

        // ------------------------------------------------------------------ DETTE
        $S('DETTE', 'DETTE_ENC', 'Encours de la dette publique', $MD, 'total', 'DETTE_ENC[-1] - SOLDE_GLOBAL', null, 0),
        $S('DETTE', 'DETTE_PIB', 'Dette publique / PIB', '%', 'ratio', 'DETTE_ENC / PIB_NOM', null, 1, true),
        $S('DETTE', 'INT_REC', 'Intérêts / recettes fiscales', '%', 'ratio', 'DEP_INT / REC_FISC', null, 1, true),

        // ------------------------------------------------------------------ BALANCE DES PAIEMENTS
        $S('BDP', 'EXPORTS', 'Exportations de biens et services', $MD, 'calculated', 'H_EXP_PIB * PIB_NOM', null, 0),
        $S('BDP', 'IMPORTS', 'Importations de biens et services', $MD, 'calculated', 'H_IMP_PIB * PIB_NOM', null, 0),
        $S('BDP', 'BAL_COMM', 'Balance commerciale', $MD, 'total', 'EXPORTS - IMPORTS', null, 0),
        $S('BDP', 'SERV_NET', 'Services et revenus nets', $MD, 'calculated', 'H_SERV_NET * PIB_NOM', null, 0),
        $S('BDP', 'TRANSF_NET', 'Transferts courants nets (privés + dons)', $MD, 'calculated', 'H_TRANSF * PIB_NOM + DONS', null, 0),
        $S('BDP', 'SOLDE_COUR', 'Solde du compte courant', $MD, 'total', 'BAL_COMM + SERV_NET + TRANSF_NET', null, 0),
        $S('BDP', 'SOLDE_COUR_PIB', 'Solde courant / PIB', '%', 'ratio', 'SOLDE_COUR / PIB_NOM', null, 1, true),
        $S('BDP', 'IDE', 'Investissements directs étrangers', $MD, 'calculated', 'H_IDE * PIB_NOM', 'COMPTE_FIN', 0),
        $S('BDP', 'EMPR_EXT', 'Emprunts publics extérieurs nets', $MD, 'calculated', 'H_PART_EXT * FINANCEMENT', 'COMPTE_FIN', 0),
        $S('BDP', 'AUTRES_FIN', 'Autres flux financiers nets', $MD, 'calculated', 'H_AUTRES_FIN * PIB_NOM', 'COMPTE_FIN', 0),
        $S('BDP', 'COMPTE_FIN', 'Compte de capital et financier', $MD, 'total', 'IDE + EMPR_EXT + AUTRES_FIN', null, 0),
        $S('BDP', 'VAR_AEN', 'Variation des avoirs extérieurs nets', $MD, 'total', 'SOLDE_COUR + COMPTE_FIN', null, 0),

        // ------------------------------------------------------------------ SITUATION MONETAIRE
        $S('MONNAIE', 'M2', 'Masse monétaire (M2)', $MD, 'total', 'PIB_NOM / H_VITESSE', null, 0),
        $S('MONNAIE', 'AEN', 'Avoirs extérieurs nets', $MD, 'calculated', 'AEN[-1] + VAR_AEN', null, 0),
        $S('MONNAIE', 'CNG', 'Créances nettes sur l\'État', $MD, 'calculated', 'CNG[-1] + (1 - H_PART_EXT) * FINANCEMENT', 'CRED_INT', 0),
        $S('MONNAIE', 'CRED_INT', 'Crédit intérieur net (M2 - AEN)', $MD, 'total', 'M2 - AEN', null, 0),
        $S('MONNAIE', 'CRED_ECO', 'Crédit à l\'économie (solde)', $MD, 'calculated', 'CRED_INT - CNG', 'CRED_INT', 0),
        $S('MONNAIE', 'G_M2', 'Croissance de la masse monétaire', '%', 'ratio', 'IFERR(M2 / M2[-1] - 1, 0)', null, 1, true),

        // ------------------------------------------------------------------ TRE (calculé par le moteur dédié)
        $S('TRE', 'TRE_PIB', 'PIB issu du TRE (production - consommation intermédiaire)', $MD, 'solver', null, null, 0),
        $S('TRE', 'TRE_ECART', 'Écart ressources - emplois (total)', $MD, 'solver', null, null, 3),
        $S('TRE', 'TRE_ECART_EMP', 'Écart emplois (somme des écarts absolus par produit)', $MD, 'solver', null, null, 3),
        $S('TRE', 'TRE_ITER', 'Nombre d\'itérations d\'équilibrage du TRE', 'nb', 'solver', null, null, 0),

        // ------------------------------------------------------------------ CADRE BUDGETAIRE
        $S('CADRE', 'REC_PIB', 'Recettes totales / PIB', '%', 'ratio', 'RECETTES / PIB_NOM', null, 1, true),
        $S('CADRE', 'PF', 'Pression fiscale', '%', 'ratio', 'REC_FISC / PIB_NOM', null, 1, true),
        $S('CADRE', 'DEP_PIB', 'Dépenses totales / PIB', '%', 'ratio', 'DEP_TOT / PIB_NOM', null, 1, true),
        $S('CADRE', 'DEP_CAP_PIB', 'Dépenses en capital / PIB', '%', 'ratio', 'DEP_CAP / PIB_NOM', null, 1, true),
        $S('CADRE', 'SOLDE_PIB', 'Solde global (dons compris) / PIB', '%', 'ratio', 'SOLDE_GLOBAL / PIB_NOM', null, 1, true),
        $S('CADRE', 'SOLDE_PRIM_PIB', 'Solde primaire / PIB', '%', 'ratio', 'SOLDE_PRIM / PIB_NOM', null, 1, true),
        $S('CADRE', 'MS_REC', 'Masse salariale / recettes fiscales', '%', 'ratio', 'DEP_SAL / REC_FISC', null, 1, true),

        // ------------------------------------------------------------------ SYNTHESE
        $S('SYNTHESE', 'S_PIB_REEL', 'PIB réel', $MD, 'calculated', 'PIB_REEL', null, 0),
        $S('SYNTHESE', 'S_G_PIB', 'Croissance du PIB réel', '%', 'ratio', 'H_G_PIB', null, 1, true),
        $S('SYNTHESE', 'S_PIB_NOM', 'PIB nominal', $MD, 'calculated', 'PIB_NOM', null, 0),
        $S('SYNTHESE', 'S_INFL', 'Inflation moyenne', '%', 'ratio', 'H_INFL', null, 1, true),
        $S('SYNTHESE', 'S_SOLDE_PIB', 'Solde global (dons compris) / PIB', '%', 'ratio', 'SOLDE_PIB', null, 1, true),
        $S('SYNTHESE', 'S_DETTE_PIB', 'Dette publique / PIB', '%', 'ratio', 'DETTE_PIB', null, 1, true),
        $S('SYNTHESE', 'S_PF', 'Pression fiscale', '%', 'ratio', 'PF', null, 1, true),
        $S('SYNTHESE', 'S_MS_REC', 'Masse salariale / recettes fiscales', '%', 'ratio', 'MS_REC', null, 1, true),
        $S('SYNTHESE', 'S_SOLDE_COUR', 'Solde courant / PIB', '%', 'ratio', 'SOLDE_COUR_PIB', null, 1, true),
        $S('SYNTHESE', 'S_G_M2', 'Croissance de la masse monétaire', '%', 'ratio', 'G_M2', null, 1, true),
    ],

    // Critères de convergence (UEMOA) : series_code, opérateur, seuil
    'criteria' => [
        ['code' => 'C1', 'label' => 'Solde budgétaire global, dons compris / PIB ≥ -3 %', 'series_code' => 'S_SOLDE_PIB', 'operator' => '>=', 'threshold' => -0.03, 'sort' => 1],
        ['code' => 'C2', 'label' => 'Dette publique / PIB ≤ 70 %', 'series_code' => 'S_DETTE_PIB', 'operator' => '<=', 'threshold' => 0.70, 'sort' => 2],
        ['code' => 'C3', 'label' => 'Inflation annuelle moyenne ≤ 3 %', 'series_code' => 'S_INFL', 'operator' => '<=', 'threshold' => 0.03, 'sort' => 3],
        ['code' => 'C4', 'label' => 'Masse salariale / recettes fiscales ≤ 35 %', 'series_code' => 'S_MS_REC', 'operator' => '<=', 'threshold' => 0.35, 'sort' => 4],
        ['code' => 'C5', 'label' => 'Pression fiscale ≥ 20 %', 'series_code' => 'S_PF', 'operator' => '>=', 'threshold' => 0.20, 'sort' => 5],
    ],

    // Produits et colonnes du TRE
    'tre_products' => [
        ['code' => 'AGR', 'label' => 'Agriculture vivrière', 'sort' => 1],
        ['code' => 'ELE', 'label' => 'Élevage et chasse', 'sort' => 2],
        ['code' => 'PET', 'label' => 'Pétrole brut', 'sort' => 3],
        ['code' => 'OR', 'label' => 'Or', 'sort' => 4],
        ['code' => 'COM', 'label' => 'Commerce', 'sort' => 5],
        ['code' => 'ADM', 'label' => 'Administration publique', 'sort' => 6],
    ],
    'tre_columns' => [
        ['code' => 'PROD', 'label' => 'Production', 'grp' => 'ressources', 'sort' => 1, 'is_exogenous' => true],
        ['code' => 'IMP', 'label' => 'Importations', 'grp' => 'ressources', 'sort' => 2, 'is_exogenous' => false],
        ['code' => 'TAXES', 'label' => 'Impôts nets sur produits', 'grp' => 'ressources', 'sort' => 3, 'is_exogenous' => true],
        ['code' => 'CI', 'label' => 'Consommation intermédiaire', 'grp' => 'emplois', 'sort' => 4, 'is_exogenous' => true],
        ['code' => 'CF_MEN', 'label' => 'Consommation finale des ménages', 'grp' => 'emplois', 'sort' => 5, 'is_exogenous' => false],
        ['code' => 'CF_APU', 'label' => 'Consommation finale des administrations', 'grp' => 'emplois', 'sort' => 6, 'is_exogenous' => true],
        ['code' => 'FBCF', 'label' => 'Formation brute de capital fixe', 'grp' => 'emplois', 'sort' => 7, 'is_exogenous' => true],
        ['code' => 'STOCKS', 'label' => 'Variation de stocks', 'grp' => 'emplois', 'sort' => 8, 'is_exogenous' => true],
        ['code' => 'EXP', 'label' => 'Exportations', 'grp' => 'emplois', 'sort' => 9, 'is_exogenous' => true],
    ],
];
