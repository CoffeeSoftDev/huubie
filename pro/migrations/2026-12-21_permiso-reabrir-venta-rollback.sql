-- =============================================================================
-- Rollback de 2026-12-21_permiso-reabrir-venta.sql
-- BD: la del .env de pro (DB_NAME, hoy fayxzvov_app)
--
-- Correr DESPUÉS de regresar el código: con el código nuevo y sin este
-- permiso, solo el dueño de la cuenta y root pueden reabrir ventas.
-- =============================================================================

SET NAMES utf8mb4;

DELETE pr
FROM permissions_roles pr
INNER JOIN permissions p       ON p.id = pr.permission_id
INNER JOIN type_permissions tp ON tp.id = p.type_permission_id
WHERE tp.code = 'reabrir-venta';

DELETE p
FROM permissions p
INNER JOIN type_permissions tp ON tp.id = p.type_permission_id
WHERE tp.code = 'reabrir-venta';

DELETE FROM type_permissions WHERE code = 'reabrir-venta';

-- -- Comprobacion: sin filas --

SELECT tp.code, COUNT(p.id) AS permisos
FROM type_permissions tp
LEFT JOIN permissions p ON p.type_permission_id = tp.id
WHERE tp.code = 'reabrir-venta'
GROUP BY tp.code;
