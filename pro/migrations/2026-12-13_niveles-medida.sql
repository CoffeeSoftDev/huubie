-- =============================================================================
-- Lealtad › Niveles: con qué sube de nivel una tarjeta (compras, visitas o lo
-- que gasta)
-- Fecha:     13/12/2026
-- BD:        fayxzvov_crm
-- Requiere:  2026-12-12_niveles-vip.sql (card_level)
-- Rollback:  2026-12-13_niveles-medida-rollback.sql
--
-- Antes:   toda escalera subía por número de compras (card_level.min_sales).
-- Despues: cada tarjeta con niveles elige su medida:
--   card_type.level_metric  sales  = compras (cada venta cuenta una)
--                           visits = visitas (un día con compra cuenta una,
--                                    aunque compre varias veces ese día)
--                           spend  = lo que gasta (pesos de sus compras)
--   card_level.min_sales    sigue siendo la meta de cada nivel, en la medida
--                           de su tarjeta: compras, visitas o pesos.
--
-- Datos: las tarjetas que ya existen quedan en «sales» (igual que hoy).
-- Se puede volver a correr. IMPORTANTE: correr ANTES de subir el codigo.
-- =============================================================================

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_crm' AND TABLE_NAME = 'card_type' AND COLUMN_NAME = 'level_metric') > 0, 'DO 0',
              "ALTER TABLE fayxzvov_crm.card_type ADD COLUMN level_metric VARCHAR(10) NOT NULL DEFAULT 'sales' COMMENT 'sales | visits | spend: con qué sube de nivel' AFTER orientation");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Revisión.
SELECT COLUMN_NAME, COLUMN_TYPE, COLUMN_DEFAULT, COLUMN_COMMENT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = 'fayxzvov_crm' AND TABLE_NAME = 'card_type' AND COLUMN_NAME = 'level_metric';

SELECT level_metric, COUNT(*) AS tarjetas FROM fayxzvov_crm.card_type GROUP BY level_metric;
