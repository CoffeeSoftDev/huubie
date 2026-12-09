-- =============================================================================
-- Cuentas bancarias › formas de pago de cada cuenta y cuentas por sucursal
-- Fecha:     09/12/2026
-- BD:        fayxzvov_pos
-- Rollback:  2026-12-09_cuentas-formas-pago-rollback.sql
-- Requiere:  2026-12-09_cuentas-destino.sql (tabla bank_account)
--
-- 1) Una cuenta pertenece a varias formas de pago: BBVA 7789 puede recibir
--    Tarjeta de crédito y Tarjeta de débito, pero no Transferencia. Al cobrar,
--    cada forma ofrece solo sus cuentas.
--      bank_account_method   (bank_account_id, payment_method_id), sin repetir.
--                            Solo formas de kind 'tarjeta' o 'transferencia'
--                            (lo valida el código: trait BankAccounts).
-- 2) Una cuenta es de toda la empresa o de una sola sucursal.
--      bank_account.branch_id   NULL = toda la empresa (todas sus sucursales);
--                               con valor = solo esa sucursal.
--
-- Las cuentas que ya existen quedan de toda la empresa (como hasta hoy) y sin
-- formas de pago: no salen al cobrar hasta que se editen en Catálogo ›
-- Cuentas bancarias.
-- Se puede volver a correr.
-- IMPORTANTE: correr ANTES de subir el código. Sin la tabla y la columna, ni
-- el cobro ni Catálogo › Cuentas bancarias abren.
-- =============================================================================

CREATE TABLE IF NOT EXISTS fayxzvov_pos.bank_account_method (
    id                 INT NOT NULL AUTO_INCREMENT,
    bank_account_id    INT NOT NULL,
    payment_method_id  INT NOT NULL,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_bank_account_method (bank_account_id, payment_method_id),
    KEY idx_bank_account_method_method (payment_method_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_pos' AND TABLE_NAME = 'bank_account' AND COLUMN_NAME = 'branch_id') > 0, 'DO 0',
              "ALTER TABLE fayxzvov_pos.bank_account
                   ADD COLUMN branch_id INT NULL DEFAULT NULL COMMENT 'NULL = toda la empresa; con valor = solo esa sucursal' AFTER company_id,
                   ADD KEY idx_bank_account_branch (branch_id)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- -- Comprobacion --

SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = 'fayxzvov_pos' AND TABLE_NAME = 'bank_account' AND COLUMN_NAME = 'branch_id';

SELECT COUNT(*) AS bank_account_method_rows FROM fayxzvov_pos.bank_account_method;
