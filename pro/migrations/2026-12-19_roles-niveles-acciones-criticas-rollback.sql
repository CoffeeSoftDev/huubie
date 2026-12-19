-- =============================================================================
-- Rollback de 2026-12-19_roles-niveles-acciones-criticas.sql
-- BD: la del .env de pro (DB_NAME, hoy fayxzvov_app)
--
-- Tira lo que agregó: las 4 tablas (con los niveles, las acciones, las reglas
-- y la contraseña de seguridad de cada empresa) y las 3 columnas de roles.
-- Los roles y sus permisos no se tocan.
--
-- Se puede correr antes o después de regresar el código: el código nuevo
-- trabaja sin roles.level_id y el viejo no lo usa.
-- =============================================================================

SET NAMES utf8mb4;

DROP TABLE IF EXISTS company_security;
DROP TABLE IF EXISTS critical_action_rules;
DROP TABLE IF EXISTS critical_actions;
DROP TABLE IF EXISTS role_levels;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'roles' AND COLUMN_NAME = 'peer_id');
SET @sql := IF(@has = 1, 'ALTER TABLE roles DROP COLUMN peer_id', 'SELECT ''roles.peer_id no existe'' AS aviso');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'roles' AND COLUMN_NAME = 'parent_id');
SET @sql := IF(@has = 1, 'ALTER TABLE roles DROP COLUMN parent_id', 'SELECT ''roles.parent_id no existe'' AS aviso');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'roles' AND COLUMN_NAME = 'level_id');
SET @sql := IF(@has = 1, 'ALTER TABLE roles DROP COLUMN level_id', 'SELECT ''roles.level_id no existe'' AS aviso');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- -- Comprobacion: 0 y 0 --

SELECT COUNT(*) AS columnas_nuevas
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'roles' AND COLUMN_NAME IN ('level_id', 'parent_id', 'peer_id');

SELECT COUNT(*) AS tablas_nuevas
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('role_levels', 'critical_actions', 'critical_action_rules', 'company_security');
