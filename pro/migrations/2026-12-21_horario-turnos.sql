-- =============================================================================
-- Configuración › Empresa › Turnos de caja: a qué hora cambia el día
-- Fecha:     21/12/2026
-- BD:        la del .env de pro (DB_NAME, hoy fayxzvov_app)
-- Codigo:    app/configuracion (saveTurns) y app/order (core-order › dayShift).
--            Sin esta migración el código sigue como alpha (el día cambia a las
--            12:00 AM) y Configuración no enseña la sección. Correr ANTES o
--            JUNTO con el código.
-- Rollback:  2026-12-21_horario-turnos-rollback.sql
--
-- Una opción para toda la empresa:
--   alpha   el día cambia a las 12:00 AM: un turno que sigue abierto de ayer se
--           cierra antes de seguir capturando y cobrando (como hasta hoy).
--   soft    el día de operación va de 6:00 AM a 6:00 AM, como Soft Restaurant.
--   custom  el dueño elige la hora en que empieza el día (day_start).
-- day_start solo se lee con custom; con alpha y soft guarda la última hora
-- propia que se eligió, para no perderla al cambiar de opción.
--
-- Todas las empresas arrancan en alpha: nada cambia hasta que el dueño elija.
-- =============================================================================

ALTER TABLE companies
    ADD COLUMN turn_mode ENUM('alpha', 'soft', 'custom') NOT NULL DEFAULT 'alpha'
        COMMENT 'A qué hora cambia el día de caja: alpha 12:00 AM, soft 6:00 AM, custom day_start',
    ADD COLUMN day_start TIME NOT NULL DEFAULT '00:00:00'
        COMMENT 'Hora en que empieza el día de operación cuando turn_mode = custom';

-- Comprobacion: las dos columnas.
SHOW COLUMNS FROM companies WHERE Field IN ('turn_mode', 'day_start');
