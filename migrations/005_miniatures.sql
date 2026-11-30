-- ============================================================================
-- 005 — Miniatures des sites (captures d'écran stockées dans storage/thumbs)
-- ============================================================================

ALTER TABLE sites
    ADD COLUMN thumb_at          DATETIME NULL COMMENT 'Date de la miniature actuelle' AFTER server_info,
    ADD COLUMN thumb_attempt_at  DATETIME NULL COMMENT 'Dernière tentative de capture' AFTER thumb_at,
    ADD COLUMN thumb_error       VARCHAR(190) NULL AFTER thumb_attempt_at;

INSERT IGNORE INTO settings (name, value, is_secret, updated_at) VALUES
    ('thumbnails_enabled', '1', 0, NOW());
