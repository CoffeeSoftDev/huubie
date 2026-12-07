-- =============================================================================
-- Rollback de 2026-12-01_temas-catalogo-barra-oscura.sql
-- BD:  la del .env de pro (DB_NAME, hoy fayxzvov_app)
-- Va junto con regresar el codigo de la barra a los tres modos.
-- No regresa theme_code 'huubie' a 'dark': no se distingue quien venia del
-- modo y quien eligio Huubie. El codigo de modos lo lee como oscuro igual.
-- =============================================================================

-- 6) Los temas que se apagaron vuelven a estar activos y Oscuro se llama
--    Huubie otra vez. Quien los tenia elegidos ya quedo en el de por defecto.
UPDATE themes SET is_active = 1
 WHERE code IN ('huubie-claro', 'marino', 'midnight', 'avatar-midnight', 'eclipse', 'regina-s');
UPDATE themes SET name = 'Huubie' WHERE code = 'huubie';

-- 5) Las habilitaciones que puso la migracion.
DELETE ct FROM company_themes ct
INNER JOIN themes t ON t.id = ct.theme_id
WHERE t.code IN ('contrast', 'huubie')
  AND ct.created_at = '2026-12-01 00:00:00';

-- 3) Barra oscura fuera del catalogo. Quien la tenia conserva 'contrast': el
--    codigo de modos lo entiende.
DELETE FROM company_themes WHERE theme_id IN (SELECT id FROM (SELECT id FROM themes WHERE code = 'contrast') t);
DELETE FROM themes WHERE code = 'contrast';

-- 2) Huubie sin rail propio.
UPDATE themes SET sidebar_color = NULL WHERE code = 'huubie';

-- 1) Claro con los colores que traia cada code.
UPDATE themes SET accent = '#EA8A66', primary_color = '#C05A40', secondary_color = '#91B2E8' WHERE code = 'light';
UPDATE themes SET accent = '#C05A40', primary_color = '#C05A40', secondary_color = '#C05A40' WHERE code = 'claro';
