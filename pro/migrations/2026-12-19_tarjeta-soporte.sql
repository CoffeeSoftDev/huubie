-- =============================================================================
-- «Soporte Huubie» pasa a ser una tarjeta del Inicio
-- Fecha:     19/12/2026
-- BD:        la del .env de pro (DB_NAME, hoy fayxzvov_app)
-- Requiere:  2026-11-19_inicio-personalizable.sql ya corrida (home_widgets).
-- Codigo:    app/home (mdl-home-layout: FUNCTIONS 'soporte'; widgets-home:
--            soporte(); home.js: HOME_WIDGETS.soporte). Correr ANTES de subir
--            el codigo: sin esta fila la tarjeta deja de salir en todos los
--            inicios.
-- Rollback:  2026-12-19_tarjeta-soporte-rollback.sql
--
-- Antes salia siempre en la columna lateral y no se podia quitar. Ahora es una
-- tarjeta del catalogo: se quita o se mueve desde Personalizar (Configuración ›
-- Mi inicio), y su nombre se cambia en Developer › Accesos › Inicio.
--
--   1. La tarjeta: General (de todos), lateral, de fabrica, la ultima del
--      catalogo (orden 150): cae donde salia antes.
--   2. Quien ya personalizo su inicio no la pierde: se le agrega al final de
--      su columna lateral. Quien no, la tiene por ser de fabrica.
--
-- Busca por code: se puede volver a correr.
-- =============================================================================

INSERT INTO home_widgets (code, name, description, icon, module_id, fn, zone, zones, route, orden, is_default, is_active, created_at)
SELECT 'soporte', 'Soporte Huubie', '¿Alguna duda o problema con Huubie? El correo y el teléfono de nuestro equipo.', 'headset', NULL, 'soporte', 'side', 'main,side', NULL, 150, 1, 1, NOW()
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM home_widgets WHERE code = 'soporte');

-- Al final de la columna lateral de cada inicio ya personalizado.
INSERT INTO user_home_widgets (user_id, company_id, widget_id, zone, orden, created_at)
SELECT u.user_id, u.company_id, w.id, 'side', MAX(CASE WHEN u.zone = 'side' THEN u.orden ELSE 0 END) + 1, NOW()
FROM user_home_widgets u
INNER JOIN home_widgets w ON w.code = 'soporte'
WHERE NOT EXISTS (
    SELECT 1 FROM user_home_widgets x
    WHERE x.user_id = u.user_id AND x.company_id = u.company_id AND x.widget_id = w.id
)
GROUP BY u.user_id, u.company_id, w.id;

-- Comprobacion: la tarjeta y en cuantos inicios personalizados quedo.
SELECT w.id, w.code, w.name, w.zone, w.orden, w.is_default,
       (SELECT COUNT(*) FROM user_home_widgets u WHERE u.widget_id = w.id) AS inicios_personalizados
FROM home_widgets w
WHERE w.code = 'soporte';
