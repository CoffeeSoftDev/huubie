-- =============================================================================
-- Formas de pago base de la empresa
-- Fecha:     30/11/2026
-- BD:        fayxzvov_pos (lee empresas y sucursales de fayxzvov_app)
-- Requiere:  2026-11-14_metodos-pago-por-sucursal.sql (las copias por sucursal)
-- Rollback:  2026-11-30_metodos-pago-base-empresa-rollback.sql
--
-- Antes:  cada sucursal de Reginas tenia su copia de Efectivo, Tarjeta,
--         Transferencia y Monedero, cada una con su propio orden.
-- Despues company_id = empresa, branch_id NULL   forma BASE: una sola fila,
--                                                la ven y la cobran todas las
--                                                sucursales, con un solo orden.
--         company_id = empresa, branch_id = X    TERMINAL de la sucursal X
--                                                (Mercado Pago, etc.); sale
--                                                siempre despues de las base.
--         company_id NULL                        metodo del sistema (ninguno).
--
-- Decision del usuario (30/11/2026): Monedero tambien es base; las terminales
-- siempre despues; quien cambie una base la cambia para todas las sucursales.
--
-- Pasos (Reginas):
--   1. Lo cobrado con una copia (pagos, cortes de turno, cierres del dia,
--      abonos y comprobantes) apunta a la fila de la Matriz con la misma clave
--      (CASH, CARD, TRANSFER, PUNTOS). No cambia ningun importe ni fecha.
--   2. Se borran las copias que ya no usa nadie. OJO: las llaves de payment,
--      turn_payment, daily_closure_payment y receivable son ON DELETE SET NULL;
--      por eso el borrado revisa que no quede ninguna referencia.
--   3. Las 4 de la Matriz pasan a ser base (branch_id NULL) y CONSERVAN su id
--      y su orden (1 Efectivo, 2 Tarjeta, 3 Transferencia, 5 Monedero).
--   La copia que alguien renombro de clave se queda como terminal de su sucursal.
--   Se pierde lo que una copia tuviera distinto (icono, color, comision): manda
--   la de la Matriz.
--
-- Se puede volver a correr: la segunda vez no encuentra copias ni bases en la Matriz.
-- IMPORTANTE: correr ANTES de subir el codigo. Con el codigo nuevo y sin esta
-- migracion, cada sucursal ve sus copias como terminales (salen repetidas si
-- ademas hay base).
-- =============================================================================

-- Antes de correr en prod: confirmar el id de Reginas en companies.
SET @company_id = (SELECT id FROM fayxzvov_app.companies WHERE name = 'Reginas' LIMIT 1);

-- Matriz = primera sucursal activa de la empresa, la misma regla del codigo (qFirstBranch).
SET @main = (SELECT id FROM fayxzvov_app.branches
             WHERE company_id = @company_id AND IFNULL(is_active, 1) = 1
             ORDER BY id LIMIT 1);

-- -- Antes: cuantas filas apuntan a una copia (para comparar con el final) --

SELECT 'payment' AS tabla, COUNT(*) AS a_copias FROM fayxzvov_pos.payment x
JOIN fayxzvov_pos.payment_method c ON c.id = x.payment_method_id
WHERE c.company_id = @company_id AND c.branch_id <> @main AND c.code IN ('CASH', 'CARD', 'TRANSFER', 'PUNTOS')
UNION ALL
SELECT 'turn_payment', COUNT(*) FROM fayxzvov_pos.turn_payment x
JOIN fayxzvov_pos.payment_method c ON c.id = x.payment_method_id
WHERE c.company_id = @company_id AND c.branch_id <> @main AND c.code IN ('CASH', 'CARD', 'TRANSFER', 'PUNTOS')
UNION ALL
SELECT 'daily_closure_payment', COUNT(*) FROM fayxzvov_pos.daily_closure_payment x
JOIN fayxzvov_pos.payment_method c ON c.id = x.payment_method_id
WHERE c.company_id = @company_id AND c.branch_id <> @main AND c.code IN ('CASH', 'CARD', 'TRANSFER', 'PUNTOS')
UNION ALL
SELECT 'receivable', COUNT(*) FROM fayxzvov_pos.receivable x
JOIN fayxzvov_pos.payment_method c ON c.id = x.payment_method_id
WHERE c.company_id = @company_id AND c.branch_id <> @main AND c.code IN ('CASH', 'CARD', 'TRANSFER', 'PUNTOS')
UNION ALL
SELECT 'customer_receipt', COUNT(*) FROM fayxzvov_pos.customer_receipt x
JOIN fayxzvov_pos.payment_method c ON c.id = x.payment_method_id
WHERE c.company_id = @company_id AND c.branch_id <> @main AND c.code IN ('CASH', 'CARD', 'TRANSFER', 'PUNTOS');

START TRANSACTION;

-- 1. Lo cobrado con una copia pasa a la fila de la Matriz con la misma clave.
UPDATE fayxzvov_pos.payment x
JOIN fayxzvov_pos.payment_method c ON c.id = x.payment_method_id
    AND c.company_id = @company_id AND c.branch_id <> @main AND c.code IN ('CASH', 'CARD', 'TRANSFER', 'PUNTOS')
JOIN fayxzvov_pos.payment_method m ON m.company_id = @company_id AND m.branch_id = @main AND m.code = c.code
SET x.payment_method_id = m.id, x.updated_at = x.updated_at;

UPDATE fayxzvov_pos.turn_payment x
JOIN fayxzvov_pos.payment_method c ON c.id = x.payment_method_id
    AND c.company_id = @company_id AND c.branch_id <> @main AND c.code IN ('CASH', 'CARD', 'TRANSFER', 'PUNTOS')
JOIN fayxzvov_pos.payment_method m ON m.company_id = @company_id AND m.branch_id = @main AND m.code = c.code
SET x.payment_method_id = m.id, x.updated_at = x.updated_at;

UPDATE fayxzvov_pos.daily_closure_payment x
JOIN fayxzvov_pos.payment_method c ON c.id = x.payment_method_id
    AND c.company_id = @company_id AND c.branch_id <> @main AND c.code IN ('CASH', 'CARD', 'TRANSFER', 'PUNTOS')
JOIN fayxzvov_pos.payment_method m ON m.company_id = @company_id AND m.branch_id = @main AND m.code = c.code
SET x.payment_method_id = m.id, x.updated_at = x.updated_at;

UPDATE fayxzvov_pos.receivable x
JOIN fayxzvov_pos.payment_method c ON c.id = x.payment_method_id
    AND c.company_id = @company_id AND c.branch_id <> @main AND c.code IN ('CASH', 'CARD', 'TRANSFER', 'PUNTOS')
JOIN fayxzvov_pos.payment_method m ON m.company_id = @company_id AND m.branch_id = @main AND m.code = c.code
SET x.payment_method_id = m.id, x.updated_at = x.updated_at;

UPDATE fayxzvov_pos.customer_receipt x
JOIN fayxzvov_pos.payment_method c ON c.id = x.payment_method_id
    AND c.company_id = @company_id AND c.branch_id <> @main AND c.code IN ('CASH', 'CARD', 'TRANSFER', 'PUNTOS')
JOIN fayxzvov_pos.payment_method m ON m.company_id = @company_id AND m.branch_id = @main AND m.code = c.code
SET x.payment_method_id = m.id, x.updated_at = x.updated_at;

-- 2. Las copias que ya nadie usa (con su gemela en la Matriz).
DELETE c
FROM fayxzvov_pos.payment_method c
JOIN fayxzvov_pos.payment_method m ON m.company_id = @company_id AND m.branch_id = @main AND m.code = c.code
WHERE c.company_id = @company_id
    AND c.branch_id <> @main
    AND c.code IN ('CASH', 'CARD', 'TRANSFER', 'PUNTOS')
    AND NOT EXISTS (SELECT 1 FROM fayxzvov_pos.payment               x WHERE x.payment_method_id = c.id)
    AND NOT EXISTS (SELECT 1 FROM fayxzvov_pos.turn_payment          x WHERE x.payment_method_id = c.id)
    AND NOT EXISTS (SELECT 1 FROM fayxzvov_pos.daily_closure_payment x WHERE x.payment_method_id = c.id)
    AND NOT EXISTS (SELECT 1 FROM fayxzvov_pos.receivable            x WHERE x.payment_method_id = c.id)
    AND NOT EXISTS (SELECT 1 FROM fayxzvov_pos.customer_receipt      x WHERE x.payment_method_id = c.id);

-- 3. Las 4 de la Matriz pasan a ser base de la empresa (mismo id, mismo orden).
UPDATE fayxzvov_pos.payment_method
SET branch_id = NULL
WHERE company_id = @company_id
    AND branch_id = @main
    AND code IN ('CASH', 'CARD', 'TRANSFER', 'PUNTOS')
    AND @main IS NOT NULL;

COMMIT;

-- -- Comprobacion --

-- Base primero (branch_id NULL) y luego las terminales de cada sucursal.
SELECT pm.id, pm.name, pm.code, pm.sort, pm.company_id, pm.branch_id, IFNULL(b.name, 'BASE') AS sucursal, pm.is_visible, pm.active
FROM fayxzvov_pos.payment_method pm
LEFT JOIN fayxzvov_app.branches b ON b.id = pm.branch_id
ORDER BY pm.company_id, pm.branch_id IS NOT NULL, pm.branch_id, pm.sort, pm.name, pm.id;

-- Debe dar 0 en las cinco: nada apunta a una copia.
SELECT 'payment' AS tabla, COUNT(*) AS a_copias FROM fayxzvov_pos.payment x
JOIN fayxzvov_pos.payment_method c ON c.id = x.payment_method_id
WHERE c.company_id = @company_id AND c.branch_id IS NOT NULL AND c.code IN ('CASH', 'CARD', 'TRANSFER', 'PUNTOS')
UNION ALL
SELECT 'turn_payment', COUNT(*) FROM fayxzvov_pos.turn_payment x
JOIN fayxzvov_pos.payment_method c ON c.id = x.payment_method_id
WHERE c.company_id = @company_id AND c.branch_id IS NOT NULL AND c.code IN ('CASH', 'CARD', 'TRANSFER', 'PUNTOS')
UNION ALL
SELECT 'daily_closure_payment', COUNT(*) FROM fayxzvov_pos.daily_closure_payment x
JOIN fayxzvov_pos.payment_method c ON c.id = x.payment_method_id
WHERE c.company_id = @company_id AND c.branch_id IS NOT NULL AND c.code IN ('CASH', 'CARD', 'TRANSFER', 'PUNTOS')
UNION ALL
SELECT 'receivable', COUNT(*) FROM fayxzvov_pos.receivable x
JOIN fayxzvov_pos.payment_method c ON c.id = x.payment_method_id
WHERE c.company_id = @company_id AND c.branch_id IS NOT NULL AND c.code IN ('CASH', 'CARD', 'TRANSFER', 'PUNTOS')
UNION ALL
SELECT 'customer_receipt', COUNT(*) FROM fayxzvov_pos.customer_receipt x
JOIN fayxzvov_pos.payment_method c ON c.id = x.payment_method_id
WHERE c.company_id = @company_id AND c.branch_id IS NOT NULL AND c.code IN ('CASH', 'CARD', 'TRANSFER', 'PUNTOS');

-- Debe dar 0: ningun pago se quedo sin forma de pago por el borrado.
SELECT COUNT(*) AS pagos_sin_metodo FROM fayxzvov_pos.payment WHERE payment_method_id IS NULL;
