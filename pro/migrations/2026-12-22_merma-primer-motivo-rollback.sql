-- =============================================================================
-- Rollback de 2026-12-22_merma-primer-motivo.sql
-- Fecha:     22/12/2026
-- BD:        la de Inventarios (hoy fayxzvov_inventarios)
--
-- Regresa a Merma a su lugar de fábrica (4), solo donde nadie la ha movido.
-- =============================================================================

SET NAMES utf8mb4;

UPDATE outflow_reason
SET sort_order = 4
WHERE code = 'MERMA' AND sort_order = 0;
