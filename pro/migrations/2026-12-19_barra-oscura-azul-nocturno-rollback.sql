-- =============================================================================
-- Rollback de 2026-12-19_barra-oscura-azul-nocturno.sql
-- BD:  la del .env de pro (DB_NAME, hoy fayxzvov_app)
-- La barra de «Barra oscura» vuelve al #141D2B con que entró el 01/12/2026.
-- =============================================================================

UPDATE themes SET color = '#141D2B' WHERE code = 'contrast';
