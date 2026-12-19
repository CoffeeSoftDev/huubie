-- =============================================================================
-- Developer › Facturación › Cupones: el valor del descuento con decimales
-- Fecha:     19/12/2026
-- BD:        la del .env de pro (DB_NAME, hoy fayxzvov_app)
-- Rollback:  2026-12-19_cupones-decimales-rollback.sql
--
-- discount_value era DECIMAL(11,0): un 12.5% se guardaba como 12 y un monto
-- fijo de $99.90 como $100. Pasa a DECIMAL(10,2). Los valores que ya hay no
-- cambian (son enteros). Se puede volver a correr.
-- =============================================================================

ALTER TABLE coupons MODIFY discount_value DECIMAL(10,2) NULL DEFAULT NULL;
