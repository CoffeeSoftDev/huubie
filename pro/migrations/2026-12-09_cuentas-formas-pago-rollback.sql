-- =============================================================================
-- Rollback de 2026-12-09_cuentas-formas-pago.sql
-- BD: fayxzvov_pos
--
-- Correr DESPUÉS de regresar el código: el código nuevo lee y escribe
-- bank_account_method y bank_account.branch_id. Se pierde a qué formas de
-- pago pertenece cada cuenta y cuáles eran de una sola sucursal (quedan de
-- toda la empresa).
-- =============================================================================

DROP TABLE IF EXISTS fayxzvov_pos.bank_account_method;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_pos' AND TABLE_NAME = 'bank_account' AND COLUMN_NAME = 'branch_id') = 0, 'DO 0',
              "ALTER TABLE fayxzvov_pos.bank_account DROP KEY idx_bank_account_branch, DROP COLUMN branch_id");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- -- Comprobacion: sin filas --

SELECT TABLE_NAME
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = 'fayxzvov_pos' AND TABLE_NAME = 'bank_account_method';

SELECT COLUMN_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = 'fayxzvov_pos' AND TABLE_NAME = 'bank_account' AND COLUMN_NAME = 'branch_id';
