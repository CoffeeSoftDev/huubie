-- =============================================================================
-- Rollback de 2026-11-28_promociones.sql
-- Quita sale.promotion_id, detail_sale.promotion_id y las 4 tablas de
-- promociones. Las promociones dadas de alta se pierden. Las ventas ya
-- cobradas conservan su descuento (discount_amount): solo pierden el dato de
-- que promo lo hizo.
-- IMPORTANTE: bajar ANTES el codigo que las lee (Catalogo › Promociones,
-- ctrl-ventas, mdl-promociones, ctrl-historial y el Corte Z).
-- =============================================================================

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_pos' AND TABLE_NAME = 'sale' AND COLUMN_NAME = 'promotion_id') = 0, 'DO 0',
              'ALTER TABLE fayxzvov_pos.sale DROP FOREIGN KEY sale_promotion_fk, DROP KEY promotion_id, DROP COLUMN promotion_id');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_pos' AND TABLE_NAME = 'detail_sale' AND COLUMN_NAME = 'promotion_id') = 0, 'DO 0',
              'ALTER TABLE fayxzvov_pos.detail_sale DROP FOREIGN KEY detail_sale_promotion_fk, DROP KEY promotion_id, DROP COLUMN promotion_id');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

DROP TABLE IF EXISTS fayxzvov_pos.promotion_branch;
DROP TABLE IF EXISTS fayxzvov_pos.promotion_category;
DROP TABLE IF EXISTS fayxzvov_pos.promotion_product;
DROP TABLE IF EXISTS fayxzvov_pos.promotion;
