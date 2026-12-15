-- =============================================================================
-- Rollback de 2026-12-10_motivos-salida-nombres-inventory.sql
-- BD: la de Inventarios (hoy fayxzvov_inventarios)
--
-- Regresa los nombres de antes, solo donde sigue el nombre de inventory.
-- =============================================================================

SET NAMES utf8mb4;

UPDATE outflow_reason
SET name = CASE code
        WHEN 'CONSUMO'          THEN 'Consumo de producción'
        WHEN 'DANO'             THEN 'Dañado'
        WHEN 'SALIDA_POR_VENTA' THEN 'Venta POS'
    END
WHERE (code = 'CONSUMO'          AND name = 'Consumo interno')
   OR (code = 'DANO'             AND name = 'Producto dañado')
   OR (code = 'SALIDA_POR_VENTA' AND name = 'Salida por venta');

-- -- Comprobacion --

SELECT id, company_id, code, name
FROM outflow_reason
WHERE code IN ('CONSUMO', 'DANO', 'SALIDA_POR_VENTA')
ORDER BY company_id, sort_order;
