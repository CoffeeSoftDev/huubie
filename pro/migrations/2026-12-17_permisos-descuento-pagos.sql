-- =============================================================================
-- Pedidos (pos-pedidos): quién descuenta, quita pagos, cambia formas de pago
-- y reabre turnos
-- Fecha:     17/12/2026
-- BD:        la del .env de pro (DB_NAME, hoy fayxzvov_app)
-- Rollback:  2026-12-17_permisos-descuento-pagos-rollback.sql
--
-- Lista «POS › Pedidos TPV» del usuario:
--   Aplicar descuento        Dueño y Supervisor      casilla NUEVA aplicar-descuento
--   Editar descuento         Dueño                   casilla NUEVA editar-descuento
--                                                   (cambiar o quitar el que ya tiene el pedido)
--   Quitar un pago           Dueño y Supervisor      casilla delete de Pedidos (ya la tenían)
--   Cambiar forma de pago    Dueño, Supervisor y     cambiar-forma-pago: se le da al Cajero
--                            Cajero, con contraseña  (la contraseña la pide el código)
--   Reabrir/recalcular turno Dueño y root            reabrir-turno: se le quita al Supervisor
--                                                   (también deja de «Corregir turno», misma casilla)
--   Eliminar pedido          Dueño y root            sin casilla: lo decide el código (deleteRole)
--
-- Constantes en app/order/ctrl/core-order.php: APPLY_DISCOUNT, EDIT_DISCOUNT,
-- PAY_METHOD, TURN_FIX. El dueño de la cuenta y root traen todas siempre
-- (Permission::actions). Lo que se agrega o se quita a un rol queda en
-- rollback_20261217_permisos para poder regresarlo tal cual.
--
-- Se puede volver a correr: busca por code y no duplica.
-- IMPORTANTE: correr ANTES de subir el código. Sin las casillas nuevas nadie
-- (salvo el dueño de la cuenta y root) podría aplicar ni cambiar descuentos.
-- =============================================================================

SET NAMES utf8mb4;

-- 0) Respaldo de lo que cambia en permissions_roles.
CREATE TABLE IF NOT EXISTS rollback_20261217_permisos (
    permission_id INT(11)     NOT NULL,
    role_id       INT(11)     NOT NULL,
    action        VARCHAR(10) NOT NULL,   -- added | removed
    PRIMARY KEY (permission_id, role_id, action)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 1) Las dos acciones nuevas (si no existen). order NULL: van después de las básicas.
INSERT INTO type_permissions (name, code, `order`, created_at, is_active)
SELECT 'Aplicar descuento', 'aplicar-descuento', NULL, NOW(), 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM type_permissions x WHERE x.code = 'aplicar-descuento');

INSERT INTO type_permissions (name, code, `order`, created_at, is_active)
SELECT 'Editar descuento', 'editar-descuento', NULL, NOW(), 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM type_permissions x WHERE x.code = 'editar-descuento');

-- 2) En Pedidos.
INSERT INTO permissions (type_permission_id, section_id, is_active, created_at)
SELECT tp.id, s.id, 1, NOW()
FROM sections s
INNER JOIN type_permissions tp ON tp.code IN ('aplicar-descuento', 'editar-descuento')
WHERE s.code = 'pos-pedidos'
  AND NOT EXISTS (
      SELECT 1 FROM permissions p
      WHERE p.section_id = s.id AND p.type_permission_id = tp.id
  );

-- 3) Qué hace cada una (Configuración › Roles), si existe la columna.
SET @has := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'permissions' AND COLUMN_NAME = 'description'
);

SET @sql := IF(@has = 0,
    'SELECT ''permissions.description no existe: sin textos'' AS aviso',
    'UPDATE permissions p
        INNER JOIN sections s          ON s.id = p.section_id AND s.code = ''pos-pedidos''
        INNER JOIN type_permissions tp ON tp.id = p.type_permission_id
        SET p.description = CASE tp.code
            WHEN ''aplicar-descuento''  THEN ''Aplica un descuento al cobrar un pedido, con su motivo y tope.''
            WHEN ''editar-descuento''   THEN ''Cambia o quita el descuento que ya tiene un pedido.''
            WHEN ''delete''             THEN ''Quita un pago de un pedido, con motivo. Eliminar el pedido es solo del Dueño y root.''
            WHEN ''cambiar-forma-pago'' THEN ''Corrige la forma de un cobro mientras su turno siga abierto; pide su contraseña.''
            WHEN ''reabrir-turno''      THEN ''Reabre, recalcula o corrige un turno cerrado.''
            ELSE p.description END
        WHERE tp.code IN (''aplicar-descuento'', ''editar-descuento'', ''delete'', ''cambiar-forma-pago'', ''reabrir-turno'')');
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;

-- 4) A quién se le da. Cada alta queda en el respaldo antes de hacerse.
--    Roles: Dueño = code dueno / owner; Supervisor = supervisor; Cajero = cashier (o el nombre Cajero/Cajera).

-- 4a) Aplicar descuento: Dueño y Supervisor.
INSERT IGNORE INTO rollback_20261217_permisos (permission_id, role_id, action)
SELECT pn.id, r.id, 'added'
FROM roles r
INNER JOIN sections s          ON s.code = 'pos-pedidos'
INNER JOIN type_permissions tn ON tn.code = 'aplicar-descuento'
INNER JOIN permissions pn      ON pn.section_id = s.id AND pn.type_permission_id = tn.id
WHERE r.code IN ('dueno', 'owner', 'supervisor')
  AND NOT EXISTS (SELECT 1 FROM permissions_roles x WHERE x.permission_id = pn.id AND x.role_id = r.id);

-- 4b) Editar descuento: Dueño.
INSERT IGNORE INTO rollback_20261217_permisos (permission_id, role_id, action)
SELECT pn.id, r.id, 'added'
FROM roles r
INNER JOIN sections s          ON s.code = 'pos-pedidos'
INNER JOIN type_permissions tn ON tn.code = 'editar-descuento'
INNER JOIN permissions pn      ON pn.section_id = s.id AND pn.type_permission_id = tn.id
WHERE r.code IN ('dueno', 'owner')
  AND NOT EXISTS (SELECT 1 FROM permissions_roles x WHERE x.permission_id = pn.id AND x.role_id = r.id);

-- 4c) Quitar un pago (delete): Dueño y Supervisor (ya la tienen; por si falta en alguno).
INSERT IGNORE INTO rollback_20261217_permisos (permission_id, role_id, action)
SELECT pn.id, r.id, 'added'
FROM roles r
INNER JOIN sections s          ON s.code = 'pos-pedidos'
INNER JOIN type_permissions tn ON tn.code = 'delete'
INNER JOIN permissions pn      ON pn.section_id = s.id AND pn.type_permission_id = tn.id
WHERE r.code IN ('dueno', 'owner', 'supervisor')
  AND NOT EXISTS (SELECT 1 FROM permissions_roles x WHERE x.permission_id = pn.id AND x.role_id = r.id);

-- 4d) Cambiar forma de pago: Dueño, Supervisor y Cajero.
INSERT IGNORE INTO rollback_20261217_permisos (permission_id, role_id, action)
SELECT pn.id, r.id, 'added'
FROM roles r
INNER JOIN sections s          ON s.code = 'pos-pedidos'
INNER JOIN type_permissions tn ON tn.code = 'cambiar-forma-pago'
INNER JOIN permissions pn      ON pn.section_id = s.id AND pn.type_permission_id = tn.id
WHERE (r.code IN ('dueno', 'owner', 'supervisor', 'cashier') OR r.name IN ('Cajero', 'Cajera'))
  AND NOT EXISTS (SELECT 1 FROM permissions_roles x WHERE x.permission_id = pn.id AND x.role_id = r.id);

INSERT INTO permissions_roles (permission_id, role_id)
SELECT b.permission_id, b.role_id
FROM rollback_20261217_permisos b
WHERE b.action = 'added'
  AND NOT EXISTS (SELECT 1 FROM permissions_roles x WHERE x.permission_id = b.permission_id AND x.role_id = b.role_id);

-- 5) Reabrir o recalcular turno: solo el Dueño (root la trae siempre). Se le quita a los demás roles.
INSERT IGNORE INTO rollback_20261217_permisos (permission_id, role_id, action)
SELECT pr.permission_id, pr.role_id, 'removed'
FROM permissions_roles pr
INNER JOIN permissions p       ON p.id = pr.permission_id
INNER JOIN sections s          ON s.id = p.section_id AND s.code = 'pos-pedidos'
INNER JOIN type_permissions tp ON tp.id = p.type_permission_id AND tp.code = 'reabrir-turno'
INNER JOIN roles r             ON r.id = pr.role_id
WHERE IFNULL(r.code, '') NOT IN ('dueno', 'owner', 'root');

DELETE pr
FROM permissions_roles pr
INNER JOIN rollback_20261217_permisos b ON b.permission_id = pr.permission_id AND b.role_id = pr.role_id AND b.action = 'removed';

-- -- Comprobacion --

SELECT tp.code AS accion, tp.name AS casilla, GROUP_CONCAT(CONCAT(r.id, ':', r.name) ORDER BY r.id SEPARATOR ', ') AS roles
FROM sections s
INNER JOIN permissions p        ON p.section_id = s.id
INNER JOIN type_permissions tp  ON tp.id = p.type_permission_id
LEFT JOIN permissions_roles pr  ON pr.permission_id = p.id
LEFT JOIN roles r               ON r.id = pr.role_id
WHERE s.code = 'pos-pedidos'
  AND tp.code IN ('aplicar-descuento', 'editar-descuento', 'delete', 'cambiar-forma-pago', 'reabrir-turno')
GROUP BY tp.code, tp.name;
