-- =============================================================================
-- Rollback de 2026-12-09_motivos-descuento-sin-reglas.sql
-- BD: la del POS (hoy fayxzvov_pos)
--
-- Regresa el tope y la autorización que traían las plantillas de Huubie.
-- =============================================================================

SET NAMES utf8mb4;

UPDATE discount_reason
SET max_percent = CASE code
        WHEN 'CORTESIA'     THEN 100
        WHEN 'CLIENTE_FREC' THEN 20
        WHEN 'PROMO'        THEN 50
        WHEN 'EMPLEADO'     THEN 20
        WHEN 'OTRO'         THEN 100
    END,
    requires_authorization = IF(code IN ('CORTESIA', 'EMPLEADO', 'OTRO'), 1, 0)
WHERE company_id IS NULL
  AND code IN ('CORTESIA', 'CLIENTE_FREC', 'PROMO', 'EMPLEADO', 'OTRO');

-- -- Comprobacion --

SELECT id, code, name, max_percent, requires_authorization
FROM discount_reason
WHERE company_id IS NULL
ORDER BY id;
