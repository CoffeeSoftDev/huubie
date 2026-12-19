-- =============================================================================
-- Rollback de 2026-12-18_inicio-reportes.sql
-- Fecha:     18/12/2026
-- BD:        la del .env de pro (DB_NAME, hoy fayxzvov_app)
--
-- Quita la tarjeta del catalogo; el ON DELETE CASCADE la quita de los inicios
-- personalizados.
-- =============================================================================

DELETE FROM home_widgets WHERE code = 'reportes';
