-- =============================================================================
-- Ventas: el Supervisor también cancela y reabre ventas
-- Fecha:     21/12/2026
-- BD:        la del .env de pro (DB_NAME, hoy fayxzvov_app)
-- Rollback:  2026-12-21_supervisor-cancelar-reabrir-rollback.sql
--
-- Decisión del usuario (21/12/2026): el rol Supervisor (code supervisor) ve
-- «Cancelar» y «Editar» en el menú de la fila de Ventas.
--
--   code             sección      se da a
--   cancelar-venta   pos-ventas   rol Supervisor
--   reabrir-venta    pos-ventas   rol Supervisor
--
-- Requiere antes: 2026-12-08_permiso-cancelar-venta.sql y
-- 2026-12-21_permiso-reabrir-venta.sql (crean las casillas).
-- Se puede volver a correr: no duplica.
-- =============================================================================

SET NAMES utf8mb4;

INSERT INTO permissions_roles (permission_id, role_id)
SELECT pn.id, r.id
FROM roles r
INNER JOIN sections s          ON s.code = 'pos-ventas'
INNER JOIN type_permissions tn ON tn.code IN ('cancelar-venta', 'reabrir-venta')
INNER JOIN permissions pn      ON pn.section_id = s.id AND pn.type_permission_id = tn.id
WHERE r.code = 'supervisor'
  AND NOT EXISTS (
      SELECT 1 FROM permissions_roles x
      WHERE x.permission_id = pn.id AND x.role_id = r.id
  );

-- -- Comprobacion --

SELECT tp.code AS accion, r.id AS role_id, r.name AS rol
FROM permissions p
INNER JOIN sections s           ON s.id = p.section_id AND s.code = 'pos-ventas'
INNER JOIN type_permissions tp  ON tp.id = p.type_permission_id AND tp.code IN ('cancelar-venta', 'reabrir-venta')
LEFT JOIN permissions_roles pr  ON pr.permission_id = p.id
LEFT JOIN roles r               ON r.id = pr.role_id
ORDER BY tp.code, r.id;
