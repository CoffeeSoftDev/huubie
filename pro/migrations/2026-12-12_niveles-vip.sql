-- =============================================================================
-- Lealtad: niveles VIP dentro de cada tipo de tarjeta, por número de compras,
-- con regalo (cortesía o kit)
-- Fecha:     12/12/2026
-- BD:        fayxzvov_crm
-- Requiere:  2026-11-17_lealtad-crecimiento.sql y 2026-11-19_base-crm.sql
-- Rollback:  2026-12-12_niveles-vip-rollback.sql
--
-- Antes:  un nivel era un tipo de tarjeta con level_min_spend (gasto en 12
--         meses): una sola escalera para toda la empresa y la tarjeta
--         cambiaba de tipo al subir.
-- Despues: cada tipo puede tener su propia escalera. La tarjeta no cambia de
--         tipo: sube de nivel dentro del suyo.
--   card_level             los niveles de un tipo: nombre, color, compras para
--                          llegar (min_sales; el primero en 0) y lo que da:
--                          descuento, puntos o regalo (uno solo).
--                          active = 0: quitado (las tarjetas y los regalos
--                          viejos lo siguen nombrando)
--   card_level_gift        los productos del regalo de un nivel (1 = cortesía; varios = kit)
--   card.card_level_id     el nivel de la tarjeta; NULL = su tipo no tiene niveles
--   card_gift              el regalo que ganó una tarjeta al llegar a un nivel:
--                          pending hasta canjearse en Vender (redeemed, con su
--                          venta). Uno por tarjeta y nivel
--   card_gift_item         lo que traía el regalo cuando se ganó
--   card_level_log         from_level_id, to_level_id y sales (compras al
--                          cambiar); from_type_id y to_type_id quedan con el
--                          tipo de la tarjeta. Se quita spend
--   card_type.level_min_spend  se quita: el gasto ya no sube de nivel
--
-- Datos: los tipos que eran nivel por gasto dejan de serlo (la escalera se
-- arma de nuevo dentro de cada tipo). card_level_log estaba vacío.
-- Se puede volver a correr: columnas, tablas e índices se tocan solo si hace falta.
-- IMPORTANTE: correr ANTES de subir el codigo.
-- =============================================================================

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_crm' AND TABLE_NAME = 'card_type' AND COLUMN_NAME = 'level_min_spend') = 0, 'DO 0',
              'ALTER TABLE fayxzvov_crm.card_type DROP COLUMN level_min_spend');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

CREATE TABLE IF NOT EXISTS fayxzvov_crm.card_level (
    id                INT NOT NULL AUTO_INCREMENT,
    card_type_id      INT NOT NULL,
    name              VARCHAR(80) NOT NULL,
    color             CHAR(7) NULL DEFAULT NULL COMMENT '#RRGGBB; NULL = el color del tipo',
    min_sales         INT NOT NULL DEFAULT 0 COMMENT 'compras para llegar (0 = al darse de alta)',
    discount_percent  DECIMAL(5,2) NOT NULL DEFAULT 0,
    points_percent    DECIMAL(5,2) NOT NULL DEFAULT 0,
    gift_name         VARCHAR(80) NULL DEFAULT NULL COMMENT 'regalo al llegar (cortesia o kit); NULL = sin regalo',
    active            TINYINT(1) NOT NULL DEFAULT 1 COMMENT '0 = quitado de la escalera',
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_card_level_type (card_type_id, active, min_sales),
    CONSTRAINT fk_card_level_type FOREIGN KEY (card_type_id) REFERENCES fayxzvov_crm.card_type (id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS fayxzvov_crm.card_level_gift (
    id             INT NOT NULL AUTO_INCREMENT,
    card_level_id  INT NOT NULL,
    product_id     INT NOT NULL COMMENT 'fayxzvov_pos.product',
    qty            INT NOT NULL DEFAULT 1,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_card_level_gift (card_level_id, product_id),
    CONSTRAINT fk_card_level_gift_level FOREIGN KEY (card_level_id) REFERENCES fayxzvov_crm.card_level (id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_crm' AND TABLE_NAME = 'card' AND COLUMN_NAME = 'card_level_id') > 0, 'DO 0',
              "ALTER TABLE fayxzvov_crm.card
                   ADD COLUMN card_level_id INT NULL DEFAULT NULL COMMENT 'card_level; NULL = su tipo no tiene niveles' AFTER card_type_id,
                   ADD KEY idx_card_level (card_level_id)");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

CREATE TABLE IF NOT EXISTS fayxzvov_crm.card_gift (
    id                INT NOT NULL AUTO_INCREMENT,
    card_id           INT NOT NULL,
    card_level_id     INT NOT NULL COMMENT 'el nivel que lo dio',
    name              VARCHAR(80) NOT NULL COMMENT 'gift_name del nivel cuando se gano',
    status            VARCHAR(10) NOT NULL DEFAULT 'pending' COMMENT 'pending | redeemed',
    sale_id           INT NULL DEFAULT NULL COMMENT 'fayxzvov_pos.sale donde se canjeo',
    redeemed_at       DATETIME NULL DEFAULT NULL,
    redeemed_user_id  INT NULL DEFAULT NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_card_gift (card_id, card_level_id),
    KEY idx_card_gift_sale (sale_id),
    CONSTRAINT fk_card_gift_card FOREIGN KEY (card_id) REFERENCES fayxzvov_crm.card (id),
    CONSTRAINT fk_card_gift_level FOREIGN KEY (card_level_id) REFERENCES fayxzvov_crm.card_level (id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS fayxzvov_crm.card_gift_item (
    id            INT NOT NULL AUTO_INCREMENT,
    card_gift_id  INT NOT NULL,
    product_id    INT NOT NULL COMMENT 'fayxzvov_pos.product',
    name          VARCHAR(255) NOT NULL COMMENT 'el nombre del producto cuando se gano',
    qty           INT NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    KEY idx_card_gift_item_gift (card_gift_id),
    CONSTRAINT fk_card_gift_item_gift FOREIGN KEY (card_gift_id) REFERENCES fayxzvov_crm.card_gift (id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_crm' AND TABLE_NAME = 'card_level_log' AND COLUMN_NAME = 'to_level_id') > 0, 'DO 0',
              "ALTER TABLE fayxzvov_crm.card_level_log
                   ADD COLUMN from_level_id INT NULL DEFAULT NULL COMMENT 'card_level; NULL = no tenia nivel' AFTER to_type_id,
                   ADD COLUMN to_level_id INT NULL DEFAULT NULL COMMENT 'card_level' AFTER from_level_id,
                   ADD COLUMN sales INT NOT NULL DEFAULT 0 COMMENT 'compras al cambiar' AFTER to_level_id");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_crm' AND TABLE_NAME = 'card_level_log' AND COLUMN_NAME = 'spend') = 0, 'DO 0',
              'ALTER TABLE fayxzvov_crm.card_level_log DROP COLUMN spend');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- -- Comprobacion --

SELECT TABLE_NAME, COLUMN_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = 'fayxzvov_crm'
    AND ((TABLE_NAME = 'card_type' AND COLUMN_NAME = 'level_min_spend')
      OR (TABLE_NAME = 'card' AND COLUMN_NAME = 'card_level_id')
      OR (TABLE_NAME = 'card_level_log' AND COLUMN_NAME IN ('from_level_id', 'to_level_id', 'sales', 'spend')))
ORDER BY TABLE_NAME, COLUMN_NAME;

SELECT TABLE_NAME
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = 'fayxzvov_crm' AND TABLE_NAME IN ('card_level', 'card_level_gift', 'card_gift', 'card_gift_item')
ORDER BY TABLE_NAME;
