-- ============================================================================
-- 002 — Sites, clients, relevés de contrôle, alertes, sauvegardes
-- ============================================================================

-- Clients (un client peut avoir plusieurs sites ; sert aussi aux rapports V2)
CREATE TABLE IF NOT EXISTS clients (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(120) NOT NULL,
    email       VARCHAR(190) NULL,
    phone       VARCHAR(40)  NULL,
    notes       TEXT NULL,
    is_demo     TINYINT(1) NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL,
    UNIQUE KEY uq_clients_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sites suivis. Les colonnes « état courant » sont mises à jour par le cron
-- pour afficher la vue d'ensemble sans recalcul.
CREATE TABLE IF NOT EXISTS sites (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    client_id          INT UNSIGNED NULL,
    name               VARCHAR(120) NOT NULL,
    url                VARCHAR(255) NOT NULL,
    stack              VARCHAR(20)  NOT NULL DEFAULT 'php' COMMENT 'php, laravel, wordpress, other',
    stack_detail       VARCHAR(60)  NOT NULL DEFAULT '' COMMENT 'Précision libre, ex. « Stripe »',
    host               VARCHAR(80)  NOT NULL DEFAULT '' COMMENT 'Hébergeur',
    notes              TEXT NULL,
    agent_url          VARCHAR(255) NOT NULL DEFAULT '',
    agent_key          TEXT NULL COMMENT 'Clé secrète de l agent, chiffrée (Crypto)',
    agent_version      VARCHAR(20) NULL,
    -- Planification des sauvegardes
    backup_frequency   VARCHAR(10) NOT NULL DEFAULT 'none' COMMENT 'none, daily, weekly',
    backup_scope       VARCHAR(10) NOT NULL DEFAULT 'db' COMMENT 'db ou full (base + fichiers)',
    -- État courant (alimenté par les contrôles)
    status             VARCHAR(10) NOT NULL DEFAULT 'unknown' COMMENT 'unknown, ok, down',
    fail_count         SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Échecs consécutifs',
    last_http_code     SMALLINT UNSIGNED NULL,
    last_response_ms   INT UNSIGNED NULL,
    last_error         VARCHAR(255) NULL,
    last_check_at      DATETIME NULL,
    ssl_expires_at     DATETIME NULL,
    domain_expires_at  DATETIME NULL,
    php_version        VARCHAR(20) NULL,
    cms_version        VARCHAR(40) NULL,
    last_backup_at     DATETIME NULL,
    is_demo            TINYINT(1) NOT NULL DEFAULT 0,
    archived_at        DATETIME NULL,
    created_at         DATETIME NOT NULL,
    updated_at         DATETIME NULL,
    KEY idx_sites_client (client_id),
    KEY idx_sites_archived (archived_at),
    CONSTRAINT fk_sites_client FOREIGN KEY (client_id) REFERENCES clients (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Relevés de contrôle (historique, purgé au-delà de la rétention)
CREATE TABLE IF NOT EXISTS checks (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    site_id      INT UNSIGNED NOT NULL,
    type         VARCHAR(20) NOT NULL COMMENT 'http, ssl, domain, agent_status, integrity',
    ok           TINYINT(1) NOT NULL,
    http_code    SMALLINT UNSIGNED NULL,
    response_ms  INT UNSIGNED NULL,
    detail       TEXT NULL COMMENT 'JSON',
    created_at   DATETIME NOT NULL,
    KEY idx_checks_site_type (site_id, type, created_at),
    KEY idx_checks_created (created_at),
    CONSTRAINT fk_checks_site FOREIGN KEY (site_id) REFERENCES sites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Alertes (une seule alerte ouverte par site et par type)
CREATE TABLE IF NOT EXISTS alerts (
    id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    site_id           INT UNSIGNED NULL,
    type              VARCHAR(30) NOT NULL COMMENT 'down, ssl_expiry, domain_expiry, backup_late, integrity, php_obsolete, php_errors',
    severity          VARCHAR(10) NOT NULL DEFAULT 'warn' COMMENT 'down, warn, info',
    title             VARCHAR(190) NOT NULL,
    detail            VARCHAR(255) NULL,
    state             VARCHAR(12) NOT NULL DEFAULT 'open' COMMENT 'open, acknowledged, resolved',
    first_seen_at     DATETIME NOT NULL,
    last_seen_at      DATETIME NOT NULL,
    last_notified_at  DATETIME NULL,
    resolved_at       DATETIME NULL,
    acknowledged_at   DATETIME NULL,
    acknowledged_by   INT UNSIGNED NULL,
    is_demo           TINYINT(1) NOT NULL DEFAULT 0,
    KEY idx_alerts_state (state, last_seen_at),
    KEY idx_alerts_site_type (site_id, type, state),
    CONSTRAINT fk_alerts_site FOREIGN KEY (site_id) REFERENCES sites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sauvegardes (les fichiers eux-mêmes sont dans storage/backups, hors public)
CREATE TABLE IF NOT EXISTS backups (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    site_id        INT UNSIGNED NOT NULL,
    type           VARCHAR(10) NOT NULL COMMENT 'db ou files',
    kind           VARCHAR(10) NOT NULL DEFAULT 'manual' COMMENT 'daily, weekly, manual',
    status         VARCHAR(10) NOT NULL DEFAULT 'pending' COMMENT 'pending, running, done, failed',
    file_path      VARCHAR(255) NULL COMMENT 'Chemin relatif à storage/backups',
    size_bytes     BIGINT UNSIGNED NULL,
    sha256         CHAR(64) NULL,
    parts          SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    error          VARCHAR(255) NULL,
    remote_status  VARCHAR(10) NULL COMMENT 'Copie externe : null, pending, done, failed',
    started_at     DATETIME NULL,
    finished_at    DATETIME NULL,
    created_at     DATETIME NOT NULL,
    is_demo        TINYINT(1) NOT NULL DEFAULT 0,
    KEY idx_backups_site (site_id, created_at),
    CONSTRAINT fk_backups_site FOREIGN KEY (site_id) REFERENCES sites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Version de PHP en dessous de laquelle on la considère obsolète
INSERT IGNORE INTO settings (name, value, is_secret, updated_at) VALUES
    ('php_min_version', '8.2', 0, NOW()),
    ('demo_enabled', '0', 0, NOW());
