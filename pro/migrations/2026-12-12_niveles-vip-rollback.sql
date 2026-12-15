-- =============================================================================
-- Rollback de 2026-12-12_niveles-vip.sql
-- BD:  fayxzvov_crm
--
-- Borra los niveles de todos los tipos, sus regalos (dados y por dar) y sus
-- productos, quita card.card_level_id y las columnas nuevas de
-- card_level_log, y regresa level_min_spend (vacío: ningún tipo queda como
-- nivel) y card_level_log.spend (en 0).
-- IMPORTANTE: bajar primero el codigo de niveles VIP; el anterior lee level_min_spend.
-- =============================================================================

DROP TABLE IF EXISTS fayxzvov_crm.card_gift_item;
DROP TABLE IF EXISTS fayxzvov_crm.card_gift;
DROP TABLE IF EXISTS fayxzvov_crm.card_level_gift;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_crm' AND TABLE_NAME = 'card' AND COLUMN_NAME = 'card_level_id') = 0, 'DO 0',
              'ALTER TABLE fayxzvov_crm.card DROP KEY idx_card_level, DROP COLUMN card_level_id');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

DROP TABLE IF EXISTS fayxzvov_crm.card_level;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_crm' AND TABLE_NAME = 'card_type' AND COLUMN_NAME = 'level_min_spend') > 0, 'DO 0',
              "ALTER TABLE fayxzvov_crm.card_type ADD COLUMN level_min_spend DECIMAL(12,2) NULL DEFAULT NULL COMMENT 'gasto minimo en 12 meses para este nivel; NULL = no es nivel' AFTER stamp_icon");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_crm' AND TABLE_NAME = 'card_level_log' AND COLUMN_NAME = 'spend') > 0, 'DO 0',
              "ALTER TABLE fayxzvov_crm.card_level_log ADD COLUMN spend DECIMAL(12,2) NOT NULL DEFAULT 0 COMMENT 'gasto de 12 meses al cambiar' AFTER to_type_id");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_crm' AND TABLE_NAME = 'card_level_log' AND COLUMN_NAME = 'to_level_id') = 0, 'DO 0',
              'ALTER TABLE fayxzvov_crm.card_level_log DROP COLUMN from_level_id, DROP COLUMN to_level_id, DROP COLUMN sales');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
