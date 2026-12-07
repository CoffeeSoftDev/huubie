-- =============================================================================
-- Rollback: Kiosco de autocobro K1 (2026-12-05_kiosco.sql)
-- BD:        fayxzvov_pos
--
-- Borra las tres tablas. Las ventas que se cobraron en Ventas desde un ticket
-- del kiosco NO se borran (viven en sale como cualquier venta de mostrador);
-- solo se pierde el dato de origen (numero de llamado, aqui / para llevar) y
-- los tickets que quedaron por cobrar.
-- Bajar primero el codigo: sin las tablas falla kiosco.php.
-- =============================================================================

DROP TABLE IF EXISTS fayxzvov_pos.kiosk_order_line;
DROP TABLE IF EXISTS fayxzvov_pos.kiosk_order;
DROP TABLE IF EXISTS fayxzvov_pos.kiosk;

SELECT TABLE_NAME
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = 'fayxzvov_pos' AND TABLE_NAME IN ('kiosk', 'kiosk_order', 'kiosk_order_line');
