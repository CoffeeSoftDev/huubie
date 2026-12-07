-- =============================================================================
-- Ventas › crédito, apartado y cuenta pendiente (plan-ventas-saldo.html)
-- Fecha:     29/11/2026
-- BD:        la del .env de pro (DB_NAME, hoy fayxzvov_app) + fayxzvov_pos
-- Rollback:  2026-11-29_ventas-saldo-rollback.sql
--
-- Tres cambios:
--
--   1) fayxzvov_pos.branch_setting  (tabla nueva, una fila por sucursal)
--        layaway_min_percent   anticipo mínimo de un apartado, % del total.
--                              Sin fila = 30 (lo mismo que el DEFAULT).
--                              Se edita en Catálogo › Métodos de pago.
--
--   2) fayxzvov_pos.receivable.due_date  DATE NULL
--        Fecha de pago de una cuenta pendiente. Es opcional: NULL = sin fecha.
--
--   3) Casilla «Dejar cuenta pendiente» de pos-ventas (Configuración › Roles)
--        code              sección      se da a
--        dejar-pendiente   pos-ventas   roles Dueño (code dueno / owner)
--      El Dueño decide después a qué otros roles se la da. El dueño de la
--      cuenta y root la traen siempre (Permission::actions).
--
-- El apartado no necesita columnas: es una venta V con delivery_status 0 y la
-- fecha para recoger en sale.delivery_date (las dos ya existen).
--
-- Se puede volver a correr: cada paso revisa antes si ya está.
-- IMPORTANTE: correr ANTES de subir el código. Sin branch_setting fallan la
-- pestaña Métodos de pago y el cobro de Ventas.
-- =============================================================================

SET NAMES utf8mb4;

-- -- 1) Configuración de Ventas por sucursal --

CREATE TABLE IF NOT EXISTS fayxzvov_pos.branch_setting (
    branch_id            INT          NOT NULL COMMENT 'sucursal (fayxzvov_app.branches)',
    layaway_min_percent  DECIMAL(5,2) NOT NULL DEFAULT 30.00 COMMENT 'anticipo mínimo de un apartado, % del total',
    created_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (branch_id),
    CONSTRAINT branch_setting_ibfk_1 FOREIGN KEY (branch_id)
        REFERENCES fayxzvov_app.branches (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Reglas de Ventas por sucursal; sin fila = valores por defecto';

-- -- 2) Fecha de pago (opcional) de una cuenta pendiente --

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_pos' AND TABLE_NAME = 'receivable' AND COLUMN_NAME = 'due_date') > 0, 'DO 0',
              "ALTER TABLE fayxzvov_pos.receivable
                   ADD COLUMN due_date DATE NULL DEFAULT NULL COMMENT 'fecha de pago de una cuenta pendiente; NULL = sin fecha' AFTER paid_at");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- -- 3) Casilla «Dejar cuenta pendiente» --

INSERT INTO type_permissions (name, code, `order`, created_at, is_active)
SELECT 'Dejar cuenta pendiente', 'dejar-pendiente', NULL, NOW(), 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM type_permissions x WHERE x.code = 'dejar-pendiente');

INSERT INTO permissions (type_permission_id, section_id, is_active, created_at)
SELECT tp.id, s.id, 1, NOW()
FROM sections s
INNER JOIN type_permissions tp ON tp.code = 'dejar-pendiente'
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
        INNER JOIN type_permissions tp ON tp.id = p.type_permission_id AND tp.code = ''dejar-pendiente''
        SET p.description = ''Deja una venta a deber sin crédito autorizado y sin tope. El cliente se lleva el producto y paga con abonos.''
        WHERE p.description IS NULL OR p.description = ''''');
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;

INSERT INTO permissions_roles (permission_id, role_id)
SELECT pn.id, r.id
FROM roles r
INNER JOIN sections s          ON s.code = 'pos-ventas'
INNER JOIN type_permissions tn ON tn.code = 'dejar-pendiente'
INNER JOIN permissions pn      ON pn.section_id = s.id AND pn.type_permission_id = tn.id
WHERE r.code IN ('dueno', 'owner')
  AND NOT EXISTS (
      SELECT 1 FROM permissions_roles x
      WHERE x.permission_id = pn.id AND x.role_id = r.id
  );

-- -- Comprobacion --

SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, COLUMN_DEFAULT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = 'fayxzvov_pos'
  AND ((TABLE_NAME = 'branch_setting') OR (TABLE_NAME = 'receivable' AND COLUMN_NAME = 'due_date'))
ORDER BY TABLE_NAME, ORDINAL_POSITION;

SELECT s.code AS seccion, tp.code AS accion, r.id AS role_id, r.name AS rol
FROM sections s
INNER JOIN permissions p        ON p.section_id = s.id
INNER JOIN type_permissions tp  ON tp.id = p.type_permission_id
LEFT JOIN permissions_roles pr  ON pr.permission_id = p.id
LEFT JOIN roles r               ON r.id = pr.role_id
WHERE tp.code = 'dejar-pendiente'
ORDER BY r.id;
