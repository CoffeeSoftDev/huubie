-- =============================================================================
-- Selector de temas como el de inventory: la barra vuelve a leer el catalogo
-- Fecha:     01/12/2026
-- BD:        la del .env de pro (DB_NAME, hoy fayxzvov_app)
-- Que hace:  la barra (auth/src/js/navbar.js) deja los tres modos fijos y vuelve
--            a ofrecer los temas de la tabla themes, como inventory: cada quien
--            ve el de por defecto, los de su empresa (company_themes) y root
--            todos. Para que nadie pierda lo que hoy tiene:
--              1) Claro toma el morado #5030A5 con que se ve pro desde el
--                 13/11/2026 (el catalogo seguia con el terracota de inventory).
--              2) Huubie lleva el rail #0F172A del modo Oscuro.
--              3) Entra «Barra oscura» (code contrast): la pagina de Claro con
--                 la barra #141D2B. Barra oscura sobre pagina clara = fondo
--                 gris de themes.css (html[data-chrome="dark"]).
--              4) Quien eligio el modo Oscuro (theme_code 'dark') pasa a Huubie.
--              5) Barra oscura y Huubie quedan habilitados en todas las
--                 empresas: hasta hoy cualquiera elegia entre los tres modos.
--                 Las filas nuevas llevan created_at 2026-12-01 00:00:00 para
--                 que el rollback sepa cuales quitar.
--              6) Solo quedan activos los tres temas de siempre: Claro, Barra
--                 oscura y Oscuro (Huubie se llama asi otra vez). Los demas se
--                 apagan como en Developer › Personalización: quien los tenia
--                 vuelve al de por defecto (theme_code NULL).
--            Se puede correr dos veces.
-- Rollback:  2026-12-01_temas-catalogo-barra-oscura-rollback.sql
-- ANTES del codigo en prod: con el codigo nuevo y sin esta migracion, quien
-- tiene 'contrast' o 'dark' guardado cae en el tema por defecto.
-- =============================================================================

-- 1) Claro, el de por defecto. En prod puede llamarse 'claro' (migracion 09/11).
UPDATE themes
   SET color = '#FFFFFF', tipo = 'color', image = NULL,
       accent = '#5030A5', primary_color = '#5030A5', secondary_color = '#5030A5',
       sidebar_color = NULL, scheme = 'light', mode = 'light'
 WHERE code IN ('light', 'claro');

-- 2) Huubie = el modo Oscuro: rail #0F172A.
UPDATE themes SET sidebar_color = '#0F172A' WHERE code = 'huubie';

-- 3) Barra oscura. orden 1 como Claro: el selector ordena por orden y luego por
--    id, asi que sale justo despues de el.
INSERT INTO themes (code, name, tipo, color, image, accent, primary_color, secondary_color,
                    sidebar_color, scheme, mode, badge, is_default, orden, is_active, created_at)
SELECT 'contrast', 'Barra oscura', 'color', '#141D2B', NULL, '#5030A5', '#5030A5', '#5030A5',
       NULL, 'light', 'dark', NULL, 0, 1, 1, NOW()
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM themes WHERE code = 'contrast');

-- 4) El modo Oscuro guardado pasa a su tema.
UPDATE users SET theme_code = 'huubie'
 WHERE theme_code = 'dark'
   AND EXISTS (SELECT 1 FROM (SELECT id FROM themes WHERE code = 'huubie') t);

-- 5) Barra oscura y Huubie en todas las empresas.
INSERT INTO company_themes (company_id, theme_id, created_at)
SELECT c.id, t.id, '2026-12-01 00:00:00'
FROM companies c
INNER JOIN themes t ON t.code IN ('contrast', 'huubie')
WHERE NOT EXISTS (SELECT 1 FROM company_themes ct WHERE ct.company_id = c.id AND ct.theme_id = t.id);

-- 6) Solo los tres de siempre.
UPDATE themes SET name = 'Oscuro', orden = 3 WHERE code = 'huubie';

UPDATE users SET theme_code = NULL
 WHERE theme_code IN (SELECT code FROM (SELECT code FROM themes WHERE code NOT IN ('light', 'claro', 'contrast', 'huubie')) t);

UPDATE themes SET is_active = 0 WHERE code NOT IN ('light', 'claro', 'contrast', 'huubie');
