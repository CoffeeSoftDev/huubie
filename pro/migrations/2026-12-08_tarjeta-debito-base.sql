-- =============================================================================
-- Tarjeta de Débito como forma de pago BASE de la empresa
-- Fecha:     08/12/2026
-- BD:        fayxzvov_pos (lee empresas de fayxzvov_app)
-- Requiere:  2026-11-30_metodos-pago-base-empresa.sql (las base con branch_id NULL)
-- Rollback:  2026-12-08_tarjeta-debito-base-rollback.sql
--
-- Antes:  «Tarjeta de Debito» se dio de alta en Catálogo › Métodos de pago desde
--         Guadalupe. «Nuevo método» solo crea terminales de la sucursal, así que
--         Kafeto y Cuarta no la tenían al cobrar (TODO POS 08/12/2026).
-- Después Tarjeta de Débito es BASE (branch_id NULL, clave DEBIT): la ven y la
--         cobran todas las sucursales, justo después de Tarjeta de Crédito.
--         Orden base: 1 Efectivo, 2 Crédito, 3 Débito, 4 Transferencia, 5 Monedero.
--
-- Pasos (Reginas):
--   1. Las base que van después de Tarjeta de Crédito bajan un lugar.
--   2. Si alguna sucursal ya tiene «Tarjeta de Debito» (con o sin acento), esa
--      fila pasa a ser la base: conserva su id. Si no hay, se crea.
--   3. Las otras copias de sucursal con ese nombre y sin cobros se borran.
--   Acumula puntos igual que Tarjeta de Crédito; comisión 0.
--
-- Se puede volver a correr: si ya hay base con clave DEBIT no hace nada.
-- =============================================================================

-- El DELETE con alias (paso 3) pide una base elegida: sin ella MySQL responde «No database selected».
USE fayxzvov_pos;

-- Antes de correr en prod: confirmar el id de Reginas en companies.
SET @company_id = (SELECT id FROM fayxzvov_app.companies WHERE name = 'Reginas' LIMIT 1);

SET @card_sort   = (SELECT sort FROM fayxzvov_pos.payment_method
                    WHERE company_id = @company_id AND branch_id IS NULL AND code = 'CARD' LIMIT 1);
SET @card_points = (SELECT earns_points FROM fayxzvov_pos.payment_method
                    WHERE company_id = @company_id AND branch_id IS NULL AND code = 'CARD' LIMIT 1);
SET @done        = (SELECT id FROM fayxzvov_pos.payment_method
                    WHERE company_id = @company_id AND branch_id IS NULL AND code = 'DEBIT' LIMIT 1);

-- La de sucursal que se va a volver base (la collation no distingue acento ni mayúsculas).
SET @own = (SELECT MIN(id) FROM fayxzvov_pos.payment_method
            WHERE company_id = @company_id AND branch_id IS NOT NULL AND TRIM(name) = 'Tarjeta de Debito');

-- -- Antes --
SELECT @company_id AS empresa, @card_sort AS orden_credito, @done AS ya_es_base, @own AS de_sucursal;

START TRANSACTION;

-- 1. Hace lugar después de Tarjeta de Crédito.
UPDATE fayxzvov_pos.payment_method
SET sort = sort + 1, updated_at = updated_at
WHERE company_id = @company_id
    AND branch_id IS NULL
    AND sort > @card_sort
    AND @done IS NULL
    AND @card_sort IS NOT NULL;

-- 2a. La de la sucursal pasa a ser base (mismo id).
UPDATE fayxzvov_pos.payment_method
SET branch_id    = NULL,
    name         = 'Tarjeta de Débito',
    code         = 'DEBIT',
    kind         = 'tarjeta',
    icon         = 'credit-card',
    color        = '#0D9488',
    sort         = @card_sort + 1,
    is_cash      = 0,
    is_visible   = 1,
    earns_points = IFNULL(@card_points, 1),
    active       = 1
WHERE id = @own
    AND @done IS NULL
    AND @card_sort IS NOT NULL;

-- 2b. Sin ninguna en sucursal, se crea.
INSERT INTO fayxzvov_pos.payment_method
    (name, code, kind, icon, color, commission, sort, is_cash, is_visible, earns_points, company_id, branch_id, active)
SELECT 'Tarjeta de Débito', 'DEBIT', 'tarjeta', 'credit-card', '#0D9488', 0, @card_sort + 1, 0, 1, IFNULL(@card_points, 1), @company_id, NULL, 1
FROM DUAL
WHERE @done IS NULL
    AND @own IS NULL
    AND @card_sort IS NOT NULL;

-- 3. Otras copias de sucursal con el mismo nombre que nadie usa.
DELETE c
FROM fayxzvov_pos.payment_method c
WHERE c.company_id = @company_id
    AND c.branch_id IS NOT NULL
    AND TRIM(c.name) = 'Tarjeta de Debito'
    AND NOT EXISTS (SELECT 1 FROM fayxzvov_pos.payment               x WHERE x.payment_method_id = c.id)
    AND NOT EXISTS (SELECT 1 FROM fayxzvov_pos.turn_payment          x WHERE x.payment_method_id = c.id)
    AND NOT EXISTS (SELECT 1 FROM fayxzvov_pos.daily_closure_payment x WHERE x.payment_method_id = c.id)
    AND NOT EXISTS (SELECT 1 FROM fayxzvov_pos.receivable            x WHERE x.payment_method_id = c.id)
    AND NOT EXISTS (SELECT 1 FROM fayxzvov_pos.customer_receipt      x WHERE x.payment_method_id = c.id);

COMMIT;

-- -- Comprobación: base primero y luego las terminales de cada sucursal --
SELECT pm.id, pm.name, pm.code, pm.sort, IFNULL(b.name, 'BASE') AS sucursal, pm.is_visible, pm.active
FROM fayxzvov_pos.payment_method pm
LEFT JOIN fayxzvov_app.branches b ON b.id = pm.branch_id
WHERE pm.company_id = @company_id
ORDER BY pm.branch_id IS NOT NULL, pm.branch_id, pm.sort, pm.name, pm.id;
