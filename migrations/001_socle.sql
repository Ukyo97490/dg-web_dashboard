-- ============================================================================
-- 001 — Socle : utilisateurs, 2FA, tentatives de connexion, réglages, audit
-- ============================================================================

-- Comptes administrateurs (un seul au départ, d'autres possibles plus tard)
CREATE TABLE IF NOT EXISTS users (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email           VARCHAR(190) NOT NULL,
    name            VARCHAR(120) NOT NULL DEFAULT '',
    password_hash   VARCHAR(255) NOT NULL,
    role            VARCHAR(20)  NOT NULL DEFAULT 'admin',
    totp_secret     TEXT NULL COMMENT 'Secret TOTP chiffré (Crypto)',
    totp_enabled    TINYINT(1)   NOT NULL DEFAULT 0,
    totp_last_step  BIGINT NULL COMMENT 'Dernier pas TOTP accepté (anti-rejeu)',
    is_active       TINYINT(1)   NOT NULL DEFAULT 1,
    last_login_at   DATETIME NULL,
    last_login_ip   VARCHAR(45) NULL,
    created_at      DATETIME NOT NULL,
    updated_at      DATETIME NULL,
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Codes de secours 2FA (hashés, usage unique)
CREATE TABLE IF NOT EXISTS user_backup_codes (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    code_hash   VARCHAR(255) NOT NULL,
    used_at     DATETIME NULL,
    created_at  DATETIME NOT NULL,
    KEY idx_backup_codes_user (user_id),
    CONSTRAINT fk_backup_codes_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tentatives de connexion (limitation après 5 échecs)
CREATE TABLE IF NOT EXISTS login_attempts (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    ip            VARCHAR(45)  NOT NULL,
    email         VARCHAR(190) NOT NULL DEFAULT '',
    stage         VARCHAR(16)  NOT NULL DEFAULT 'password' COMMENT 'password ou 2fa',
    success       TINYINT(1)   NOT NULL DEFAULT 0,
    attempted_at  DATETIME NOT NULL,
    KEY idx_attempts_ip (ip, attempted_at),
    KEY idx_attempts_email (email, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Réglages modifiables depuis l'interface (valeurs sensibles chiffrées)
CREATE TABLE IF NOT EXISTS settings (
    name        VARCHAR(64) NOT NULL PRIMARY KEY,
    value       TEXT NULL,
    is_secret   TINYINT(1) NOT NULL DEFAULT 0,
    updated_at  DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Journal d'audit (qui a fait quoi, quand)
CREATE TABLE IF NOT EXISTS audit_log (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NULL,
    site_id     INT UNSIGNED NULL,
    action      VARCHAR(64) NOT NULL,
    details     TEXT NULL COMMENT 'JSON',
    ip          VARCHAR(45) NULL,
    created_at  DATETIME NOT NULL,
    KEY idx_audit_created (created_at),
    KEY idx_audit_site (site_id, created_at),
    KEY idx_audit_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Réglages par défaut
INSERT IGNORE INTO settings (name, value, is_secret, updated_at) VALUES
    ('ip_whitelist_enabled', '0', 0, NOW()),
    ('ip_whitelist', '', 0, NOW()),
    ('retention_days', '90', 0, NOW());
