-- =============================================================================
-- Rollback de 2026-12-09_cuentas-destino.sql
-- BD: fayxzvov_pos
--
-- Correr DESPUÉS de regresar el código: el código nuevo escribe
-- payment.bank_account_id. Se pierde a qué cuenta entró cada pago.
-- =============================================================================

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_pos' AND TABLE_NAME = 'payment' AND COLUMN_NAME = 'bank_account_id') = 0, 'DO 0',
              "ALTER TABLE fayxzvov_pos.payment DROP KEY idx_payment_bank_account, DROP COLUMN bank_account_id");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

DROP TABLE IF EXISTS fayxzvov_pos.bank_account;

-- -- Comprobacion: sin filas --

SELECT COLUMN_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = 'fayxzvov_pos' AND TABLE_NAME = 'payment' AND COLUMN_NAME = 'bank_account_id';
