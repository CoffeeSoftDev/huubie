-- =============================================================================
-- Rollback de 2026-11-29_conteo-formas-pago.sql
-- BD: fayxzvov_pos
--
-- Correr DESPUÉS de regresar el código: con el código nuevo y sin la columna,
-- cerrar turno falla. Se pierde lo contado por forma de pago (counted).
-- =============================================================================

SET NAMES utf8mb4;

SET @has := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = 'fayxzvov_pos' AND TABLE_NAME = 'turn_payment' AND COLUMN_NAME = 'counted'
);
SET @sql := IF(@has = 1,
    'ALTER TABLE fayxzvov_pos.turn_payment DROP COLUMN counted',
    'SELECT ''turn_payment.counted no existe'' AS aviso');
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;

-- -- Comprobacion: sin counted --

SELECT COLUMN_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = 'fayxzvov_pos' AND TABLE_NAME = 'turn_payment'
ORDER BY ORDINAL_POSITION;
