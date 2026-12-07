-- =============================================================================
-- Ventas › el crédito como Pulpos: «Dejar cuenta pendiente» pasa a «Vender a crédito»
-- Fecha:     06/12/2026
-- BD:        la del .env de pro (DB_NAME, hoy fayxzvov_app)
-- Requiere:  2026-11-29_ventas-saldo.sql (crea la casilla y receivable.due_date)
-- Rollback:  2026-12-06_vender-a-credito-rollback.sql
--
-- Al cobrar quedan dos formas de dejar saldo: A crédito y Apartar. La casilla
-- 'dejar-pendiente' de pos-ventas ahora decide quién vende a crédito, así que
-- cambia de nombre y de descripción en Configuración › Roles. La clave no
-- cambia: quien ya la tenía la conserva.
--
-- Se puede volver a correr.
-- IMPORTANTE: correr ANTES de subir el código.
-- =============================================================================

SET NAMES utf8mb4;

UPDATE type_permissions
SET name = 'Vender a crédito'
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
        SET p.description = ''Deja a crédito lo que el cliente no pague: se lleva el producto y paga con abonos. El cliente necesita el crédito encendido en Clientes.''');
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;

-- -- Comprobacion --

SELECT s.code AS seccion, tp.code AS accion, tp.name AS casilla, p.description, r.name AS rol
FROM sections s
INNER JOIN permissions p        ON p.section_id = s.id
INNER JOIN type_permissions tp  ON tp.id = p.type_permission_id
LEFT JOIN permissions_roles pr  ON pr.permission_id = p.id
LEFT JOIN roles r               ON r.id = pr.role_id
WHERE tp.code = 'dejar-pendiente'
ORDER BY r.id;
