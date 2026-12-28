<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Valeurs des séries, cellules du TRE, exécutions, imports Excel, audit, fiches de synthèse, vues BI. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('series_values', function (Blueprint $table) {
            $table->foreignId('scenario_id')->constrained('scenarios')->cascadeOnDelete();
            $table->foreignId('series_id')->constrained('series')->cascadeOnDelete();
            $table->smallInteger('year');
            $table->decimal('value', 24, 8)->nullable();
            $table->string('status', 12)->default('hypothese');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('updated_at')->nullable();
            $table->primary(['scenario_id', 'series_id', 'year']);
            $table->index(['series_id', 'year'], 'series_values_series_year_idx');
        });
        DB::statement('ALTER TABLE series_values ADD CONSTRAINT series_values_year_check CHECK (year BETWEEN 1900 AND 2200)');
        DB::statement("ALTER TABLE series_values ADD CONSTRAINT series_values_status_check CHECK (status IN ('historique', 'hypothese', 'calcule'))");

        Schema::create('tre_cells', function (Blueprint $table) {
            $table->foreignId('scenario_id')->constrained('scenarios')->cascadeOnDelete();
            $table->smallInteger('year');
            $table->foreignId('product_id')->constrained('tre_products')->cascadeOnDelete();
            $table->string('column_code', 20);
            $table->decimal('value', 24, 8)->default(0);
            $table->primary(['scenario_id', 'year', 'product_id', 'column_code']);
            $table->foreign('column_code')->references('code')->on('tre_columns')->cascadeOnUpdate()->restrictOnDelete();
        });

        Schema::create('model_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scenario_id')->constrained('scenarios')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 12)->default('pending');
            $table->smallInteger('mod_cal')->default(1);
            $table->integer('iterations')->nullable();
            $table->double('max_error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->jsonb('log')->nullable();
            $table->timestamps();
            $table->index(['scenario_id', 'created_at'], 'model_runs_scenario_idx');
        });
        DB::statement("ALTER TABLE model_runs ADD CONSTRAINT model_runs_status_check CHECK (status IN ('pending', 'running', 'success', 'warning', 'failed'))");

        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scenario_id')->constrained('scenarios')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('filename', 255);
            $table->string('path', 500);
            $table->string('status', 12)->default('preview');
            $table->jsonb('options')->nullable();
            $table->jsonb('summary')->nullable();
            $table->timestamps();
        });
        DB::statement("ALTER TABLE import_batches ADD CONSTRAINT import_batches_status_check CHECK (status IN ('preview', 'applied', 'failed'))");

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('scenario_id')->nullable()->constrained('scenarios')->cascadeOnDelete();
            $table->string('action', 30);
            $table->string('series_code', 60)->nullable();
            $table->smallInteger('year')->nullable();
            $table->decimal('old_value', 24, 8)->nullable();
            $table->decimal('new_value', 24, 8)->nullable();
            $table->jsonb('context')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['scenario_id', 'created_at'], 'audit_logs_scenario_idx');
        });

        Schema::create('fiche_syntheses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scenario_id')->constrained('scenarios')->cascadeOnDelete();
            $table->string('title', 200);
            $table->smallInteger('year_from');
            $table->smallInteger('year_to');
            $table->text('commentary')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        DB::statement('ALTER TABLE fiche_syntheses ADD CONSTRAINT fiche_syntheses_years_check CHECK (year_from <= year_to)');

        DB::statement(<<<'SQL'
            CREATE VIEW v_series_values AS
            SELECT sc.code AS scenario, s.module_code AS module, s.code AS series_code, s.label AS series_label,
                   s.unit, s.is_percentage, v.year, v.value, v.status
            FROM series_values v
            JOIN series s ON s.id = v.series_id
            JOIN scenarios sc ON sc.id = v.scenario_id
        SQL);
        DB::statement(<<<'SQL'
            CREATE VIEW v_criteria_status AS
            SELECT sc.code AS scenario, c.code AS criterion, c.label, v.year, v.value, c.operator, c.threshold,
                   CASE WHEN v.value IS NULL THEN NULL
                        WHEN c.operator = '>=' THEN v.value >= c.threshold
                        ELSE v.value <= c.threshold END AS respected
            FROM criteria c
            JOIN series s ON s.code = c.series_code
            JOIN series_values v ON v.series_id = s.id
            JOIN scenarios sc ON sc.id = v.scenario_id
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS v_criteria_status');
        DB::statement('DROP VIEW IF EXISTS v_series_values');
        Schema::dropIfExists('fiche_syntheses');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('import_batches');
        Schema::dropIfExists('model_runs');
        Schema::dropIfExists('tre_cells');
        Schema::dropIfExists('series_values');
    }
};
