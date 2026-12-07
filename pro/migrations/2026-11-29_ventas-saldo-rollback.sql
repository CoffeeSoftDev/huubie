-- =============================================================================
-- Rollback de 2026-11-29_ventas-saldo.sql
-- BD: la del .env de pro (DB_NAME, hoy fayxzvov_app) + fayxzvov_pos
--
-- Correr DESPUÉS de regresar el código: el código nuevo lee branch_setting
-- y la casilla 'dejar-pendiente'.
-- Borra el anticipo mínimo que cada sucursal haya guardado y las fechas de
-- pago de las cuentas pendientes.
-- =============================================================================

SET NAMES utf8mb4;

-- 3) Casilla
DELETE pr
FROM permissions_roles pr
INNER JOIN permissions p       ON p.id = pr.permission_id
INNER JOIN type_permissions tp ON tp.id = p.type_permission_id
WHERE tp.code = 'dejar-pendiente';

DELETE p
FROM permissions p
INNER JOIN type_permissions tp ON tp.id = p.type_permission_id
WHERE tp.code = 'dejar-pendiente';

DELETE FROM type_permissions WHERE code = 'dejar-pendiente';

-- 2) Fecha de pago
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_pos' AND TABLE_NAME = 'receivable' AND COLUMN_NAME = 'due_date') = 0, 'DO 0',
              'ALTER TABLE fayxzvov_pos.receivable DROP COLUMN due_date');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- 1) Configuración por sucursal
DROP TABLE IF EXISTS fayxzvov_pos.branch_setting;

-- -- Comprobacion: sin filas --

SELECT TABLE_NAME, COLUMN_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = 'fayxzvov_pos'
  AND ((TABLE_NAME = 'branch_setting') OR (TABLE_NAME = 'receivable' AND COLUMN_NAME = 'due_date'));

SELECT tp.code, COUNT(p.id) AS permisos
FROM type_permissions tp
LEFT JOIN permissions p ON p.type_permission_id = tp.id
WHERE tp.code = 'dejar-pendiente'
GROUP BY tp.code;
