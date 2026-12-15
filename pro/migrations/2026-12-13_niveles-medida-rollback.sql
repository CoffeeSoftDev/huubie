-- =============================================================================
-- Rollback de 2026-12-13_niveles-medida.sql
-- BD: fayxzvov_crm
--
-- Quita card_type.level_metric: todas las escaleras vuelven a subir por
-- compras. OJO: una escalera que subía por lo que gasta conserva sus metas en
-- pesos (min_sales) y se leerían como compras: revísalas antes.
-- Correr DESPUES de regresar el codigo anterior.
-- =============================================================================

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_crm' AND TABLE_NAME = 'card_type' AND COLUMN_NAME = 'level_metric') = 0, 'DO 0',
              'ALTER TABLE fayxzvov_crm.card_type DROP COLUMN level_metric');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
