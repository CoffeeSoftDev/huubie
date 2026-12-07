-- =============================================================================
-- Rollback de 2026-12-06_vender-a-credito.sql: regresa el nombre y la
-- descripción de la casilla 'dejar-pendiente'. No quita ni da permisos.
-- BD: la del .env de pro (DB_NAME, hoy fayxzvov_app)
-- =============================================================================

SET NAMES utf8mb4;

UPDATE type_permissions
SET name = 'Dejar cuenta pendiente'
WHERE code = 'dejar-pendiente';

SET @has := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'permissions' AND COLUMN_NAME = 'description'
);
SET @sql := IF(@has = 0,
    'SELECT ''permissions.description no existe: sin texto'' AS aviso',
    'UPDATE permissions p
        INNER JOIN sections s          ON s.id = p.section_id AND s.code = ''pos-ventas''
        INNER JOIN type_permissions tp ON tp.id = p.type_permission_id AND tp.code = ''dejar-pendiente''
        SET p.description = ''Deja una venta a deber sin crédito autorizado y sin tope. El cliente se lleva el producto y paga con abonos.''');
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;
