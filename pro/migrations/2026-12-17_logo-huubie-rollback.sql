-- =============================================================================
-- Rollback de 2026-12-17_logo-huubie.sql
-- BD: la del .env de pro (DB_NAME, hoy fayxzvov_app)
--
-- Correr DESPUÉS de regresar el código. Los archivos cargados quedan en
-- pro/uploads/brand/: se pueden borrar a mano.
-- =============================================================================

SET NAMES utf8mb4;

DROP TABLE IF EXISTS app_logo_section;
DROP TABLE IF EXISTS app_logo;

-- -- Comprobacion: sin filas --

SHOW TABLES LIKE 'app_logo%';
