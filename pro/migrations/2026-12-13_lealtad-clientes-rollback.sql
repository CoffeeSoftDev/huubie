-- =============================================================================
-- Rollback de 2026-12-13_lealtad-clientes.sql
-- Fecha:  13/12/2026
-- Quita la seccion Lealtad › Clientes con sus permisos y lo que se dio a los
-- roles; «Mis tarjetas» vuelve a llamarse Tarjetas y Programa al lugar 2.
--
-- Ojo: el codigo nuevo ya no trae la lista de tarjetas en tarjetas.php. Tras
-- este rollback, revertir tambien tarjetas.js o la lista no se ve en ningun lado.
-- =============================================================================

DELETE pr
FROM permissions_roles pr
INNER JOIN permissions p ON p.id = pr.permission_id
INNER JOIN sections s    ON s.id = p.section_id
WHERE s.code = 'lealtad-clientes';

DELETE p
FROM permissions p
INNER JOIN sections s ON s.id = p.section_id
WHERE s.code = 'lealtad-clientes';

DELETE FROM sections WHERE code = 'lealtad-clientes';

UPDATE sections SET name = 'Tarjetas' WHERE code = 'pos-puntos';
UPDATE sections SET orden = 2 WHERE code = 'lealtad-programa';
