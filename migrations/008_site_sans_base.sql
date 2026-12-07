-- ============================================================================
-- 008 — Sites sans base de données (React, site statique…)
-- ============================================================================

-- 1 = le site a une base de données ; 0 = site sans base : pas de sauvegarde de base,
-- pas d'avertissement « base non détectée » dans la section Agent.
ALTER TABLE sites ADD COLUMN has_db TINYINT(1) NOT NULL DEFAULT 1 AFTER backup_scope;

-- Les sites déjà réglés sur « Fichiers seuls » sont considérés comme sans base.
UPDATE sites SET has_db = 0 WHERE backup_scope = 'files';
