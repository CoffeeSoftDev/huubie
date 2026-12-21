-- =============================================================================
-- Tema «Barra oscura»: el morado pasa a azul
-- Fecha:     21/12/2026
-- BD:        la del .env de pro (DB_NAME, hoy fayxzvov_app)
-- Que hace:  el tema Barra oscura (code contrast) deja el morado #5030A5 en
--            acento, primario y secundario y toma el azul #1C64F2 de Huubie
--            (el del tema Oscuro). tailwind-theme.js ya trae su rampa y su
--            hover #1A56DB. La barra sigue en Azul Nocturno #0F2740.
--            navbar.js › applyTheme lee estos colores de la tabla: no hay
--            codigo que subir. Claro sigue morado.
--            Se puede correr dos veces.
-- Rollback:  2026-12-21_barra-oscura-azul-rollback.sql
-- =============================================================================

UPDATE themes
   SET accent = '#1C64F2', primary_color = '#1C64F2', secondary_color = '#1C64F2'
 WHERE code = 'contrast';
