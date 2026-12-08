-- =============================================================================
-- Nota del cliente (details)
-- Fecha:     08/12/2026
-- BD:        fayxzvov_pos
-- Requiere:  nada
-- Rollback:  2026-12-08_cliente-details-rollback.sql
--
-- Antes:  customer no guardaba de donde vino el cliente.
-- Despues customer.details  texto libre; NULL = sin nota.
--         Primer uso (usuario, 08/12/2026): los clientes importados de Pulpos
--         llevan «Vino de Pulpos» para identificarlos.
--
-- No toca ningun dato: los clientes que ya existen quedan en NULL.
-- Ningun codigo la lee todavia: puede ir a prod antes o despues del codigo.
-- Se puede volver a correr: la columna se agrega solo si falta.
-- =============================================================================

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_pos' AND TABLE_NAME = 'customer' AND COLUMN_NAME = 'details') > 0, 'DO 0',
              "ALTER TABLE fayxzvov_pos.customer ADD COLUMN details VARCHAR(255) NULL DEFAULT NULL COMMENT 'nota del cliente, p. ej. de donde vino (Vino de Pulpos)' AFTER email");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
