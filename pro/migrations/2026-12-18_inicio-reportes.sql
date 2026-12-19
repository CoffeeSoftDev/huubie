-- =============================================================================
-- Inicio: tarjeta «Reportes» (ventas, facturación y margen)
-- Fecha:     18/12/2026
-- BD:        la del .env de pro (DB_NAME, hoy fayxzvov_app)
-- Requiere:  app/home con la funcion `reportes` (HomeLayout::FUNCTIONS,
--            HomeWidgets::reportes, home.js) ya subido.
-- Rollback:  2026-12-18_inicio-reportes-rollback.sql
--
-- Da de alta la tarjeta en el catalogo, arriba de todo y de fabrica. Quien ya
-- personalizo su inicio no veria una tarjeta nueva de fabrica: se le agrega al
-- principio de su zona de arriba (la puede quitar en Configuración › Mi inicio).
--
-- Busca por code: se puede volver a correr.
-- =============================================================================

INSERT INTO home_widgets (code, name, description, icon, module_id, fn, zone, zones, route, orden, is_default, is_active, created_at)
SELECT 'reportes', 'Reportes', 'Ventas, facturación y margen por día, semana o mes, los productos que más venden y dejan margen, y el detalle de las últimas ventas.',
       'chart-area', m.id, 'reportes', 'top', 'top', 'app/order/dashboard.php', 5, 1, 1, NOW()
FROM modules m
WHERE m.code = 'pedidos'
  AND NOT EXISTS (SELECT 1 FROM home_widgets w WHERE w.code = 'reportes');

-- A los inicios personalizados: al principio de su zona de arriba.
INSERT INTO user_home_widgets (user_id, company_id, widget_id, zone, orden, created_at)
SELECT u.user_id, u.company_id, w.id, 'top', 0, NOW()
FROM (SELECT DISTINCT user_id, company_id FROM user_home_widgets) u
INNER JOIN home_widgets w ON w.code = 'reportes'
WHERE NOT EXISTS (
    SELECT 1 FROM user_home_widgets x
    WHERE x.user_id = u.user_id AND x.company_id = u.company_id AND x.widget_id = w.id
);

-- Comprobacion
SELECT w.orden, w.code, w.name, w.fn, w.zone, w.is_default,
       (SELECT COUNT(*) FROM user_home_widgets u WHERE u.widget_id = w.id) AS en_inicios
FROM home_widgets w
WHERE w.code = 'reportes';
