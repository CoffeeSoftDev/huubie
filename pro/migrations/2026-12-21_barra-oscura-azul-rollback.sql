-- =============================================================================
-- Rollback de 2026-12-21_barra-oscura-azul.sql
-- BD:  la del .env de pro (DB_NAME, hoy fayxzvov_app)
-- Barra oscura vuelve al morado #5030A5 con que entró el 01/12/2026.
-- =============================================================================

UPDATE themes
   SET accent = '#5030A5', primary_color = '#5030A5', secondary_color = '#5030A5'
 WHERE code = 'contrast';
