-- =============================================================================
-- Inventarios › Salidas: Merma es el primer motivo de la lista
-- Fecha:     22/12/2026
-- BD:        la de Inventarios (hoy fayxzvov_inventarios)
-- Rollback:  2026-12-22_merma-primer-motivo-rollback.sql
--
-- «Nueva Salida» abría siempre en Merma porque estaba escrito en salidas.js.
-- Ahora abre en el primero de Catálogo de insumos › Motivos de salida, que se
-- acomoda arrastrando. Esto pone a Merma en ese lugar para que siga abriendo
-- igual hasta que la empresa lo cambie.
--
-- Toca la plantilla (company_id NULL) y las copias de cada empresa, solo donde
-- Merma sigue en su lugar de fábrica (4). Correr ANTES de subir el código.
-- =============================================================================

SET NAMES utf8mb4;

UPDATE outflow_reason
SET sort_order = 0
WHERE code = 'MERMA' AND sort_order = 4;

-- -- Comprobacion --

SELECT company_id, sort_order, code, name
FROM outflow_reason
WHERE active = 1
ORDER BY company_id, sort_order;
