-- =============================================================================
-- Rollback: Nota del cliente (details)
-- Fecha:     08/12/2026
-- BD:        fayxzvov_pos
-- Deshace:   2026-12-08_cliente-details.sql
--
-- Quita customer.details (se pierden las notas, incluida «Vino de Pulpos»,
-- que es lo que identifica a los clientes importados de Pulpos).
-- Se puede volver a correr: la columna se quita solo si existe.
-- =============================================================================

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_pos' AND TABLE_NAME = 'customer' AND COLUMN_NAME = 'details') = 0, 'DO 0',
              'ALTER TABLE fayxzvov_pos.customer DROP COLUMN details');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
