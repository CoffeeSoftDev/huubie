-- =============================================================================
-- Ventas › Lista de ventas: permiso «Cancelar venta»
-- Fecha:     08/12/2026
-- BD:        la del .env de pro (DB_NAME, hoy fayxzvov_app)
-- Rollback:  2026-12-08_permiso-cancelar-venta-rollback.sql
--
-- Cancelar una venta (o un apartado) desde la lista de ventas ya no cuelga de
-- 'cancel' de pos-ventas (Dueño y Supervisor): tiene su casilla y, antes de
-- abrir la ventana, pide la contraseña de quien cancela.
-- Constante en ctrl-historial.php: CANCEL_SALE.
--
--   code             sección      se da a
--   cancelar-venta   pos-ventas   roles Dueño (code dueno / owner)
--
-- El Dueño decide después en Configuración › Roles a qué otro rol se la da.
-- El dueño de la cuenta y root la traen siempre (Permission::actions).
-- 'cancel' de pos-ventas no cambia: sigue mandando en cobrar el saldo, quitar
-- pagos y descargar.
--
-- Se puede volver a correr: busca por code y no duplica.
-- IMPORTANTE: correr ANTES de subir el código. Sin el permiso, el código nuevo
-- no deja cancelar ventas a ningún rol.
-- =============================================================================

SET NAMES utf8mb4;

-- 1) La acción (si no existe). order NULL: va después de Imprimir.
INSERT INTO type_permissions (name, code, `order`, created_at, is_active)
SELECT 'Cancelar venta', 'cancelar-venta', NULL, NOW(), 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM type_permissions x WHERE x.code = 'cancelar-venta');

-- 2) En Ventas, con su descripción para Configuración › Roles.
INSERT INTO permissions (type_permission_id, section_id, is_active, created_at)
SELECT tp.id, s.id, 1, NOW()
FROM sections s
INNER JOIN type_permissions tp ON tp.code = 'cancelar-venta'
WHERE s.code = 'pos-ventas'
  AND NOT EXISTS (
      SELECT 1 FROM permissions p
      WHERE p.section_id = s.id AND p.type_permission_id = tp.id
  );

SET @has := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'permissions' AND COLUMN_NAME = 'description'
);
SET @sql := IF(@has = 0,
    'SELECT ''permissions.description no existe: sin texto'' AS aviso',
    'UPDATE permissions p
        INNER JOIN sections s          ON s.id = p.section_id AND s.code = ''pos-ventas''
        INNER JOIN type_permissions tp ON tp.id = p.type_permission_id AND tp.code = ''cancelar-venta''
        SET p.description = ''Cancela ventas y apartados desde la lista de ventas. Antes de abrir la ventana pide su contraseña.''
        WHERE p.description IS NULL OR p.description = ''''');
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;

-- 3) A los roles Dueño.
INSERT INTO permissions_roles (permission_id, role_id)
SELECT pn.id, r.id
FROM roles r
INNER JOIN sections s          ON s.code = 'pos-ventas'
INNER JOIN type_permissions tn ON tn.code = 'cancelar-venta'
INNER JOIN permissions pn      ON pn.section_id = s.id AND pn.type_permission_id = tn.id
WHERE r.code IN ('dueno', 'owner')
  AND NOT EXISTS (
      SELECT 1 FROM permissions_roles x
      WHERE x.permission_id = pn.id AND x.role_id = r.id
  );

-- -- Comprobacion --

SELECT s.code AS seccion, tp.code AS accion, tp.name AS casilla, r.id AS role_id, r.name AS rol
FROM sections s
INNER JOIN permissions p        ON p.section_id = s.id
INNER JOIN type_permissions tp  ON tp.id = p.type_permission_id
LEFT JOIN permissions_roles pr  ON pr.permission_id = p.id
LEFT JOIN roles r               ON r.id = pr.role_id
WHERE tp.code = 'cancelar-venta'
ORDER BY r.id;
