<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\YearController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExcelController;
use App\Http\Controllers\ModuleController;
use App\Http\Controllers\RunController;
use App\Http\Controllers\ScenarioController;
use App\Http\Controllers\SyntheseController;
use App\Http\Controllers\TreController;
use Illuminate\Support\Facades\Route;

Route::get('/login', [AuthController::class, 'showLogin'])->name('login')->middleware('guest');
Route::post('/login', [AuthController::class, 'login'])->middleware(['guest', 'throttle:10,1']);
Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

Route::middleware('auth')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/scenarios', [ScenarioController::class, 'index'])->name('scenarios.index');
    Route::post('/scenarios', [ScenarioController::class, 'store'])->name('scenarios.store');
    Route::put('/scenarios/{scenario}', [ScenarioController::class, 'update'])->name('scenarios.update');
    Route::delete('/scenarios/{scenario}', [ScenarioController::class, 'destroy'])->name('scenarios.destroy');

    Route::get('/scenarios/{scenario}/modules/{module}', [ModuleController::class, 'show'])->name('modules.show');
    Route::put('/scenarios/{scenario}/modules/{module}', [ModuleController::class, 'update'])->name('modules.update');

    Route::get('/scenarios/{scenario}/tre', [TreController::class, 'show'])->name('tre.show');
    Route::put('/scenarios/{scenario}/tre', [TreController::class, 'update'])->name('tre.update');

    Route::get('/scenarios/{scenario}/runs', [RunController::class, 'index'])->name('runs.index');
    Route::post('/scenarios/{scenario}/runs', [RunController::class, 'store'])->name('runs.store');

    Route::get('/scenarios/{scenario}/synthese', [SyntheseController::class, 'show'])->name('synthese.show');
    Route::post('/scenarios/{scenario}/fiches', [SyntheseController::class, 'storeFiche'])->name('fiches.store');
    Route::get('/fiches/{fiche}', [SyntheseController::class, 'fiche'])->name('fiches.show');
    Route::get('/comparaison', [SyntheseController::class, 'compare'])->name('compare');

    Route::middleware('can:admin')->prefix('admin/sauvegarde')->group(function () {
        Route::get('/', [BackupController::class, 'index'])->name('backup.index');
        Route::get('/telecharger', [BackupController::class, 'download'])->name('backup.download');
        Route::post('/enregistrer', [BackupController::class, 'save'])->name('backup.save');
        Route::get('/fichier/{name}', [BackupController::class, 'file'])->name('backup.file');
        Route::delete('/fichier/{name}', [BackupController::class, 'destroyFile'])->name('backup.file.destroy');
        Route::post('/restaurer', [BackupController::class, 'restore'])->name('backup.restore')->middleware('throttle:5,1');
        Route::post('/vider', [BackupController::class, 'purge'])->name('backup.purge')->middleware('throttle:5,1');
    });

    Route::get('/scenarios/{scenario}/annees', [YearController::class, 'show'])->name('years.show');
    Route::post('/scenarios/{scenario}/annees', [YearController::class, 'store'])->name('years.store');
    Route::put('/scenarios/{scenario}/annees', [YearController::class, 'updateProjection'])->name('years.update');

    Route::get('/catalogue/{module?}', [CatalogController::class, 'index'])->name('catalogue.index');
    Route::put('/catalogue/{module}', [CatalogController::class, 'update'])->name('catalogue.update');
    Route::post('/catalogue/{module}/series', [CatalogController::class, 'store'])->name('catalogue.store');
    Route::delete('/catalogue/series/{series}', [CatalogController::class, 'destroy'])->name('catalogue.destroy');

    Route::get('/scenarios/{scenario}/excel', [ExcelController::class, 'index'])->name('excel.index');
    Route::get('/scenarios/{scenario}/excel/export', [ExcelController::class, 'export'])->name('excel.export');
    Route::post('/scenarios/{scenario}/excel/import', [ExcelController::class, 'upload'])->name('excel.upload');
    Route::get('/scenarios/{scenario}/excel/import/{batch}', [ExcelController::class, 'preview'])->name('excel.preview');
    Route::post('/scenarios/{scenario}/excel/import/{batch}', [ExcelController::class, 'apply'])->name('excel.apply');
});
