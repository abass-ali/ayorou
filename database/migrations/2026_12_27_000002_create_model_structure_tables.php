<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Scénarios, modules, séries (catalogue des lignes du modèle), TRE (produits, colonnes) et critères. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scenarios', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->foreignId('base_scenario_id')->nullable()->constrained('scenarios')->nullOnDelete();
            $table->smallInteger('mod_cal')->default(1);
            $table->smallInteger('start_year');
            $table->smallInteger('first_projection_year');
            $table->smallInteger('last_year');
            $table->string('status', 20)->default('brouillon');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        DB::statement('ALTER TABLE scenarios ADD CONSTRAINT scenarios_mod_cal_check CHECK (mod_cal IN (1, 2))');
        DB::statement("ALTER TABLE scenarios ADD CONSTRAINT scenarios_status_check CHECK (status IN ('brouillon', 'valide', 'archive'))");
        DB::statement('ALTER TABLE scenarios ADD CONSTRAINT scenarios_years_check CHECK (start_year <= first_projection_year AND first_projection_year <= last_year)');

        Schema::create('modules', function (Blueprint $table) {
            $table->string('code', 20)->primary();
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->smallInteger('sort')->default(0);
        });

        Schema::create('series', function (Blueprint $table) {
            $table->id();
            $table->string('module_code', 20);
            $table->string('code', 60)->unique();
            $table->string('label', 200);
            $table->string('unit', 30)->nullable();
            $table->foreignId('parent_id')->nullable()->constrained('series')->nullOnDelete();
            $table->smallInteger('level')->default(0);
            $table->integer('sort')->default(0);
            $table->string('kind', 15)->default('input');
            $table->text('formula')->nullable();
            $table->smallInteger('decimals')->default(1);
            $table->boolean('is_percentage')->default(false);
            $table->text('description')->nullable();
            $table->timestamps();
            $table->foreign('module_code')->references('code')->on('modules')->cascadeOnUpdate()->restrictOnDelete();
            $table->index(['module_code', 'sort'], 'series_module_sort_idx');
        });
        DB::statement("ALTER TABLE series ADD CONSTRAINT series_kind_check CHECK (kind IN ('input', 'calculated', 'ratio', 'total', 'solver'))");
        DB::statement("ALTER TABLE series ADD CONSTRAINT series_formula_check CHECK (kind IN ('input', 'solver') OR formula IS NOT NULL)");

        Schema::create('tre_products', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('label', 150);
            $table->smallInteger('sort')->default(0);
        });

        Schema::create('tre_columns', function (Blueprint $table) {
            $table->string('code', 20)->primary();
            $table->string('label', 150);
            $table->string('grp', 10);
            $table->smallInteger('sort')->default(0);
            $table->boolean('is_exogenous')->default(true);
        });
        DB::statement("ALTER TABLE tre_columns ADD CONSTRAINT tre_columns_grp_check CHECK (grp IN ('ressources', 'emplois'))");

        Schema::create('criteria', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('label', 200);
            $table->string('series_code', 60);
            $table->string('operator', 2);
            $table->decimal('threshold', 14, 6);
            $table->smallInteger('sort')->default(0);
            $table->foreign('series_code')->references('code')->on('series')->cascadeOnUpdate()->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE criteria ADD CONSTRAINT criteria_operator_check CHECK (operator IN ('>=', '<='))");
    }

    public function down(): void
    {
        Schema::dropIfExists('criteria');
        Schema::dropIfExists('tre_columns');
        Schema::dropIfExists('tre_products');
        Schema::dropIfExists('series');
        Schema::dropIfExists('modules');
        Schema::dropIfExists('scenarios');
    }
};
