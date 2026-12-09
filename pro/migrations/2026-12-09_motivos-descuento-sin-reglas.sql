-- =============================================================================
-- Ventas › Aplicar descuento: motivos sin tope ni autorización (salvo Cortesía)
-- Fecha:     09/12/2026
-- BD:        la del POS (hoy fayxzvov_pos)
-- Rollback:  2026-12-09_motivos-descuento-sin-reglas-rollback.sql
--
-- Al aplicar un descuento solo se elige el motivo: ya no hay tope por motivo
-- (max_percent = 100) y solo «Cortesía de la Casa» lo autoriza un Dueño o
-- Supervisor. Toca las plantillas de Huubie (company_id NULL); los motivos que
-- una empresa dio de alta en Catálogo se quedan como están.
--
--   code           antes                  después
--   CORTESIA       100 %, autoriza        100 %, autoriza
--   CLIENTE_FREC    20 %                  100 %
--   PROMO           50 %                  100 %
--   EMPLEADO        20 %, autoriza        100 %
--   OTRO           100 %, autoriza        100 %
--
-- Las mismas reglas valen en el cobro de Pedidos (ctrl-cobro.php): también ahí
-- quedan sin tope y sin autorización, salvo Cortesía.
-- Se puede volver a correr.
-- =============================================================================

SET NAMES utf8mb4;

UPDATE discount_reason
SET max_percent            = 100,
    requires_authorization = IF(code = 'CORTESIA', 1, 0)
WHERE company_id IS NULL
  AND code IN ('CORTESIA', 'CLIENTE_FREC', 'PROMO', 'EMPLEADO', 'OTRO');

-- -- Comprobacion --

SELECT id, code, name, max_percent, requires_authorization
FROM discount_reason
WHERE company_id IS NULL
ORDER BY id;
