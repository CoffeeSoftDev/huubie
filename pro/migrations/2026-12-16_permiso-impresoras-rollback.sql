-- =============================================================================
-- Rollback de 2026-12-16_permiso-impresoras.sql
-- BD: la del .env de pro (DB_NAME, hoy fayxzvov_app)
--
-- Correr DESPUÉS de regresar el código: con el código nuevo y sin este
-- permiso, el Supervisor no ve Configuración › Impresoras (el dueño sí).
-- =============================================================================

SET NAMES utf8mb4;

DELETE pr
FROM permissions_roles pr
INNER JOIN permissions p       ON p.id = pr.permission_id
INNER JOIN type_permissions tp ON tp.id = p.type_permission_id
WHERE tp.code = 'configurar-impresoras';

DELETE p
FROM permissions p
INNER JOIN type_permissions tp ON tp.id = p.type_permission_id
WHERE tp.code = 'configurar-impresoras';

DELETE FROM type_permissions WHERE code = 'configurar-impresoras';

-- -- Comprobacion: sin filas --

SELECT tp.code, COUNT(p.id) AS permisos
FROM type_permissions tp
LEFT JOIN permissions p ON p.type_permission_id = tp.id
WHERE tp.code = 'configurar-impresoras'
GROUP BY tp.code;
