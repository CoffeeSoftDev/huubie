-- =============================================================================
-- Color del icono de las categorias de producto
-- Fecha:     06/12/2026
-- BD:        fayxzvov_pos
-- Requiere:  2026-11-28_icono-categorias.sql (la columna icon)
-- Rollback:  2026-12-06_color-categorias-rollback.sql
--
-- Antes:  el icono elegido de la categoria se pintaba siempre con el color
--         de la marca (morado en el tema Huubie). No habia forma de cambiarlo.
-- Despues category.color  hex #RRGGBB del distintivo
--         NULL = gris (sin color), aunque tenga icono elegido.
--
-- No se llena ninguna fila: todas arrancan en NULL (gris) hasta que alguien
-- elija un color en Catalogo de venta › Categorias.
--
-- Se puede volver a correr: la columna se agrega solo si falta.
-- IMPORTANTE: correr ANTES de subir el codigo; sin la columna falla la
-- pestana Categorias al listar y al guardar.
-- =============================================================================

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_pos' AND TABLE_NAME = 'category' AND COLUMN_NAME = 'color') > 0, 'DO 0',
              "ALTER TABLE fayxzvov_pos.category ADD COLUMN color CHAR(7) NULL DEFAULT NULL COMMENT 'hex #RRGGBB; NULL = gris' AFTER icon");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
