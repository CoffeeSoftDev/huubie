-- =============================================================================
-- Rollback de 2026-12-13_tarjeta-diseno.sql
-- BD:  fayxzvov_crm
--
-- Quita design, orientation, bg_image, logo_image y header_image de card_type:
-- todas las tarjetas vuelven al degradado apaisado. Los archivos de
-- pro/uploads/lealtad/ no se borran (se pueden quitar a mano).
-- IMPORTANTE: bajar primero el codigo del diseño; el nuevo lee estas columnas.
-- =============================================================================

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_crm' AND TABLE_NAME = 'card_type' AND COLUMN_NAME = 'header_image') = 0, 'DO 0',
              'ALTER TABLE fayxzvov_crm.card_type DROP COLUMN header_image');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_crm' AND TABLE_NAME = 'card_type' AND COLUMN_NAME = 'logo_image') = 0, 'DO 0',
              'ALTER TABLE fayxzvov_crm.card_type DROP COLUMN logo_image');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_crm' AND TABLE_NAME = 'card_type' AND COLUMN_NAME = 'bg_image') = 0, 'DO 0',
              'ALTER TABLE fayxzvov_crm.card_type DROP COLUMN bg_image');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_crm' AND TABLE_NAME = 'card_type' AND COLUMN_NAME = 'orientation') = 0, 'DO 0',
              'ALTER TABLE fayxzvov_crm.card_type DROP COLUMN orientation');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_crm' AND TABLE_NAME = 'card_type' AND COLUMN_NAME = 'design') = 0, 'DO 0',
              'ALTER TABLE fayxzvov_crm.card_type DROP COLUMN design');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
