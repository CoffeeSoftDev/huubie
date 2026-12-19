-- =============================================================================
-- Rollback de 2026-12-19_seccion-promociones.sql
-- BD: la del .env de pro (DB_NAME, hoy fayxzvov_app)
--
-- Correr DESPUÉS de regresar el código (Promociones otra vez como pestaña de
-- Catálogo). Borra la sección; sus permisos y los de los roles se van en
-- cascada (FK de permissions y permissions_roles).
-- =============================================================================

SET NAMES utf8mb4;

DELETE pr
FROM permissions_roles pr
INNER JOIN permissions p ON p.id = pr.permission_id
INNER JOIN sections s    ON s.id = p.section_id
WHERE s.code = 'pos-promociones';

DELETE p
FROM permissions p
INNER JOIN sections s ON s.id = p.section_id
WHERE s.code = 'pos-promociones';

DELETE FROM sections WHERE code = 'pos-promociones';

-- Dashboard y WhatsApp vuelven a su lugar.
UPDATE sections
SET orden = CASE code
        WHEN 'pos-dashboard' THEN 2
        WHEN 'pos-whatsapp'  THEN 3
    END
WHERE code IN ('pos-dashboard', 'pos-whatsapp');

-- -- Comprobacion: sin pos-promociones --

SELECT s.orden, s.code, s.name
FROM sections s
INNER JOIN submodules sm ON sm.id = s.submodule_id AND sm.code = 'pos-administracion'
ORDER BY s.orden, s.id;
