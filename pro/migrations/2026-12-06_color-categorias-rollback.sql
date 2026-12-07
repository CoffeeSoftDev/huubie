-- =============================================================================
-- Rollback: Color del icono de las categorias de producto
-- Fecha:     06/12/2026
-- BD:        fayxzvov_pos
-- Deshace:   2026-12-06_color-categorias.sql
--
-- Quita category.color (se pierden los colores elegidos).
-- Bajar ANTES el codigo que lo lee, o la pestana Categorias falla.
-- Se puede volver a correr: la columna se quita solo si existe.
-- =============================================================================

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_pos' AND TABLE_NAME = 'category' AND COLUMN_NAME = 'color') = 0, 'DO 0',
              'ALTER TABLE fayxzvov_pos.category DROP COLUMN color');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
