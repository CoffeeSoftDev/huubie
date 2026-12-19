-- =============================================================================
-- Promociones sale de Catálogo y es una sección propia de Administración
-- Fecha:     19/12/2026
-- BD:        la del .env de pro (DB_NAME, hoy fayxzvov_app)
-- Rollback:  2026-12-19_seccion-promociones-rollback.sql
--
-- Antes:  POS › Administración  Catálogo 1 (con la pestaña Promociones),
--                               Dashboard 2, WhatsApp 3
-- Despues POS › Administración  Catálogo 1, Promociones 2, Dashboard 3, WhatsApp 4
--
-- La página es app/catalogo/promociones.php y su ctrl (ctrl-promociones.php)
-- valida la sección 'pos-promociones'.
--
-- Permisos: Ver, Agregar, Editar y Eliminar, como Catálogo. Cada rol recibe en
-- Promociones las mismas casillas que hoy tiene en Catálogo: nadie gana ni
-- pierde acceso con el cambio.
--
-- IMPORTANTE: correr ANTES de subir el código. Sin la sección, el código nuevo
-- no deja entrar a Promociones a nadie (salvo root).
-- Busca por code: se puede volver a correr.
-- =============================================================================

SET NAMES utf8mb4;

-- 1) Lo de Administración desde Dashboard baja un lugar.
UPDATE sections
SET orden = CASE code
        WHEN 'pos-dashboard' THEN 3
        WHEN 'pos-whatsapp'  THEN 4
    END
WHERE code IN ('pos-dashboard', 'pos-whatsapp');

-- 2) La sección, junto a Catálogo.
INSERT INTO sections (name, code, icon, created_at, orden, route, is_active, module_id, submodule_id)
SELECT 'Promociones', 'pos-promociones', 'ticket-percent', NOW(), 2, 'app/catalogo/promociones.php', 1, sm.module_id, sm.id
FROM submodules sm
WHERE sm.code = 'pos-administracion'
  AND NOT EXISTS (SELECT 1 FROM sections s WHERE s.code = 'pos-promociones');

-- Por si viene de un rollback a medias: encendida y en su lugar.
UPDATE sections s
INNER JOIN submodules sm ON sm.code = 'pos-administracion'
SET s.is_active = 1, s.orden = 2, s.module_id = sm.module_id, s.submodule_id = sm.id,
    s.route = 'app/catalogo/promociones.php'
WHERE s.code = 'pos-promociones';

-- 3) Sus acciones: las mismas que tiene Catálogo.
INSERT INTO permissions (type_permission_id, section_id, is_active, created_at)
SELECT pc.type_permission_id, sp.id, 1, NOW()
FROM sections sc
INNER JOIN permissions pc ON pc.section_id = sc.id
INNER JOIN sections sp    ON sp.code = 'pos-promociones'
WHERE sc.code = 'catalogo'
  AND NOT EXISTS (
      SELECT 1 FROM permissions x
      WHERE x.section_id = sp.id AND x.type_permission_id = pc.type_permission_id
  );

-- 4) Cada rol, con las casillas que tiene en Catálogo.
INSERT INTO permissions_roles (permission_id, role_id)
SELECT pp.id, prc.role_id
FROM sections sc
INNER JOIN permissions pc        ON pc.section_id = sc.id
INNER JOIN permissions_roles prc ON prc.permission_id = pc.id
INNER JOIN sections sp           ON sp.code = 'pos-promociones'
INNER JOIN permissions pp        ON pp.section_id = sp.id AND pp.type_permission_id = pc.type_permission_id
WHERE sc.code = 'catalogo'
  AND NOT EXISTS (
      SELECT 1 FROM permissions_roles x
      WHERE x.permission_id = pp.id AND x.role_id = prc.role_id
  );

-- -- Comprobacion --

-- El menu de Administración, en orden.
SELECT s.orden, s.code, s.name, s.route
FROM sections s
INNER JOIN submodules sm ON sm.id = s.submodule_id AND sm.code = 'pos-administracion'
WHERE s.is_active = 1
ORDER BY s.orden, s.id;

-- Mismas casillas por rol en Catálogo y en Promociones.
SELECT s.code AS seccion, tp.code AS accion, GROUP_CONCAT(pr.role_id ORDER BY pr.role_id) AS roles
FROM sections s
INNER JOIN permissions p       ON p.section_id = s.id
INNER JOIN type_permissions tp ON tp.id = p.type_permission_id
LEFT JOIN permissions_roles pr ON pr.permission_id = p.id
WHERE s.code IN ('catalogo', 'pos-promociones')
GROUP BY s.code, tp.code
ORDER BY tp.code, s.code;
