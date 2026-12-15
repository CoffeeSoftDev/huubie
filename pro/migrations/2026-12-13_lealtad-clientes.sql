-- =============================================================================
-- Lealtad › Clientes: la lista de tarjetas (la tabla de Tarjetas) pasa a ser
-- su propia seccion del modulo Lealtad, y Tarjetas se llama «Mis tarjetas»
-- Fecha:     13/12/2026
-- BD:        la del .env de pro (DB_NAME, hoy fayxzvov_app)
-- Requiere:  2026-11-18_lealtad-programa.sql (Lealtad con Tarjetas y Programa)
--            app/lealtad/clientes.php, src/js/clientes.js y ctrl/ctrl-clientes.php
--            ya subidos (y tarjetas.js / ctrl-tarjetas.php / programa.js del mismo dia)
-- Rollback:  2026-12-13_lealtad-clientes-rollback.sql
--
-- Antes:   Lealtad: Tarjetas 1 (tipos + lista de tarjetas), Programa 2
-- Despues: Lealtad: Mis tarjetas 1 (solo los tipos), Clientes 2 (la lista), Programa 3
--
-- Permisos: show, create y update (dar de alta tarjetas y clientes, editarlas,
-- activarlas). Cada rol que hoy los tiene en Tarjetas (pos-puntos) recibe los
-- mismos en Clientes: nadie pierde lo que ya veia. El Dueño (owner) los tiene
-- todos sin filas. El code pos-puntos NO cambia (Vender y el plan lo usan).
--
-- Solo filas de datos. Busca por code: se puede volver a correr.
-- =============================================================================

-- 1) Tarjetas se llama «Mis tarjetas» (los tipos de tarjeta, como en Rewardix).
UPDATE sections SET name = 'Mis tarjetas' WHERE code = 'pos-puntos';

-- 2) Programa baja al 3 para dejar el 2 a Clientes.
UPDATE sections SET orden = 3 WHERE code = 'lealtad-programa';

-- 3) La seccion Clientes, en Lealtad, despues de Mis tarjetas.
INSERT INTO sections (name, code, icon, route, orden, module_id, submodule_id, is_active, created_at)
SELECT 'Clientes', 'lealtad-clientes', 'users', 'app/lealtad/clientes.php', 2, m.id, NULL, 1, NOW()
FROM modules m
WHERE m.code = 'lealtad'
  AND NOT EXISTS (SELECT 1 FROM sections s WHERE s.code = 'lealtad-clientes');

-- 4) Sus permisos: ver, crear y cambiar.
INSERT INTO permissions (type_permission_id, section_id, is_active, created_at)
SELECT tp.id, s.id, 1, NOW()
FROM sections s
INNER JOIN type_permissions tp ON tp.code IN ('show', 'create', 'update')
WHERE s.code = 'lealtad-clientes'
  AND NOT EXISTS (
      SELECT 1 FROM permissions p
      WHERE p.section_id = s.id AND p.type_permission_id = tp.id
  );

-- 5) Los mismos roles que hoy tienen show / create / update en Tarjetas.
INSERT INTO permissions_roles (permission_id, role_id)
SELECT pn.id, pr.role_id
FROM sections so
INNER JOIN permissions po       ON po.section_id = so.id
INNER JOIN permissions_roles pr ON pr.permission_id = po.id
INNER JOIN sections sn          ON sn.code = 'lealtad-clientes'
INNER JOIN permissions pn       ON pn.section_id = sn.id AND pn.type_permission_id = po.type_permission_id
INNER JOIN type_permissions tp  ON tp.id = po.type_permission_id AND tp.code IN ('show', 'create', 'update')
WHERE so.code = 'pos-puntos'
  AND NOT EXISTS (
      SELECT 1 FROM permissions_roles x
      WHERE x.permission_id = pn.id AND x.role_id = pr.role_id
  );

-- Comprobacion: Lealtad en orden y quien tiene Clientes.
SELECT s.orden, s.code, s.name, s.route, s.icon
FROM sections s
INNER JOIN modules m ON m.id = s.module_id AND m.code = 'lealtad'
ORDER BY s.orden, s.id;

SELECT r.id AS role_id, r.name AS role, tp.code AS permiso
FROM permissions_roles pr
INNER JOIN permissions p       ON p.id = pr.permission_id
INNER JOIN sections s          ON s.id = p.section_id AND s.code = 'lealtad-clientes'
INNER JOIN type_permissions tp ON tp.id = p.type_permission_id
INNER JOIN roles r             ON r.id = pr.role_id
ORDER BY r.id, tp.id;
