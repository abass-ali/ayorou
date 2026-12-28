-- =====================================================================================
-- Plateforme AYOROU - schéma PostgreSQL (référence)
-- Cadrage macroéconomique et budgétaire : PIB, TRE, TOFE, dette, BdP, situation monétaire,
-- hypothèses, synthèse. Source de vérité en production : les migrations Laravel
-- (database/migrations) ; ce fichier est équivalent et sert à la lecture, à la revue et au BI.
-- Testé sur PostgreSQL 16.
-- =====================================================================================

-- ---------- utilisateurs (la table standard de Laravel + rôle) ----------
CREATE TABLE users (
    id                BIGSERIAL PRIMARY KEY,
    name              VARCHAR(255) NOT NULL,
    email             VARCHAR(255) NOT NULL UNIQUE,
    email_verified_at TIMESTAMP(0),
    password          VARCHAR(255) NOT NULL,
    role              VARCHAR(20)  NOT NULL DEFAULT 'lecteur' CHECK (role IN ('admin', 'analyste', 'lecteur')),
    remember_token    VARCHAR(100),
    created_at        TIMESTAMP(0),
    updated_at        TIMESTAMP(0)
);

-- ---------- scénarios ----------
CREATE TABLE scenarios (
    id                    BIGSERIAL PRIMARY KEY,
    code                  VARCHAR(40)  NOT NULL UNIQUE,
    name                  VARCHAR(150) NOT NULL,
    description           TEXT,
    base_scenario_id      BIGINT REFERENCES scenarios(id) ON DELETE SET NULL,
    mod_cal               SMALLINT     NOT NULL DEFAULT 1 CHECK (mod_cal IN (1, 2)),
    start_year            SMALLINT     NOT NULL,
    first_projection_year SMALLINT     NOT NULL,
    last_year             SMALLINT     NOT NULL,
    status                VARCHAR(20)  NOT NULL DEFAULT 'brouillon' CHECK (status IN ('brouillon', 'valide', 'archive')),
    created_by            BIGINT REFERENCES users(id) ON DELETE SET NULL,
    created_at            TIMESTAMP(0),
    updated_at            TIMESTAMP(0),
    CHECK (start_year <= first_projection_year AND first_projection_year <= last_year)
);

-- ---------- modules (feuilles du modèle) et séries ----------
CREATE TABLE modules (
    code        VARCHAR(20) PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,
    description TEXT,
    sort        SMALLINT NOT NULL DEFAULT 0
);

CREATE TABLE series (
    id            BIGSERIAL PRIMARY KEY,
    module_code   VARCHAR(20)  NOT NULL REFERENCES modules(code) ON UPDATE CASCADE ON DELETE RESTRICT,
    code          VARCHAR(60)  NOT NULL UNIQUE,
    label         VARCHAR(200) NOT NULL,
    unit          VARCHAR(30),
    parent_id     BIGINT REFERENCES series(id) ON DELETE SET NULL,
    level         SMALLINT     NOT NULL DEFAULT 0,
    sort          INTEGER      NOT NULL DEFAULT 0,
    kind          VARCHAR(15)  NOT NULL DEFAULT 'input' CHECK (kind IN ('input', 'calculated', 'ratio', 'total', 'solver')),
    formula       TEXT,
    decimals      SMALLINT     NOT NULL DEFAULT 1,
    is_percentage BOOLEAN      NOT NULL DEFAULT FALSE,
    description   TEXT,
    created_at    TIMESTAMP(0),
    updated_at    TIMESTAMP(0),
    CHECK (kind IN ('input', 'solver') OR formula IS NOT NULL)
);
CREATE INDEX series_module_sort_idx ON series (module_code, sort);

-- ---------- valeurs annuelles par scénario ----------
CREATE TABLE series_values (
    scenario_id BIGINT      NOT NULL REFERENCES scenarios(id) ON DELETE CASCADE,
    series_id   BIGINT      NOT NULL REFERENCES series(id)    ON DELETE CASCADE,
    year        SMALLINT    NOT NULL CHECK (year BETWEEN 1900 AND 2200),
    value       NUMERIC(24, 8),
    status      VARCHAR(12) NOT NULL DEFAULT 'hypothese' CHECK (status IN ('historique', 'hypothese', 'calcule')),
    updated_by  BIGINT REFERENCES users(id) ON DELETE SET NULL,
    updated_at  TIMESTAMP(0),
    PRIMARY KEY (scenario_id, series_id, year)
);
CREATE INDEX series_values_series_year_idx ON series_values (series_id, year);

-- ---------- TRE (tableau ressources-emplois) ----------
CREATE TABLE tre_products (
    id    BIGSERIAL PRIMARY KEY,
    code  VARCHAR(20)  NOT NULL UNIQUE,
    label VARCHAR(150) NOT NULL,
    sort  SMALLINT NOT NULL DEFAULT 0
);

CREATE TABLE tre_columns (
    code         VARCHAR(20) PRIMARY KEY,
    label        VARCHAR(150) NOT NULL,
    grp          VARCHAR(10)  NOT NULL CHECK (grp IN ('ressources', 'emplois')),
    sort         SMALLINT NOT NULL DEFAULT 0,
    is_exogenous BOOLEAN  NOT NULL DEFAULT TRUE
);

CREATE TABLE tre_cells (
    scenario_id BIGINT      NOT NULL REFERENCES scenarios(id)    ON DELETE CASCADE,
    year        SMALLINT    NOT NULL,
    product_id  BIGINT      NOT NULL REFERENCES tre_products(id) ON DELETE CASCADE,
    column_code VARCHAR(20) NOT NULL REFERENCES tre_columns(code) ON UPDATE CASCADE ON DELETE RESTRICT,
    value       NUMERIC(24, 8) NOT NULL DEFAULT 0,
    PRIMARY KEY (scenario_id, year, product_id, column_code)
);

-- ---------- critères de convergence ----------
CREATE TABLE criteria (
    id          BIGSERIAL PRIMARY KEY,
    code        VARCHAR(20)  NOT NULL UNIQUE,
    label       VARCHAR(200) NOT NULL,
    series_code VARCHAR(60)  NOT NULL REFERENCES series(code) ON UPDATE CASCADE ON DELETE CASCADE,
    operator    VARCHAR(2)   NOT NULL CHECK (operator IN ('>=', '<=')),
    threshold   NUMERIC(14, 6) NOT NULL,
    sort        SMALLINT NOT NULL DEFAULT 0
);

-- ---------- exécutions du modèle, imports Excel, journal d'audit, fiches ----------
CREATE TABLE model_runs (
    id          BIGSERIAL PRIMARY KEY,
    scenario_id BIGINT NOT NULL REFERENCES scenarios(id) ON DELETE CASCADE,
    user_id     BIGINT REFERENCES users(id) ON DELETE SET NULL,
    status      VARCHAR(12) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'running', 'success', 'warning', 'failed')),
    mod_cal     SMALLINT NOT NULL DEFAULT 1,
    iterations  INTEGER,
    max_error   DOUBLE PRECISION,
    started_at  TIMESTAMP(0),
    finished_at TIMESTAMP(0),
    log         JSONB,
    created_at  TIMESTAMP(0),
    updated_at  TIMESTAMP(0)
);
CREATE INDEX model_runs_scenario_idx ON model_runs (scenario_id, created_at DESC);

CREATE TABLE import_batches (
    id          BIGSERIAL PRIMARY KEY,
    scenario_id BIGINT NOT NULL REFERENCES scenarios(id) ON DELETE CASCADE,
    user_id     BIGINT REFERENCES users(id) ON DELETE SET NULL,
    filename    VARCHAR(255) NOT NULL,
    path        VARCHAR(500) NOT NULL,
    status      VARCHAR(12) NOT NULL DEFAULT 'preview' CHECK (status IN ('preview', 'applied', 'failed')),
    options     JSONB,
    summary     JSONB,
    created_at  TIMESTAMP(0),
    updated_at  TIMESTAMP(0)
);

CREATE TABLE audit_logs (
    id          BIGSERIAL PRIMARY KEY,
    user_id     BIGINT REFERENCES users(id)     ON DELETE SET NULL,
    scenario_id BIGINT REFERENCES scenarios(id) ON DELETE CASCADE,
    action      VARCHAR(30) NOT NULL,
    series_code VARCHAR(60),
    year        SMALLINT,
    old_value   NUMERIC(24, 8),
    new_value   NUMERIC(24, 8),
    context     JSONB,
    created_at  TIMESTAMP(0) NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX audit_logs_scenario_idx ON audit_logs (scenario_id, created_at DESC);

CREATE TABLE fiche_syntheses (
    id          BIGSERIAL PRIMARY KEY,
    scenario_id BIGINT NOT NULL REFERENCES scenarios(id) ON DELETE CASCADE,
    title       VARCHAR(200) NOT NULL,
    year_from   SMALLINT NOT NULL,
    year_to     SMALLINT NOT NULL,
    commentary  TEXT,
    created_by  BIGINT REFERENCES users(id) ON DELETE SET NULL,
    created_at  TIMESTAMP(0),
    updated_at  TIMESTAMP(0),
    CHECK (year_from <= year_to)
);

-- ---------- vue à plat pour le BI (Power BI, Superset...) ----------
CREATE VIEW v_series_values AS
SELECT sc.code        AS scenario,
       s.module_code  AS module,
       s.code         AS series_code,
       s.label        AS series_label,
       s.unit,
       s.is_percentage,
       v.year,
       v.value,
       v.status
FROM series_values v
JOIN series    s  ON s.id  = v.series_id
JOIN scenarios sc ON sc.id = v.scenario_id;

-- ---------- vue : contrôle des critères de convergence ----------
CREATE VIEW v_criteria_status AS
SELECT sc.code AS scenario,
       c.code  AS criterion,
       c.label,
       v.year,
       v.value,
       c.operator,
       c.threshold,
       CASE WHEN v.value IS NULL THEN NULL
            WHEN c.operator = '>=' THEN v.value >= c.threshold
            ELSE v.value <= c.threshold END AS respected
FROM criteria c
JOIN series        s  ON s.code = c.series_code
JOIN series_values v  ON v.series_id = s.id
JOIN scenarios     sc ON sc.id = v.scenario_id;
