-- =============================================================================
-- Rollback de 2026-12-17_permisos-descuento-pagos.sql
-- BD: la del .env de pro (DB_NAME, hoy fayxzvov_app)
--
-- Correr DESPUÉS de regresar el código. Regresa los roles tal como estaban
-- (rollback_20261217_permisos) y borra las casillas aplicar-descuento y
-- editar-descuento. Los textos de las casillas viejas se quedan.
-- =============================================================================

SET NAMES utf8mb4;

-- 1) Lo que se quitó (reabrir-turno al Supervisor) vuelve.
INSERT INTO permissions_roles (permission_id, role_id)
SELECT b.permission_id, b.role_id
FROM rollback_20261217_permisos b
WHERE b.action = 'removed'
  AND NOT EXISTS (SELECT 1 FROM permissions_roles x WHERE x.permission_id = b.permission_id AND x.role_id = b.role_id);

-- 2) Lo que se dio (Cajero en cambiar-forma-pago y las altas de las nuevas) se quita.
DELETE pr
FROM permissions_roles pr
INNER JOIN rollback_20261217_permisos b ON b.permission_id = pr.permission_id AND b.role_id = pr.role_id AND b.action = 'added';

-- 3) Las dos casillas nuevas.
DELETE pr
FROM permissions_roles pr
INNER JOIN permissions p       ON p.id = pr.permission_id
INNER JOIN type_permissions tp ON tp.id = p.type_permission_id
WHERE tp.code IN ('aplicar-descuento', 'editar-descuento');

DELETE p
FROM permissions p
INNER JOIN type_permissions tp ON tp.id = p.type_permission_id
WHERE tp.code IN ('aplicar-descuento', 'editar-descuento');

DELETE FROM type_permissions WHERE code IN ('aplicar-descuento', 'editar-descuento');

DROP TABLE IF EXISTS rollback_20261217_permisos;

-- -- Comprobacion --

SELECT tp.code AS accion, GROUP_CONCAT(CONCAT(r.id, ':', r.name) ORDER BY r.id SEPARATOR ', ') AS roles
FROM sections s
INNER JOIN permissions p        ON p.section_id = s.id
INNER JOIN type_permissions tp  ON tp.id = p.type_permission_id
LEFT JOIN permissions_roles pr  ON pr.permission_id = p.id
LEFT JOIN roles r               ON r.id = pr.role_id
WHERE s.code = 'pos-pedidos'
  AND tp.code IN ('cambiar-forma-pago', 'reabrir-turno', 'delete')
GROUP BY tp.code;
