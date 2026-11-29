-- =============================================================================
-- Promociones automaticas del POS
-- Fecha:     28/11/2026
-- BD:        fayxzvov_pos (FKs a fayxzvov_app: companies, branches, users)
-- Requiere:  2026-11-06_crear-fayxzvov-pos.sql
-- Rollback:  2026-11-28_promociones-rollback.sql
-- Propuesta: D:\coffeeBibliotecario\biblioteca\huubie\pro\app\order\docs\propuesta-promociones.html
--
-- Antes:  solo descuentos que la cajera escribe a mano (discount_reason), el %
--         de la tarjeta de lealtad y los paquetes. sale_item.promotion_id se
--         quito del diseno original «por no tener tabla».
-- Despues:
--   promotion            la regla: tipo, valores, vigencia, dias, horario,
--                        canales, tarjeta, tope, cupon y limites de uso.
--   promotion_product    productos a los que aplica (pivote).
--   promotion_category   categorias a las que aplica (pivote).
--   promotion_branch     sucursales, cuando all_branches = 0 (pivote).
--   detail_sale.promotion_id  que promo bajo ese renglon.
--   sale.promotion_id         la promo «por monto» que hizo el descuento de la venta.
--
-- Tipos (promotion.kind):
--   percent  % de descuento por pieza (percent)
--   price    precio especial por pieza (amount)
--   nxm      lleva N, paga M (buy_qty, pay_qty): las N-M mas baratas, gratis
--   nth      cada N-esima pieza al X % (buy_qty, percent)
--   order    por monto de compra: compra minima (min_amount) y percent O amount
--
-- Pivotes puros N:M (db-rules): sin active ni timestamps; se reescriben al
-- editar la promocion. Una promocion nunca se borra: se apaga (active = 0).
--
-- Se puede volver a correr: crea solo lo que falta.
-- IMPORTANTE: correr ANTES de subir el codigo; sin estas tablas fallan
-- Catalogo › Promociones, Ventas (saleOptions y addSale) y el Corte Z.
-- =============================================================================

CREATE TABLE IF NOT EXISTS fayxzvov_pos.promotion (
  `id`                INT NOT NULL AUTO_INCREMENT,
  `name`              VARCHAR(80) NOT NULL,
  `description`       VARCHAR(255) NULL DEFAULT NULL,
  `kind`              VARCHAR(20) NOT NULL COMMENT 'percent, price, nxm, nth, order',
  `scope`             VARCHAR(20) NOT NULL DEFAULT 'product' COMMENT 'product, category, all',
  `code`              VARCHAR(20) NULL DEFAULT NULL COMMENT 'cupon: con clave solo aplica si la cajera la escribe',
  `buy_qty`           INT NOT NULL DEFAULT 0 COMMENT 'nxm: lleva N; nth: cada N-esima pieza',
  `pay_qty`           INT NOT NULL DEFAULT 0 COMMENT 'nxm: paga M',
  `percent`           DOUBLE NOT NULL DEFAULT 0 COMMENT 'percent, nth y order en %',
  `amount`            DOUBLE NOT NULL DEFAULT 0 COMMENT 'price: precio especial; order: pesos de descuento',
  `min_amount`        DOUBLE NOT NULL DEFAULT 0 COMMENT 'order: compra minima',
  `max_discount`      DOUBLE NULL DEFAULT NULL COMMENT 'tope en pesos por venta; NULL = sin tope',
  `max_uses`          INT NULL DEFAULT NULL COMMENT 'ventas que la pueden usar; NULL = sin limite',
  `max_per_customer`  INT NULL DEFAULT NULL COMMENT 'ventas por cliente; NULL = sin limite',
  `weekdays`          VARCHAR(13) NOT NULL DEFAULT '1,2,3,4,5,6,7' COMMENT '1 = lunes ... 7 = domingo',
  `start_time`        TIME NULL DEFAULT NULL COMMENT 'NULL = todo el dia',
  `end_time`          TIME NULL DEFAULT NULL,
  `start_date`        DATE NULL DEFAULT NULL COMMENT 'NULL = desde siempre',
  `end_date`          DATE NULL DEFAULT NULL COMMENT 'NULL = sin fin',
  `on_pos`            TINYINT NOT NULL DEFAULT 1 COMMENT 'mostrador',
  `on_orders`         TINYINT NOT NULL DEFAULT 0 COMMENT 'Pedidos (fase P6)',
  `on_store`          TINYINT NOT NULL DEFAULT 0 COMMENT 'tienda en linea (fase P6)',
  `stacks_card`       TINYINT NOT NULL DEFAULT 0 COMMENT '1 = se acumula con el % de la tarjeta',
  `all_branches`      TINYINT NOT NULL DEFAULT 1 COMMENT '0 = solo las de promotion_branch',
  `created_at`        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `company_id`        INT NOT NULL,
  `user_id`           INT NULL DEFAULT NULL COMMENT 'quien la creo',
  `active`            TINYINT NOT NULL DEFAULT 1 COMMENT 'interruptor Activa / Apagada',
  PRIMARY KEY (`id`),
  KEY `company_id` (`company_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `promotion_ibfk_1` FOREIGN KEY (`company_id`)
    REFERENCES `fayxzvov_app`.`companies` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `promotion_ibfk_2` FOREIGN KEY (`user_id`)
    REFERENCES `fayxzvov_app`.`users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Promociones automaticas del POS';

CREATE TABLE IF NOT EXISTS fayxzvov_pos.promotion_product (
  `promotion_id`  INT NOT NULL,
  `product_id`    INT NOT NULL,
  PRIMARY KEY (`promotion_id`, `product_id`),
  KEY `product_id` (`product_id`),
  CONSTRAINT `promotion_product_ibfk_1` FOREIGN KEY (`promotion_id`)
    REFERENCES `fayxzvov_pos`.`promotion` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `promotion_product_ibfk_2` FOREIGN KEY (`product_id`)
    REFERENCES `fayxzvov_pos`.`product` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Pivote: productos de una promocion';

CREATE TABLE IF NOT EXISTS fayxzvov_pos.promotion_category (
  `promotion_id`  INT NOT NULL,
  `category_id`   INT NOT NULL,
  PRIMARY KEY (`promotion_id`, `category_id`),
  KEY `category_id` (`category_id`),
  CONSTRAINT `promotion_category_ibfk_1` FOREIGN KEY (`promotion_id`)
    REFERENCES `fayxzvov_pos`.`promotion` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `promotion_category_ibfk_2` FOREIGN KEY (`category_id`)
    REFERENCES `fayxzvov_pos`.`category` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Pivote: categorias de una promocion';

CREATE TABLE IF NOT EXISTS fayxzvov_pos.promotion_branch (
  `promotion_id`  INT NOT NULL,
  `branch_id`     INT NOT NULL,
  PRIMARY KEY (`promotion_id`, `branch_id`),
  KEY `branch_id` (`branch_id`),
  CONSTRAINT `promotion_branch_ibfk_1` FOREIGN KEY (`promotion_id`)
    REFERENCES `fayxzvov_pos`.`promotion` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `promotion_branch_ibfk_2` FOREIGN KEY (`branch_id`)
    REFERENCES `fayxzvov_app`.`branches` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Pivote: sucursales de una promocion (si all_branches = 0)';

-- detail_sale.promotion_id
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_pos' AND TABLE_NAME = 'detail_sale' AND COLUMN_NAME = 'promotion_id') > 0, 'DO 0',
              "ALTER TABLE fayxzvov_pos.detail_sale
                 ADD COLUMN promotion_id INT NULL DEFAULT NULL COMMENT 'promo que bajo el renglon' AFTER discount_reason_id,
                 ADD KEY promotion_id (promotion_id),
                 ADD CONSTRAINT detail_sale_promotion_fk FOREIGN KEY (promotion_id)
                   REFERENCES fayxzvov_pos.promotion (id) ON DELETE SET NULL ON UPDATE CASCADE");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- sale.promotion_id
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_pos' AND TABLE_NAME = 'sale' AND COLUMN_NAME = 'promotion_id') > 0, 'DO 0',
              "ALTER TABLE fayxzvov_pos.sale
                 ADD COLUMN promotion_id INT NULL DEFAULT NULL COMMENT 'promo por monto que hizo el descuento de la venta' AFTER discount_reason_id,
                 ADD KEY promotion_id (promotion_id),
                 ADD CONSTRAINT sale_promotion_fk FOREIGN KEY (promotion_id)
                   REFERENCES fayxzvov_pos.promotion (id) ON DELETE SET NULL ON UPDATE CASCADE");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
