-- =============================================================================
-- Rollback: Productos de la empresa (compartidos) y productos de la sucursal
-- Fecha:     08/12/2026
-- BD:        fayxzvov_pos (lee fayxzvov_app.branches)
-- Deshace:   2026-12-08_productos-de-empresa.sql
--
-- Todo producto o servicio de la empresa (branch_id NULL) regresa a la Matriz
-- (primera sucursal activa), donde la regla vieja lo comparte con todas.
-- Tambien los que se dieron de alta como «Todas las sucursales» despues de la
-- migra: con el codigo viejo eso es lo mismo. updated_at no cambia.
-- Bajar el codigo ANTES o junto con este rollback.
-- Se puede volver a correr.
-- =============================================================================

UPDATE fayxzvov_pos.product p
INNER JOIN (
    SELECT company_id, MIN(id) AS main_id
    FROM fayxzvov_app.branches
    WHERE IFNULL(is_active, 1) = 1
    GROUP BY company_id
) m ON m.company_id = p.company_id
SET p.branch_id  = m.main_id,
    p.updated_at = p.updated_at
WHERE p.branch_id IS NULL
    AND IFNULL(p.is_custom, 0) = 0
    AND p.kind IN ('product', 'service');
