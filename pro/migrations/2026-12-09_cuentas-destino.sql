-- =============================================================================
-- Ventas › Cobrar venta: ¿a dónde entra el dinero?
-- Fecha:     09/12/2026
-- BD:        fayxzvov_pos
-- Rollback:  2026-12-09_cuentas-destino-rollback.sql
-- Maqueta:   D:\desktop\server\index.html
--
-- Lo cobrado con tarjeta o transferencia entra a una cuenta bancaria de la
-- empresa; el efectivo entra a la caja del turno. Al cobrar una venta se elige
-- la cuenta de cada pago con tarjeta o transferencia (las formas de kind
-- 'tarjeta' o 'transferencia'), y desde ahí mismo se da de alta una nueva.
--
--   bank_account               cuentas de la empresa (todas sus sucursales):
--                                bank   clave del banco (ctrl-ventas.php › BANKS)
--                                last4  los últimos 4 dígitos
--                                alias  opcional, p. ej. «Terminal MP»
--   payment.bank_account_id    la cuenta a donde entró ese pago; NULL = efectivo,
--                              monedero o pagos de antes.
--
-- No toca ningún dato. Se puede volver a correr.
-- IMPORTANTE: correr ANTES de subir el código. ctrl-ventas.php escribe
-- payment.bank_account_id en cada venta.
-- =============================================================================

CREATE TABLE IF NOT EXISTS fayxzvov_pos.bank_account (
    id          INT NOT NULL AUTO_INCREMENT,
    company_id  INT NOT NULL,
    bank        VARCHAR(20) NOT NULL COMMENT 'clave del banco (ctrl-ventas.php › BANKS)',
    last4       CHAR(4) NOT NULL COMMENT 'últimos 4 dígitos de la cuenta',
    alias       VARCHAR(30) NULL DEFAULT NULL,
    user_id     INT NULL DEFAULT NULL COMMENT 'quién la dio de alta',
    active      TINYINT NOT NULL DEFAULT 1,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_bank_account_company (company_id, active)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_pos' AND TABLE_NAME = 'payment' AND COLUMN_NAME = 'bank_account_id') > 0, 'DO 0',
              "ALTER TABLE fayxzvov_pos.payment
                   ADD COLUMN bank_account_id INT NULL DEFAULT NULL COMMENT 'cuenta a donde entró; NULL = caja' AFTER payment_method_id,
                   ADD KEY idx_payment_bank_account (bank_account_id)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- -- Comprobacion --

SELECT COLUMN_NAME, COLUMN_TYPE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = 'fayxzvov_pos' AND TABLE_NAME = 'payment' AND COLUMN_NAME = 'bank_account_id';

SELECT COUNT(*) AS bank_account_rows FROM fayxzvov_pos.bank_account;
