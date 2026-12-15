-- =============================================================================
-- Lealtad › Tipos de tarjeta: el administrador de tipos (los moldes con que
-- nace una tarjeta) como su propia seccion del modulo Lealtad
-- Fecha:     13/12/2026
-- BD:        la del .env de pro (DB_NAME, hoy fayxzvov_app); la tabla nueva va
--            en fayxzvov_crm (con prefijo)
-- Requiere:  2026-12-13_lealtad-clientes.sql (Lealtad con Mis tarjetas,
--            Clientes y Programa)
-- Rollback:  2026-12-13_lealtad-tipos-rollback.sql
--
-- Antes:   «Nueva tarjeta» (Mis tarjetas) mostraba siempre las mismas 4 formas
--          de premiar (Descuento, Puntos, Sellos, Niveles).
-- Despues: cada empresa administra sus tipos en Lealtad › Tipos de tarjeta:
--          nombre, como premia, con que porcentaje arranca y su color. «Nueva
--          tarjeta» muestra primero los tipos activos y la tarjeta nace con
--          lo del tipo (se ajusta en los pasos siguientes).
--
--   card_template.kind     discount | points | stamps | levels
--   card_template.percent  el % de descuento o de puntos con que arranca la
--                          tarjeta (NULL en sellos y niveles)
--   card_template.color    #RRGGBB; con niveles, el color del primer nivel
--   card_template.branch_id la sucursal de alta: el tipo es de TODA la
--                          empresa (como card_type)
--
-- Datos: cada empresa arranca con los 4 de ejemplo que ya enseñaba el
-- asistente (Empleados en azul Varoch, Monedero, Café Lover en naranja y
-- Cliente VIP en vino). Solo si la empresa aun no tiene tipos.
--
-- Menu: Lealtad queda Mis tarjetas 1, Tipos de tarjeta 2, Clientes 3,
-- Programa 4. Permisos show, create y update: cada rol que hoy los tiene en
-- Mis tarjetas (pos-puntos) recibe los mismos. El Dueño los tiene sin filas.
--
-- Se puede volver a correr. IMPORTANTE: correr ANTES de subir el codigo.
-- =============================================================================

-- 1) La tabla de los tipos.
CREATE TABLE IF NOT EXISTS fayxzvov_crm.card_template (
    id          INT(11)      NOT NULL AUTO_INCREMENT,
    branch_id   INT(11)      NOT NULL COMMENT 'sucursal de alta; el tipo es de toda la empresa',
    name        VARCHAR(80)  NOT NULL,
    kind        VARCHAR(10)  NOT NULL COMMENT 'discount | points | stamps | levels',
    percent     DECIMAL(5,2) NULL DEFAULT NULL COMMENT '% de descuento o de puntos con que arranca; NULL en sellos y niveles',
    color       CHAR(7)      NOT NULL COMMENT '#RRGGBB',
    active      TINYINT(4)   NOT NULL DEFAULT 1,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_card_template_branch (branch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 2) Los 4 de ejemplo para cada empresa que aun no tenga tipos (en su primera sucursal).
INSERT INTO fayxzvov_crm.card_template (branch_id, name, kind, percent, color, active, created_at)
SELECT b.branch_id, s.name, s.kind, s.percent, s.color, 1, NOW()
FROM (SELECT company_id, MIN(id) AS branch_id FROM branches GROUP BY company_id) b
CROSS JOIN (
    SELECT 1 AS n, 'Empleados' AS name, 'discount' AS kind, 20 AS percent, '#003360' AS color
    UNION ALL SELECT 2, 'Monedero',    'points',   5,    '#0891B2'
    UNION ALL SELECT 3, 'Café Lover',  'stamps',   NULL, '#EA580C'
    UNION ALL SELECT 4, 'Cliente VIP', 'levels',   NULL, '#881337'
) s
WHERE NOT EXISTS (
    SELECT 1
    FROM fayxzvov_crm.card_template t
    INNER JOIN branches tb ON tb.id = t.branch_id
    WHERE tb.company_id = b.company_id
)
ORDER BY b.company_id, s.n;

-- 3) Clientes y Programa bajan uno para dejar el 2 a Tipos de tarjeta.
UPDATE sections SET orden = 3 WHERE code = 'lealtad-clientes';
UPDATE sections SET orden = 4 WHERE code = 'lealtad-programa';

-- 4) La seccion, en Lealtad, despues de Mis tarjetas.
INSERT INTO sections (name, code, icon, route, orden, module_id, submodule_id, is_active, created_at)
SELECT 'Tipos de tarjeta', 'lealtad-tipos', 'layers', 'app/lealtad/tipos.php', 2, m.id, NULL, 1, NOW()
FROM modules m
WHERE m.code = 'lealtad'
  AND NOT EXISTS (SELECT 1 FROM sections s WHERE s.code = 'lealtad-tipos');

-- 5) Sus permisos: ver, crear y cambiar (cambiar tambien activa, desactiva y borra).
INSERT INTO permissions (type_permission_id, section_id, is_active, created_at)
SELECT tp.id, s.id, 1, NOW()
FROM sections s
INNER JOIN type_permissions tp ON tp.code IN ('show', 'create', 'update')
WHERE s.code = 'lealtad-tipos'
  AND NOT EXISTS (
      SELECT 1 FROM permissions p
      WHERE p.section_id = s.id AND p.type_permission_id = tp.id
  );

-- 6) Los mismos roles que hoy tienen show / create / update en Mis tarjetas.
INSERT INTO permissions_roles (permission_id, role_id)
SELECT pn.id, pr.role_id
FROM sections so
INNER JOIN permissions po       ON po.section_id = so.id
INNER JOIN permissions_roles pr ON pr.permission_id = po.id
INNER JOIN sections sn          ON sn.code = 'lealtad-tipos'
INNER JOIN permissions pn       ON pn.section_id = sn.id AND pn.type_permission_id = po.type_permission_id
INNER JOIN type_permissions tp  ON tp.id = po.type_permission_id AND tp.code IN ('show', 'create', 'update')
WHERE so.code = 'pos-puntos'
  AND NOT EXISTS (
      SELECT 1 FROM permissions_roles x
      WHERE x.permission_id = pn.id AND x.role_id = pr.role_id
  );

-- Comprobacion: Lealtad en orden, quien tiene Tipos y los tipos por empresa.
SELECT s.orden, s.code, s.name, s.route, s.icon
FROM sections s
INNER JOIN modules m ON m.id = s.module_id AND m.code = 'lealtad'
ORDER BY s.orden, s.id;

SELECT r.id AS role_id, r.name AS role, tp.code AS permiso
FROM permissions_roles pr
INNER JOIN permissions p       ON p.id = pr.permission_id
INNER JOIN sections s          ON s.id = p.section_id AND s.code = 'lealtad-tipos'
INNER JOIN type_permissions tp ON tp.id = p.type_permission_id
INNER JOIN roles r             ON r.id = pr.role_id
ORDER BY r.id, tp.id;

SELECT b.company_id, COUNT(*) AS tipos
FROM fayxzvov_crm.card_template t
INNER JOIN branches b ON b.id = t.branch_id
GROUP BY b.company_id;
