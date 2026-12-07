-- =============================================================================
-- Pedidos › Cierre de turno: permiso «Ver e imprimir el corte de turno»
-- Fecha:     29/11/2026
-- BD:        la del .env de pro (DB_NAME, hoy fayxzvov_app)
-- Rollback:  2026-11-29_permiso-imprimir-corte-turno-rollback.sql
--
-- La vista previa del corte (Resumido y Detallado) y el botón Imprimir del
-- módulo «Cierre de turno», con el turno abierto o ya cerrado. Sin este
-- permiso no se ven nunca (antes el Cajero los veía al cerrar).
-- Constante en core-order.php: TURN_PRINT.
--
--   code                   sección       se da a
--   imprimir-corte-turno   pos-pedidos   quien tiene 'cancel' en Pedidos (Dueño, Supervisor)
--
-- Con el turno abierto sigue pidiendo además «Ver corte del turno abierto»
-- (ver-corte-turno, 2026-11-29_permiso-corte-turno.sql). El dueño de la
-- cuenta y root lo traen siempre (Permission::actions).
--
-- Se puede volver a correr: busca por code y no duplica.
-- IMPORTANTE: correr ANTES de subir el código. Sin el permiso, el código nuevo
-- le esconde la vista previa y el Imprimir también a Dueño y Supervisor.
-- =============================================================================

SET NAMES utf8mb4;

-- 1) La acción (si no existe). order NULL: va después de Imprimir.
INSERT INTO type_permissions (name, code, `order`, created_at, is_active)
SELECT 'Ver e imprimir el corte de turno', 'imprimir-corte-turno', NULL, NOW(), 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM type_permissions x WHERE x.code = 'imprimir-corte-turno');

-- 2) En Pedidos, con su descripción para Configuración › Roles.
INSERT INTO permissions (type_permission_id, section_id, is_active, created_at)
SELECT tp.id, s.id, 1, NOW()
FROM sections s
INNER JOIN type_permissions tp ON tp.code = 'imprimir-corte-turno'
WHERE s.code = 'pos-pedidos'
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
        INNER JOIN sections s          ON s.id = p.section_id AND s.code = ''pos-pedidos''
        INNER JOIN type_permissions tp ON tp.id = p.type_permission_id AND tp.code = ''imprimir-corte-turno''
        SET p.description = ''Ve la vista previa del corte e Imprimir en Cierre de turno. Sin él, quien cierra no ve el corte.''
        WHERE p.description IS NULL OR p.description = ''''');
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;

-- 3) A los roles que hoy tienen 'cancel' en Pedidos.
INSERT INTO permissions_roles (permission_id, role_id)
SELECT DISTINCT pn.id, pr.role_id
FROM sections s
INNER JOIN type_permissions tc  ON tc.code = 'cancel'
INNER JOIN permissions pc       ON pc.section_id = s.id AND pc.type_permission_id = tc.id
INNER JOIN permissions_roles pr ON pr.permission_id = pc.id
INNER JOIN type_permissions tn  ON tn.code = 'imprimir-corte-turno'
INNER JOIN permissions pn       ON pn.section_id = s.id AND pn.type_permission_id = tn.id
WHERE s.code = 'pos-pedidos'
  AND NOT EXISTS (
      SELECT 1 FROM permissions_roles x
      WHERE x.permission_id = pn.id AND x.role_id = pr.role_id
  );

-- -- Comprobacion --

SELECT s.code AS seccion, tp.code AS accion, r.id AS role_id, r.name AS rol
FROM sections s
INNER JOIN permissions p        ON p.section_id = s.id
INNER JOIN type_permissions tp  ON tp.id = p.type_permission_id
LEFT JOIN permissions_roles pr  ON pr.permission_id = p.id
LEFT JOIN roles r               ON r.id = pr.role_id
WHERE tp.code = 'imprimir-corte-turno'
ORDER BY r.id;
