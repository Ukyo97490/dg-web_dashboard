-- ============================================================================
-- 006 — Sauvegardes : exécution par étapes, lots, rétention
-- ============================================================================

-- Une sauvegarde « base + fichiers » = un lot (batch) de deux lignes, une par type.
-- Chaque ligne avance par étapes (curseur) pour rester sous le temps d'exécution du mutualisé.
ALTER TABLE backups
    ADD COLUMN batch       VARCHAR(32) NULL AFTER site_id,
    ADD COLUMN mode        VARCHAR(12) NULL COMMENT 'mysqldump ou php (base), zip (fichiers)' AFTER kind,
    ADD COLUMN cursor_data TEXT NULL COMMENT 'Curseur de reprise (JSON)' AFTER parts,
    ADD COLUMN parts_info  TEXT NULL COMMENT 'Liste des fichiers produits (JSON)' AFTER cursor_data,
    ADD COLUMN attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER parts_info,
    ADD COLUMN updated_at  DATETIME NULL AFTER finished_at,
    ADD KEY idx_backups_status (status, created_at),
    ADD KEY idx_backups_batch (batch);

ALTER TABLE sites
    ADD COLUMN last_backup_status VARCHAR(10) NULL COMMENT 'ok ou failed' AFTER last_backup_at,
    ADD COLUMN last_backup_error  VARCHAR(255) NULL AFTER last_backup_status;

-- Rétention (nombre de sauvegardes conservées par site) et taille des parties d'archive
INSERT IGNORE INTO settings (name, value, is_secret, updated_at) VALUES
    ('retention_daily', '7', 0, NOW()),
    ('retention_weekly', '4', 0, NOW()),
    ('retention_manual', '3', 0, NOW()),
    ('backup_part_mb', '50', 0, NOW());
