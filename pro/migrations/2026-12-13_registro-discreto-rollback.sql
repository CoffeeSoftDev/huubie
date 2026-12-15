-- =============================================================================
-- Rollback de 2026-12-13_registro-discreto.sql
-- Quita lo que pide el registro por sucursal, la cara formal, el código de
-- la tarjeta y los lotes. Las tarjetas de un lote se QUEDAN (sin su lote);
-- las que nunca se entregaron siguen inactivas.
-- Bajar el código ANTES de correrlo.
-- =============================================================================

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_crm' AND TABLE_NAME = 'loyalty_signup' AND COLUMN_NAME = 'style') = 0, 'DO 0',
              "ALTER TABLE fayxzvov_crm.loyalty_signup DROP COLUMN style, DROP COLUMN ask_name, DROP COLUMN ask_phone, DROP COLUMN ask_birthday, DROP COLUMN card_type_id, DROP COLUMN updated_at");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_crm' AND TABLE_NAME = 'card_type' AND COLUMN_NAME = 'face') = 0, 'DO 0',
              "ALTER TABLE fayxzvov_crm.card_type DROP COLUMN face, DROP COLUMN scan_code");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_crm' AND TABLE_NAME = 'card' AND COLUMN_NAME = 'batch_id') = 0, 'DO 0',
              "ALTER TABLE fayxzvov_crm.card DROP KEY idx_card_batch, DROP COLUMN batch_id");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

DROP TABLE IF EXISTS fayxzvov_crm.card_batch;
