-- =============================================================================
-- Rollback de 2026-12-19_tarjeta-soporte.sql
-- Fecha:     19/12/2026
-- BD:        la del .env de pro (DB_NAME, hoy fayxzvov_app)
--
-- Quita la tarjeta del catalogo; su lugar en cada inicio personalizado se va
-- con ella (user_home_widgets tiene ON DELETE CASCADE). Antes de correrlo,
-- regresa app/home a la version anterior (la tarjeta fija en la columna
-- lateral): si no, «Soporte Huubie» deja de salir en todos los inicios.
-- =============================================================================

DELETE FROM home_widgets WHERE code = 'soporte';
