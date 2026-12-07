-- =============================================================================
-- Rollback: Formas de pago base de la empresa
-- Fecha:     30/11/2026
-- BD:        fayxzvov_pos (lee empresas y sucursales de fayxzvov_app)
-- Deshace:   2026-11-30_metodos-pago-base-empresa.sql
--
-- Regresa a "cada sucursal con su copia" (lo de 2026-11-14_metodos-pago-por-sucursal):
--   1. Cada sucursal de Reginas que no es la Matriz recibe su copia de cada
--      forma base (mismo nombre, clave, icono, color, comision, orden y si se ve).
--   2. Lo cobrado en esas sucursales (pagos, cortes de turno, cierres del dia,
--      abonos, comprobantes) apunta a la copia de su sucursal. updated_at se deja igual.
--   3. Las base vuelven a la Matriz (branch_id = Matriz).
--
-- Lo que NO se recupera: los ids de las copias viejas (5-10, 13 y 14 en local)
-- ni lo que cada copia tuviera distinto (icono, color): todas nacen iguales a la base.
--
-- Bajar ANTES el codigo nuevo: el viejo no ve las formas con branch_id NULL.
-- Se puede volver a correr: la segunda vez no encuentra formas base.
-- =============================================================================

-- Antes de correr en prod: confirmar el id de Reginas en companies.
SET @company_id = (SELECT id FROM fayxzvov_app.companies WHERE name = 'Reginas' LIMIT 1);

-- Matriz = primera sucursal activa de la empresa, la misma regla del codigo (qFirstBranch).
SET @main = (SELECT id FROM fayxzvov_app.branches
             WHERE company_id = @company_id AND IFNULL(is_active, 1) = 1
             ORDER BY id LIMIT 1);

START TRANSACTION;

-- 1. Copia de cada base para las otras sucursales de Reginas.
INSERT INTO fayxzvov_pos.payment_method
    (name, code, kind, icon, color, commission, sort, is_cash, is_visible, earns_points, company_id, branch_id, active)
SELECT m.name, m.code, m.kind, m.icon, m.color, m.commission, m.sort, m.is_cash, m.is_visible, m.earns_points, @company_id, b.id, m.active
FROM fayxzvov_pos.payment_method m
JOIN fayxzvov_app.branches b ON b.company_id = @company_id AND b.id <> @main
WHERE m.company_id = @company_id
    AND m.branch_id IS NULL
    AND NOT EXISTS (SELECT 1 FROM fayxzvov_pos.payment_method c WHERE c.branch_id = b.id AND c.code = m.code)
ORDER BY b.id, m.sort, m.id;

-- 2. Lo cobrado en otra sucursal apunta a la copia de esa sucursal (misma clave).
UPDATE fayxzvov_pos.payment p
JOIN fayxzvov_pos.payment_method m ON m.id = p.payment_method_id AND m.company_id = @company_id AND m.branch_id IS NULL
JOIN fayxzvov_pos.payment_method c ON c.company_id = @company_id AND c.branch_id = p.branch_id AND c.code = m.code
SET p.payment_method_id = c.id, p.updated_at = p.updated_at
WHERE p.branch_id <> @main;

UPDATE fayxzvov_pos.turn_payment tp
JOIN fayxzvov_pos.turn t           ON t.id = tp.turn_id
JOIN fayxzvov_pos.payment_method m ON m.id = tp.payment_method_id AND m.company_id = @company_id AND m.branch_id IS NULL
JOIN fayxzvov_pos.payment_method c ON c.company_id = @company_id AND c.branch_id = t.branch_id AND c.code = m.code
SET tp.payment_method_id = c.id, tp.updated_at = tp.updated_at
WHERE t.branch_id <> @main;

UPDATE fayxzvov_pos.daily_closure_payment dp
JOIN fayxzvov_pos.daily_closure d  ON d.id = dp.daily_closure_id
JOIN fayxzvov_pos.payment_method m ON m.id = dp.payment_method_id AND m.company_id = @company_id AND m.branch_id IS NULL
JOIN fayxzvov_pos.payment_method c ON c.company_id = @company_id AND c.branch_id = d.branch_id AND c.code = m.code
SET dp.payment_method_id = c.id, dp.updated_at = dp.updated_at
WHERE d.branch_id <> @main;

UPDATE fayxzvov_pos.receivable r
JOIN fayxzvov_pos.payment_method m ON m.id = r.payment_method_id AND m.company_id = @company_id AND m.branch_id IS NULL
JOIN fayxzvov_pos.payment_method c ON c.company_id = @company_id AND c.branch_id = r.branch_id AND c.code = m.code
SET r.payment_method_id = c.id, r.updated_at = r.updated_at
WHERE r.branch_id <> @main;

UPDATE fayxzvov_pos.customer_receipt x
JOIN fayxzvov_pos.payment_method m ON m.id = x.payment_method_id AND m.company_id = @company_id AND m.branch_id IS NULL
JOIN fayxzvov_pos.payment_method c ON c.company_id = @company_id AND c.branch_id = x.branch_id AND c.code = m.code
SET x.payment_method_id = c.id, x.updated_at = x.updated_at
WHERE x.branch_id <> @main;

-- 3. Las base vuelven a la Matriz.
UPDATE fayxzvov_pos.payment_method
SET branch_id = @main
WHERE company_id = @company_id
    AND branch_id IS NULL
    AND @main IS NOT NULL;

COMMIT;

-- Comprobacion: cada sucursal de Reginas con sus formas.
SELECT pm.id, pm.name, pm.code, pm.sort, pm.branch_id, b.name AS sucursal, pm.is_visible, pm.active
FROM fayxzvov_pos.payment_method pm
LEFT JOIN fayxzvov_app.branches b ON b.id = pm.branch_id
WHERE pm.company_id = @company_id
ORDER BY pm.branch_id, pm.sort, pm.id;
