-- =============================================================================
-- Configuración › Impresoras: permiso «Configurar impresoras de la PC»
-- Fecha:     16/12/2026
-- BD:        la del .env de pro (DB_NAME, hoy fayxzvov_app)
-- Rollback:  2026-12-16_permiso-impresoras-rollback.sql
--
-- Huubie Impresión (impresion/ en el repo) imprime los tickets y el Corte Z
-- sin vista previa, cada uno en su impresora. Qué impresora va con cada tipo
-- se elige en Configuración › Impresoras, y solo la ve quien tiene esta
-- casilla: el Supervisor entra a Configuración y ve SOLO esa pestaña (el
-- dueño ve todo, como siempre).
-- Constantes en core/security/_Permission.php: PRINTERS_SECTION y
-- PRINTERS_SETUP (Permission::printers). La revisan app/configuracion
-- (página y ctrl) y auth/ctrl/ctrl-nav.php (el enlace a Configuración).
--
--   code                    sección      se da a
--   configurar-impresoras   pos-ventas   roles Dueño (dueno / owner) y Supervisor (supervisor)
--
-- El Dueño decide después en Configuración › Roles a qué otro rol se la da.
-- El dueño de la cuenta y root la traen siempre (Permission::actions).
--
-- Se puede volver a correr: busca por code y no duplica.
-- IMPORTANTE: correr ANTES de subir el código. Sin el permiso, el Supervisor
-- no ve Configuración › Impresoras (el dueño sí).
-- =============================================================================

SET NAMES utf8mb4;

-- 1) La acción (si no existe). order NULL: va después de Imprimir.
INSERT INTO type_permissions (name, code, `order`, created_at, is_active)
SELECT 'Configurar impresoras de la PC', 'configurar-impresoras', NULL, NOW(), 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM type_permissions x WHERE x.code = 'configurar-impresoras');

-- 2) En Ventas, con su descripción para Configuración › Roles.
INSERT INTO permissions (type_permission_id, section_id, is_active, created_at)
SELECT tp.id, s.id, 1, NOW()
FROM sections s
INNER JOIN type_permissions tp ON tp.code = 'configurar-impresoras'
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
        INNER JOIN type_permissions tp ON tp.id = p.type_permission_id AND tp.code = ''configurar-impresoras''
        SET p.description = ''Entra a Configuración › Impresoras: elige en qué impresora de la PC salen los tickets y las hojas (Huubie Impresión) y si se imprime sin vista previa.''
        WHERE p.description IS NULL OR p.description = ''''');
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;

-- 3) A los roles Dueño y Supervisor.
INSERT INTO permissions_roles (permission_id, role_id)
SELECT pn.id, r.id
FROM roles r
INNER JOIN sections s          ON s.code = 'pos-ventas'
INNER JOIN type_permissions tn ON tn.code = 'configurar-impresoras'
INNER JOIN permissions pn      ON pn.section_id = s.id AND pn.type_permission_id = tn.id
WHERE r.code IN ('dueno', 'owner', 'supervisor')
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
WHERE tp.code = 'configurar-impresoras'
ORDER BY r.id;
