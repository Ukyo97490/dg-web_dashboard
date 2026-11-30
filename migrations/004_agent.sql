-- ============================================================================
-- 004 — Agent : suivi des échanges avec l'agent et dernières infos serveur remontées
-- ============================================================================

ALTER TABLE sites
    ADD COLUMN agent_last_ok_at  DATETIME NULL COMMENT 'Dernier échange réussi avec l agent' AFTER agent_version,
    ADD COLUMN agent_checked_at  DATETIME NULL COMMENT 'Dernière tentative' AFTER agent_last_ok_at,
    ADD COLUMN agent_error       VARCHAR(255) NULL AFTER agent_checked_at,
    ADD COLUMN server_info       MEDIUMTEXT NULL COMMENT 'JSON de la dernière action status' AFTER agent_error;

-- IP autorisée à voir les sites en maintenance (pré-remplie dans les agents générés)
INSERT IGNORE INTO settings (name, value, is_secret, updated_at) VALUES
    ('admin_ip', '', 0, NOW());
