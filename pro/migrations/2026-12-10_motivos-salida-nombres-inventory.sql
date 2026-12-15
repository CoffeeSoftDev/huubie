-- =============================================================================
-- Inventarios › Salidas: los motivos se llaman como en inventory/
-- Fecha:     10/12/2026
-- BD:        la de Inventarios (hoy fayxzvov_inventarios)
-- Rollback:  2026-12-10_motivos-salida-nombres-inventory-rollback.sql
--
-- Tres motivos tenían otro nombre que en el ERP inventory/ (shrinkage_reason):
--
--   code              antes                    después
--   CONSUMO           Consumo de producción    Consumo interno
--   DANO              Dañado                   Producto dañado
--   SALIDA_POR_VENTA  Venta POS                Salida por venta
--
-- Toca las plantillas (company_id NULL) y las copias de cada empresa, solo si
-- conservan el nombre de fábrica: un nombre que la empresa cambió en Catálogo
-- se queda como está. Se puede volver a correr.
-- =============================================================================

SET NAMES utf8mb4;

UPDATE outflow_reason
SET name = CASE code
        WHEN 'CONSUMO'          THEN 'Consumo interno'
        WHEN 'DANO'             THEN 'Producto dañado'
        WHEN 'SALIDA_POR_VENTA' THEN 'Salida por venta'
    END
WHERE (code = 'CONSUMO'          AND name = 'Consumo de producción')
   OR (code = 'DANO'             AND name = 'Dañado')
   OR (code = 'SALIDA_POR_VENTA' AND name = 'Venta POS');

-- -- Comprobacion --

SELECT id, company_id, code, name
FROM outflow_reason
WHERE code IN ('CONSUMO', 'DANO', 'SALIDA_POR_VENTA')
ORDER BY company_id, sort_order;
