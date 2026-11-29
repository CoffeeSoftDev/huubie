-- =============================================================================
-- Pedidos › Cierre de turno: conteo de caja por forma de pago
-- Fecha:     29/11/2026
-- BD:        fayxzvov_pos
-- Rollback:  2026-11-29_conteo-formas-pago-rollback.sql
--
-- turn_payment.counted: lo que contó quien cerró el turno en esa forma de pago
-- (Efectivo, Tarjeta, Transferencia, Mercado Pago...). NULL = no se contó.
-- amount sigue siendo lo cobrado; el esperado de efectivo suma el fondo
-- (ctrl-turno.php › turnCounts). turn.counted_cash no cambia: el efectivo.
--
-- Los turnos ya cerrados quedan con NULL: su ticket sigue como antes.
-- Se puede volver a correr: revisa la columna antes de crearla.
-- IMPORTANTE: correr ANTES de subir el código. Sin la columna, cerrar turno falla.
-- =============================================================================

SET NAMES utf8mb4;

SET @has := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = 'fayxzvov_pos' AND TABLE_NAME = 'turn_payment' AND COLUMN_NAME = 'counted'
);
SET @sql := IF(@has = 0,
    'ALTER TABLE fayxzvov_pos.turn_payment ADD COLUMN counted DOUBLE NULL DEFAULT NULL AFTER amount',
    'SELECT ''turn_payment.counted ya existe'' AS aviso');
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;

-- -- Comprobacion --

SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = 'fayxzvov_pos' AND TABLE_NAME = 'turn_payment'
ORDER BY ORDINAL_POSITION;
