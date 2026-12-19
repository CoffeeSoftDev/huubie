-- =============================================================================
-- Roles: niveles de poder, jerarquía y acciones críticas
-- Fecha:     19/12/2026
-- BD:        la del .env de pro (DB_NAME, hoy fayxzvov_app)
-- Rollback:  2026-12-19_roles-niveles-acciones-criticas-rollback.sql
-- Plan:      pro/docs/message.txt (jerarquía de roles y niveles de poder)
--
-- 1) role_levels: los niveles de poder. Menor número, más autoridad.
--      0 Root         de Huubie (company_id NULL). El cliente no lo ve.
--      1 Propietario  de Huubie (company_id NULL). Inamovible.
--      2 en adelante  los crea cada empresa (company_id).
-- 2) roles.level_id, roles.parent_id (reporta a) y roles.peer_id (mismo poder
--    que). root queda en el nivel 0; el Dueño (owner y dueno), en el 1.
-- 3) critical_actions: las acciones que piden un segundo visto bueno. Las de
--    Huubie (company_id NULL, con code) y las que agregue cada empresa.
-- 4) critical_action_rules: lo que cada empresa decidió de cada acción (nivel
--    mínimo, si pide contraseña, si está activa). Sin fila: Propietario, pide
--    contraseña y activa.
-- 5) company_security: la contraseña de seguridad de cada empresa (hash).
--
-- Se puede volver a correr: no duplica nada.
-- El orden con el código da igual: sin roles.level_id, Configuración › Roles
-- trabaja como antes y las pestañas nuevas avisan que falta esta migración.
-- =============================================================================

SET NAMES utf8mb4;

-- 1) Niveles de poder.
CREATE TABLE IF NOT EXISTS role_levels (
    id          INT          NOT NULL AUTO_INCREMENT,
    company_id  INT          NULL,
    power       SMALLINT     NOT NULL,
    name        VARCHAR(60)  NOT NULL,
    color       CHAR(7)      NOT NULL DEFAULT '#64748B',
    description VARCHAR(160) NULL,
    is_active   TINYINT      NOT NULL DEFAULT 1,
    created_at  DATETIME     NULL,
    PRIMARY KEY (id),
    KEY idx_role_levels_company (company_id, power)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO role_levels (company_id, power, name, color, description, is_active, created_at)
SELECT NULL, 0, 'Root', '#111827', 'El de Huubie: puede todo. El cliente no lo ve.', 1, NOW()
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM role_levels WHERE company_id IS NULL AND power = 0);

INSERT INTO role_levels (company_id, power, name, color, description, is_active, created_at)
SELECT NULL, 1, 'Propietario', '#D97706', 'El dueño de la empresa, quien paga Huubie. No se mueve.', 1, NOW()
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM role_levels WHERE company_id IS NULL AND power = 1);

-- 2) Las columnas de roles (si no existen).
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'roles' AND COLUMN_NAME = 'level_id');
SET @sql := IF(@has = 0, 'ALTER TABLE roles ADD COLUMN level_id INT NULL AFTER company_id', 'SELECT ''roles.level_id ya existe'' AS aviso');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'roles' AND COLUMN_NAME = 'parent_id');
SET @sql := IF(@has = 0, 'ALTER TABLE roles ADD COLUMN parent_id INT NULL AFTER level_id', 'SELECT ''roles.parent_id ya existe'' AS aviso');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'roles' AND COLUMN_NAME = 'peer_id');
SET @sql := IF(@has = 0, 'ALTER TABLE roles ADD COLUMN peer_id INT NULL AFTER parent_id', 'SELECT ''roles.peer_id ya existe'' AS aviso');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- root al 0; el Dueño (de Huubie y el que trae la empresa de antes) al 1.
UPDATE roles r
INNER JOIN role_levels l ON l.company_id IS NULL AND l.power = 0
SET r.level_id = l.id
WHERE r.code = 'root' AND r.level_id IS NULL;

UPDATE roles r
INNER JOIN role_levels l ON l.company_id IS NULL AND l.power = 1
SET r.level_id = l.id
WHERE r.code IN ('owner', 'dueno') AND r.level_id IS NULL;

-- 3) Acciones críticas.
CREATE TABLE IF NOT EXISTS critical_actions (
    id             INT          NOT NULL AUTO_INCREMENT,
    company_id     INT          NULL,
    code           VARCHAR(60)  NULL,
    name           VARCHAR(100) NOT NULL,
    description    VARCHAR(160) NULL,
    module_id      INT          NULL,
    needs_password TINYINT      NOT NULL DEFAULT 1,
    is_active      TINYINT      NOT NULL DEFAULT 1,
    created_at     DATETIME     NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_critical_actions_code (code),
    KEY idx_critical_actions_company (company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Las de Huubie, por code (los ids de módulo cambian de una base a otra).
INSERT INTO critical_actions (company_id, code, name, description, module_id, needs_password, is_active, created_at)
SELECT NULL, t.code, t.name, t.txt, m.id, 1, 1, NOW()
FROM (
              SELECT 'pedido-editar-pagado'   AS code, 'Editar un pedido ya pagado'   AS name, 'Cambiar productos, precios o entrega de un pedido que ya se cobró completo.' AS txt, 'pedidos' AS module
    UNION ALL SELECT 'pedido-cancelar-pagado', 'Cancelar un pedido con pagos', 'Anular un pedido que ya tiene anticipo o pago.',               'pedidos'
    UNION ALL SELECT 'venta-cancelar',         'Cancelar una venta cobrada',   'Anular una venta de mostrador que ya se cobró.',               'pedidos'
    UNION ALL SELECT 'pago-borrar',            'Borrar un pago',               'Quitar un cobro registrado en un pedido o en una venta.',      'pedidos'
    UNION ALL SELECT 'turno-reabrir',          'Reabrir un turno cerrado',     'Volver a abrir un turno de caja que ya se cerró.',             'pedidos'
    UNION ALL SELECT 'stock-ajustar',          'Ajustar existencias',          'Fijar el stock a mano o desde un conteo físico.',             'inventarios'
    UNION ALL SELECT 'roles-permisos',         'Cambiar permisos de un rol',   'Marcar o quitar lo que deja hacer un rol.',                    NULL
) t
LEFT JOIN modules m ON m.code = t.module
WHERE NOT EXISTS (SELECT 1 FROM critical_actions a WHERE a.code = t.code);

-- 4) Lo que decidió cada empresa.
CREATE TABLE IF NOT EXISTS critical_action_rules (
    company_id     INT      NOT NULL,
    action_id      INT      NOT NULL,
    min_level_id   INT      NOT NULL,
    needs_password TINYINT  NOT NULL DEFAULT 1,
    is_active      TINYINT  NOT NULL DEFAULT 1,
    updated_at     DATETIME NULL,
    updated_by     INT      NULL,
    PRIMARY KEY (company_id, action_id),
    KEY idx_critical_action_rules_level (min_level_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5) La contraseña de seguridad de la empresa.
CREATE TABLE IF NOT EXISTS company_security (
    company_id    INT          NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    updated_at    DATETIME     NULL,
    updated_by    INT          NULL,
    PRIMARY KEY (company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -- Comprobacion --

-- a) Niveles de Huubie: 2 filas (0 Root, 1 Propietario).
SELECT id, power, name FROM role_levels WHERE company_id IS NULL ORDER BY power;

-- b) Roles con nivel: root en 0; owner y dueno en 1.
SELECT r.id, r.code, r.name, r.company_id, l.power
FROM roles r
LEFT JOIN role_levels l ON l.id = r.level_id
WHERE r.level_id IS NOT NULL
ORDER BY l.power, r.id;

-- c) Acciones de Huubie: 7 filas.
SELECT a.id, a.code, a.name, m.code AS modulo
FROM critical_actions a
LEFT JOIN modules m ON m.id = a.module_id
WHERE a.company_id IS NULL
ORDER BY a.id;
