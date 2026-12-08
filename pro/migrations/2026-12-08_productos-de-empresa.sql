-- =============================================================================
-- Productos de la empresa (compartidos) y productos de la sucursal
-- Fecha:     08/12/2026
-- BD:        fayxzvov_pos (lee fayxzvov_app.branches)
-- Rollback:  2026-12-08_productos-de-empresa-rollback.sql
--
-- Antes:  la Matriz (primera sucursal activa de la empresa) compartia TODOS
--         sus productos: las demas sucursales los vendian, pero solo la
--         Matriz los editaba. No habia forma de tener uno solo de la Matriz.
-- Despues product.branch_id NULL  = producto de la EMPRESA: lo ven, editan y
--                                   dan de baja todas las sucursales.
--         product.branch_id = X    = solo de la sucursal X.
--         (Siempre con company_id e is_custom = 0. Los pasteles
--         personalizados de Pedidos ya traian branch_id NULL con
--         is_custom = 1: no se tocan y siguen fuera del catalogo.)
--
-- Que hace: los productos y servicios de la Matriz pasan a ser de la empresa,
-- para que las sucursales sigan viendo lo mismo que hoy. Paquetes (bundle) e
-- insumos (supply) se quedan como estan. updated_at no cambia.
--
-- Se puede volver a correr: una empresa que ya tiene productos de la empresa
-- se salta (asi no se comparte lo que despues se marque «Solo esta sucursal»
-- en la Matriz).
-- IMPORTANTE: correr JUNTO con el codigo (Catalogo, Pedidos, Ventas, Tienda,
-- Kiosco, WhatsApp e Inventarios). Con el codigo viejo los productos de la
-- empresa no se ven; con el nuevo sin la migra, las sucursales que no son la
-- Matriz se quedan sin los de la Matriz.
-- =============================================================================

UPDATE fayxzvov_pos.product p
INNER JOIN (
    SELECT company_id, MIN(id) AS main_id
    FROM fayxzvov_app.branches
    WHERE IFNULL(is_active, 1) = 1
    GROUP BY company_id
) m ON m.company_id = p.company_id
LEFT JOIN (
    SELECT company_id
    FROM fayxzvov_pos.product
    WHERE branch_id IS NULL
        AND IFNULL(is_custom, 0) = 0
        AND kind IN ('product', 'service')
    GROUP BY company_id
) done ON done.company_id = p.company_id
SET p.branch_id  = NULL,
    p.updated_at = p.updated_at
WHERE done.company_id IS NULL
    AND p.branch_id = m.main_id
    AND IFNULL(p.is_custom, 0) = 0
    AND p.kind IN ('product', 'service');
