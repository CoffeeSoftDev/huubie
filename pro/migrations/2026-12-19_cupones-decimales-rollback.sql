-- =============================================================================
-- Rollback de 2026-12-19_cupones-decimales.sql
-- OJO: redondea a entero los valores con decimales que se hayan capturado.
-- =============================================================================

ALTER TABLE coupons MODIFY discount_value DECIMAL(11,0) NULL DEFAULT NULL;
