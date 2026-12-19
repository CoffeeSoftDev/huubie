-- =============================================================================
-- Tema «Barra oscura»: la barra pasa a Azul Nocturno
-- Fecha:     19/12/2026 (lista «POS» › Pedidos TPV)
-- BD:        la del .env de pro (DB_NAME, hoy fayxzvov_app)
-- Que hace:  la barra del tema Barra oscura (code contrast) deja el #141D2B
--            del modo Oscuro y toma el Azul Nocturno #0F2740 (el mismo de
--            inventory, tema azul-nocturno). navbar.js › paintBar pinta la
--            barra con themes.color: no hay codigo que subir.
--            Se puede correr dos veces.
-- Rollback:  2026-12-19_barra-oscura-azul-nocturno-rollback.sql
-- =============================================================================

UPDATE themes SET color = '#0F2740' WHERE code = 'contrast';
