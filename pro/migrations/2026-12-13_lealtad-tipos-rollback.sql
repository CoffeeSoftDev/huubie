-- =============================================================================
-- Rollback de 2026-12-13_lealtad-tipos.sql
-- BD: la del .env de pro (DB_NAME, hoy fayxzvov_app); la tabla, fayxzvov_crm
--
-- Quita la seccion Tipos de tarjeta (con sus permisos), regresa Clientes al 2
-- y Programa al 3, y borra la tabla card_template CON SUS TIPOS (no hay
-- tarjetas que dependan de ella: card_type no la referencia).
-- Correr DESPUES de regresar el codigo anterior.
-- =============================================================================

DELETE pr
FROM permissions_roles pr
INNER JOIN permissions p ON p.id = pr.permission_id
INNER JOIN sections s    ON s.id = p.section_id AND s.code = 'lealtad-tipos';

DELETE p
FROM permissions p
INNER JOIN sections s ON s.id = p.section_id AND s.code = 'lealtad-tipos';

DELETE FROM sections WHERE code = 'lealtad-tipos';

UPDATE sections SET orden = 2 WHERE code = 'lealtad-clientes';
UPDATE sections SET orden = 3 WHERE code = 'lealtad-programa';

DROP TABLE IF EXISTS fayxzvov_crm.card_template;

-- Comprobacion: Lealtad en orden.
SELECT s.orden, s.code, s.name, s.route
FROM sections s
INNER JOIN modules m ON m.id = s.module_id AND m.code = 'lealtad'
ORDER BY s.orden, s.id;
