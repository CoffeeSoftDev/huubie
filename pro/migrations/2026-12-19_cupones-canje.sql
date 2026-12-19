-- =============================================================================
-- Cupones de Huubie: el canje
-- Fecha:     19/12/2026
-- BD:        la del .env de pro (DB_NAME, hoy fayxzvov_app)
-- Rollback:  2026-12-19_cupones-canje-rollback.sql
--
-- subscriptions.coupon_id   el cupón que se descuenta en el SIGUIENTE cobro de
--                           Stripe de esa suscripción (solo el primero). NULL =
--                           ninguno. Lo pone el developer (Facturación ›
--                           Suscripciones) o el dueño (Configuración › Plan y
--                           pagos). Al confirmarse el pago vuelve a NULL: el
--                           historial queda en coupon_redemptions.
--
-- coupon_redemptions        un canje por cupón y suscripción (llave única): el
--                           pago llega dos veces (regreso del navegador y
--                           webhook) y se cuenta una. coupons.times_redeemed
--                           se recalcula contando esta tabla.
--
-- Se puede volver a correr. Correr ANTES de subir el código.
-- =============================================================================

SET NAMES utf8mb4;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'subscriptions' AND COLUMN_NAME = 'coupon_id');
SET @sql := IF(@col = 0,
    'ALTER TABLE subscriptions ADD COLUMN coupon_id INT(11) NULL DEFAULT NULL AFTER plan_id, ADD KEY idx_subscriptions_coupon (coupon_id)',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'coupon_redemptions' AND INDEX_NAME = 'uq_coupon_redemption');
SET @sql := IF(@idx = 0,
    'ALTER TABLE coupon_redemptions ADD UNIQUE KEY uq_coupon_redemption (coupon_id, subscription_id)',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
