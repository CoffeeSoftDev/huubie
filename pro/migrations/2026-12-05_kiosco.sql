-- =============================================================================
-- Kiosco de autocobro · fase K1 (ordenar en el kiosco, imprimir ticket, pagar en caja)
-- Fecha:     05/12/2026
-- BD:        fayxzvov_pos
-- Requiere:  nada (usa el catalogo de siempre: product + category)
-- Rollback:  2026-12-05_kiosco-rollback.sql
--
-- Tres tablas nuevas. No toca ninguna existente: el pedido del kiosco NO es una
-- venta hasta que la caja lo cobra en Ventas (ahi nace la venta normal, con su
-- turno, pagos, promociones, lealtad e inventario).
--
-- kiosk             cada pantalla de autocobro de una sucursal.
--   token           lo que va en el enlace publico: app/order/kiosco.php?k=<token>.
--   active          0 = la pantalla muestra «Kiosco fuera de servicio».
--
-- kiosk_order       lo que el cliente pidio en el kiosco (el ticket impreso).
--   call_number     numero de llamado del dia por sucursal (1, 2, 3...). Vuelve a 1 cada dia.
--   service         here (comer aqui) | togo (para llevar).
--   status          open (por cobrar en caja) | paid (cobrado) | cancelled.
--   total           lo que el kiosco mostro. La caja cobra lo que diga Ventas
--                   (promos, tarjeta o cambios que pida el cliente).
--   sale_id         la venta que lo cobro (Ventas › addSale). NULL mientras esta por cobrar.
--   Folio impreso   «K» + id. Un ticket de otro dia ya no se cobra.
--
-- kiosk_order_line  sus renglones: producto, nombre y precio de la base al momento de pedir.
--
-- Se puede volver a correr: cada tabla se crea solo si falta.
-- IMPORTANTE: correr ANTES de subir el codigo; sin las tablas fallan kiosco.php y
-- el boton «Ticket del kiosco» de Ventas. Ventas cobra igual sin ese boton.
--
-- Alta de un kiosco (mientras no hay pantalla para darlo de alta):
--   INSERT INTO fayxzvov_pos.kiosk (branch_id, name, token)
--   VALUES (<sucursal>, 'Kiosco 1', LOWER(LEFT(REPLACE(UUID(), '-', ''), 16)));
--   Enlace: <sitio>/pro/app/order/kiosco.php?k=<token>
-- =============================================================================

CREATE TABLE IF NOT EXISTS fayxzvov_pos.kiosk (
    id          INT(11)      NOT NULL AUTO_INCREMENT,
    branch_id   INT(11)      NOT NULL,
    name        VARCHAR(60)  NOT NULL DEFAULT 'Kiosco',
    token       CHAR(16)     NOT NULL,
    active      TINYINT(4)   NOT NULL DEFAULT 1,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_kiosk_token (token),
    KEY ix_kiosk_branch (branch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS fayxzvov_pos.kiosk_order (
    id           INT(11)       NOT NULL AUTO_INCREMENT,
    kiosk_id     INT(11)       NOT NULL,
    branch_id    INT(11)       NOT NULL,
    call_number  SMALLINT(6)   NOT NULL,
    service      VARCHAR(5)    NOT NULL COMMENT 'here | togo',
    status       VARCHAR(10)   NOT NULL DEFAULT 'open' COMMENT 'open | paid | cancelled',
    total        DECIMAL(12,2) NOT NULL DEFAULT 0,
    sale_id      INT(11)       NULL DEFAULT NULL,
    ip           VARCHAR(45)   NOT NULL DEFAULT '',
    created_at   DATETIME      NOT NULL,
    paid_at      DATETIME      NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_kiosk_order_sale (sale_id),
    KEY ix_kiosk_order_branch (branch_id, created_at),
    KEY ix_kiosk_order_ip (ip, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS fayxzvov_pos.kiosk_order_line (
    id              INT(11)       NOT NULL AUTO_INCREMENT,
    kiosk_order_id  INT(11)       NOT NULL,
    product_id      INT(11)       NOT NULL,
    name            VARCHAR(255)  NOT NULL,
    price           DECIMAL(12,2) NOT NULL,
    quantity        INT(11)       NOT NULL,
    PRIMARY KEY (id),
    KEY ix_kiosk_order_line_order (kiosk_order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- -- Comprobacion --

SELECT TABLE_NAME, TABLE_ROWS
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = 'fayxzvov_pos' AND TABLE_NAME IN ('kiosk', 'kiosk_order', 'kiosk_order_line');
