-- =============================================================================
-- Lealtad: registro configurable por sucursal, tarjeta formal con código de
-- barras y lotes de tarjetas para imprenta
-- (propuesta: lealtad/docs/propuesta-registro-discreto.html, R1 a R5)
-- Fecha:     13/12/2026
-- BD:        fayxzvov_crm
-- Requiere:  2026-12-13_niveles-medida.sql
-- Rollback:  2026-12-13_registro-discreto-rollback.sql
--
-- 1) loyalty_signup (el QR de registro, uno por sucursal) decide qué pide:
--      style         full | discreet  (discreto: textos sobrios y cartel de
--                                      mesa 10 × 15 cm en lugar del de hoja)
--      ask_name      0 no se pide | 1 opcional | 2 obligatorio
--      ask_phone     0 no se pide | 1 opcional | 2 obligatorio
--      ask_birthday  0 no se pide | 1 opcional
--      card_type_id  la tarjeta que da ESTA sucursal; NULL = la de bienvenida
--                    de la empresa (loyalty_setting.signup_type_id)
--    Las sucursales que ya tienen QR quedan como hoy: full, 2, 2, 1, NULL.
--
-- 2) card_type (la tarjeta) decide cómo se ve y qué código enseña:
--      face          full | formal  (formal: solo la marca y el número)
--      scan_code     qr | barcode | both  (lo que lee el lector de caja en la
--                    tarjeta digital; los lectores de solo barras no leen QR)
--    Las que ya existen quedan como hoy: full y qr.
--
-- 3) card_batch + card.batch_id: lotes de tarjetas numeradas para mandar a
--    imprenta. Nacen INACTIVAS (no sirven en Vender) hasta que recepción las
--    activa al entregarlas.
--
-- Se puede volver a correr. IMPORTANTE: correr ANTES de subir el codigo.
-- =============================================================================

-- 1) Qué pide el registro de cada sucursal.
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_crm' AND TABLE_NAME = 'loyalty_signup' AND COLUMN_NAME = 'style') > 0, 'DO 0',
              "ALTER TABLE fayxzvov_crm.loyalty_signup
                   ADD COLUMN style        VARCHAR(10) NOT NULL DEFAULT 'full' COMMENT 'full | discreet' AFTER token,
                   ADD COLUMN ask_name     TINYINT(4)  NOT NULL DEFAULT 2      COMMENT '0 no se pide | 1 opcional | 2 obligatorio' AFTER style,
                   ADD COLUMN ask_phone    TINYINT(4)  NOT NULL DEFAULT 2      COMMENT '0 no se pide | 1 opcional | 2 obligatorio' AFTER ask_name,
                   ADD COLUMN ask_birthday TINYINT(4)  NOT NULL DEFAULT 1      COMMENT '0 no se pide | 1 opcional' AFTER ask_phone,
                   ADD COLUMN card_type_id INT(11)     NULL DEFAULT NULL       COMMENT 'la tarjeta de esta sucursal; NULL = la de bienvenida de la empresa' AFTER ask_birthday,
                   ADD COLUMN updated_at   DATETIME    NULL DEFAULT NULL       AFTER created_at");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- 2) Cara formal y código que enseña la tarjeta.
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_crm' AND TABLE_NAME = 'card_type' AND COLUMN_NAME = 'face') > 0, 'DO 0',
              "ALTER TABLE fayxzvov_crm.card_type
                   ADD COLUMN face      VARCHAR(10) NOT NULL DEFAULT 'full' COMMENT 'full | formal: formal = solo la marca y el número' AFTER orientation,
                   ADD COLUMN scan_code VARCHAR(10) NOT NULL DEFAULT 'qr'   COMMENT 'qr | barcode | both: lo que enseña la tarjeta digital' AFTER face");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- 3) Lotes para imprenta.
CREATE TABLE IF NOT EXISTS fayxzvov_crm.card_batch (
    id              INT(11)   NOT NULL AUTO_INCREMENT,
    branch_id       INT(11)   NOT NULL COMMENT 'sucursal que lo pidió',
    card_type_id    INT(11)   NOT NULL,
    qty             INT(11)   NOT NULL,
    created_user_id INT(11)   NULL DEFAULT NULL,
    created_at      DATETIME  NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_card_batch_branch (branch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_crm' AND TABLE_NAME = 'card' AND COLUMN_NAME = 'batch_id') > 0, 'DO 0',
              "ALTER TABLE fayxzvov_crm.card
                   ADD COLUMN batch_id INT(11) NULL DEFAULT NULL COMMENT 'card_batch: el lote impreso de donde salió' AFTER customer_id,
                   ADD KEY idx_card_batch (batch_id)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Revisión.
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, COLUMN_DEFAULT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = 'fayxzvov_crm'
  AND ((TABLE_NAME = 'loyalty_signup' AND COLUMN_NAME IN ('style', 'ask_name', 'ask_phone', 'ask_birthday', 'card_type_id', 'updated_at'))
    OR (TABLE_NAME = 'card_type' AND COLUMN_NAME IN ('face', 'scan_code'))
    OR (TABLE_NAME = 'card' AND COLUMN_NAME = 'batch_id'))
ORDER BY TABLE_NAME, ORDINAL_POSITION;

SELECT style, ask_name, ask_phone, ask_birthday, COUNT(*) AS sucursales FROM fayxzvov_crm.loyalty_signup GROUP BY style, ask_name, ask_phone, ask_birthday;
