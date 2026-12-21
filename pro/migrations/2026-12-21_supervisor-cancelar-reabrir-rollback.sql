-- =============================================================================
-- Rollback de 2026-12-21_supervisor-cancelar-reabrir.sql
-- BD: la del .env de pro (DB_NAME, hoy fayxzvov_app)
--
-- Quita al rol Supervisor «Cancelar venta» y «Reabrir venta». Las casillas
-- siguen y el Dueño las conserva.
-- =============================================================================

SET NAMES utf8mb4;

DELETE pr
FROM permissions_roles pr
INNER JOIN roles r             ON r.id = pr.role_id AND r.code = 'supervisor'
INNER JOIN permissions p       ON p.id = pr.permission_id
INNER JOIN sections s          ON s.id = p.section_id AND s.code = 'pos-ventas'
INNER JOIN type_permissions tp ON tp.id = p.type_permission_id AND tp.code IN ('cancelar-venta', 'reabrir-venta');

-- -- Comprobacion: el Supervisor ya no sale --

SELECT tp.code AS accion, r.id AS role_id, r.name AS rol
FROM permissions p
INNER JOIN sections s           ON s.id = p.section_id AND s.code = 'pos-ventas'
INNER JOIN type_permissions tp  ON tp.id = p.type_permission_id AND tp.code IN ('cancelar-venta', 'reabrir-venta')
LEFT JOIN permissions_roles pr  ON pr.permission_id = p.id
LEFT JOIN roles r               ON r.id = pr.role_id
ORDER BY tp.code, r.id;
