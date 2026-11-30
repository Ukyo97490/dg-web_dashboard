-- ============================================================================
-- 007 — Contrôle d'intégrité des fichiers, mode maintenance
-- ============================================================================

-- Un relevé d'intégrité par contrôle. Le relevé complet des empreintes est stocké
-- compressé dans storage/integrity/site-{id}.json.gz ; ici on garde le résumé et les différences.
CREATE TABLE IF NOT EXISTS integrity_runs (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    site_id      INT UNSIGNED NOT NULL,
    files_count  INT UNSIGNED NOT NULL DEFAULT 0,
    added        INT UNSIGNED NOT NULL DEFAULT 0,
    modified     INT UNSIGNED NOT NULL DEFAULT 0,
    removed      INT UNSIGNED NOT NULL DEFAULT 0,
    truncated    TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Relevé incomplet (temps dépassé côté agent)',
    is_baseline  TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Premier relevé : référence, sans comparaison',
    details      MEDIUMTEXT NULL COMMENT 'JSON : listes des fichiers ajoutés / modifiés / supprimés',
    accepted_at  DATETIME NULL COMMENT 'Changements validés par l administrateur',
    accepted_by  INT UNSIGNED NULL,
    error        VARCHAR(255) NULL,
    created_at   DATETIME NOT NULL,
    KEY idx_integrity_site (site_id, created_at),
    CONSTRAINT fk_integrity_site FOREIGN KEY (site_id) REFERENCES sites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE sites
    ADD COLUMN integrity_checked_at DATETIME NULL AFTER thumb_error,
    ADD COLUMN integrity_status     VARCHAR(10) NULL COMMENT 'ok, changed, error' AFTER integrity_checked_at,
    ADD COLUMN integrity_changes    INT UNSIGNED NOT NULL DEFAULT 0 AFTER integrity_status,
    ADD COLUMN maintenance_on       TINYINT(1) NOT NULL DEFAULT 0 AFTER integrity_changes,
    ADD COLUMN maintenance_since    DATETIME NULL AFTER maintenance_on;
