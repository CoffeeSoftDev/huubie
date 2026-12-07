-- =============================================================================
-- Rollback de 2026-12-04_inventario-ajustes-almacen-entrada.sql
-- Fecha:  04/12/2026
-- BD:     fayxzvov_inventarios
--
-- Borra los ajustes por empresa: «Nueva entrada» vuelve a pedir el Almacén.
-- Correr DESPUÉS de regresar el código.
-- =============================================================================

SET NAMES utf8mb4;

DROP TABLE IF EXISTS fayxzvov_inventarios.inventory_setting;
