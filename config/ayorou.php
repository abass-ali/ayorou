<?php

return [
    // Convergence du calcul itératif (équivalent de l'option d'itération d'Excel : 100 itérations, variation 0,0001)
    'tolerance' => (float) env('AYOROU_TOLERANCE', 0.000001),
    'max_iterations' => (int) env('AYOROU_MAX_ITER', 100),

    // Tolérance d'équilibre du TRE (Ecart20xx et EcartEmploi20xx <= 0,01 dans AYOROU)
    'tre_tolerance' => (float) env('AYOROU_TRE_TOLERANCE', 0.01),

    // true : le calcul s'exécute dans la requête ; false : il est mis en file d'attente (php artisan queue:work)
    'run_sync' => (bool) env('AYOROU_RUN_SYNC', true),

    // Import Excel
    'import_max_errors' => 200,
    'import_max_mb' => 20,

    // Restauration : taille maximale du fichier .sql (Mo)
    'backup_max_mb' => 200,

    'unit' => 'milliards de FCFA',
];
