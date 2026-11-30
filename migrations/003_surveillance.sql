-- ============================================================================
-- 003 — Surveillance automatique : dates des contrôles quotidiens, réglages e-mail
-- ============================================================================

ALTER TABLE sites
    ADD COLUMN ssl_checked_at    DATETIME NULL AFTER ssl_expires_at,
    ADD COLUMN domain_checked_at DATETIME NULL AFTER domain_expires_at,
    ADD COLUMN ssl_issuer        VARCHAR(120) NULL AFTER ssl_checked_at,
    ADD COLUMN domain_error      VARCHAR(190) NULL AFTER domain_checked_at;

-- Réglages des alertes e-mail (le mot de passe SMTP se saisit dans les Réglages, il est stocké chiffré)
INSERT IGNORE INTO settings (name, value, is_secret, updated_at) VALUES
    ('smtp_host', 'mail.dg-web.re', 0, NOW()),
    ('smtp_port', '465', 0, NOW()),
    ('smtp_encryption', 'ssl', 0, NOW()),
    ('smtp_user', 'contact@dg-web.re', 0, NOW()),
    ('mail_from', 'contact@dg-web.re', 0, NOW()),
    ('mail_from_name', 'DG-Web Manager', 0, NOW()),
    ('alert_email', 'contact@dg-web.re', 0, NOW()),
    ('alerts_email_enabled', '1', 0, NOW());
