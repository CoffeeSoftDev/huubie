-- =============================================================================
-- Rollback de 2026-12-19_cupones-canje.sql
-- Se pierden los cupones pendientes de aplicar en cada suscripción; los canjes
-- ya registrados (coupon_redemptions) se quedan.
-- =============================================================================

ALTER TABLE coupon_redemptions DROP INDEX uq_coupon_redemption;
ALTER TABLE subscriptions DROP KEY idx_subscriptions_coupon, DROP COLUMN coupon_id;
