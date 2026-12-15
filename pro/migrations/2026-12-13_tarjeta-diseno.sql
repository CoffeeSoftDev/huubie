-- =============================================================================
-- Lealtad: el diseño de cada tipo de tarjeta (estilo, forma, fondo y logo)
-- Fecha:     13/12/2026
-- BD:        fayxzvov_crm
-- Requiere:  2026-12-12_niveles-vip.sql
-- Rollback:  2026-12-13_tarjeta-diseno-rollback.sql
--
-- Antes:  toda tarjeta se dibujaba con un degradado de su color y el icono de
--         lo que da, apaisada.
-- Despues: cada tipo elige cómo se ve:
--   card_type.design       solid (color sólido, el de siempre desde hoy),
--                          gradient (el degradado con brillo de antes) o
--                          image (una imagen de fondo con un velo oscuro)
--   card_type.orientation  horizontal (85.6 × 54 mm, como una de plástico) o
--                          vertical (la misma, parada)
--   card_type.bg_image     el archivo de la imagen de fondo dentro de
--                          pro/uploads/lealtad/; NULL = sin imagen
--   card_type.logo_image   el archivo del logo (va arriba a la izquierda, en
--                          lugar del icono); NULL = el icono
--   card_type.header_image el archivo del encabezado: la franja de arriba de
--                          la página del cliente (tarjeta.php y registro.php);
--                          NULL = sin franja
--
-- Datos: los tipos que ya existen quedan en sólido y horizontales (el usuario
-- pidió colores sólidos); el degradado se vuelve a elegir en «Editar tipo».
-- Se puede volver a correr: cada columna se agrega solo si falta.
-- IMPORTANTE: correr ANTES de subir el codigo.
-- =============================================================================

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_crm' AND TABLE_NAME = 'card_type' AND COLUMN_NAME = 'design') > 0, 'DO 0',
              "ALTER TABLE fayxzvov_crm.card_type ADD COLUMN design VARCHAR(10) NOT NULL DEFAULT 'solid' COMMENT 'solid | gradient | image' AFTER color");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_crm' AND TABLE_NAME = 'card_type' AND COLUMN_NAME = 'orientation') > 0, 'DO 0',
              "ALTER TABLE fayxzvov_crm.card_type ADD COLUMN orientation VARCHAR(10) NOT NULL DEFAULT 'horizontal' COMMENT 'horizontal | vertical' AFTER design");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_crm' AND TABLE_NAME = 'card_type' AND COLUMN_NAME = 'bg_image') > 0, 'DO 0',
              "ALTER TABLE fayxzvov_crm.card_type ADD COLUMN bg_image VARCHAR(120) NULL DEFAULT NULL COMMENT 'archivo en pro/uploads/lealtad/; NULL = sin imagen' AFTER orientation");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_crm' AND TABLE_NAME = 'card_type' AND COLUMN_NAME = 'logo_image') > 0, 'DO 0',
              "ALTER TABLE fayxzvov_crm.card_type ADD COLUMN logo_image VARCHAR(120) NULL DEFAULT NULL COMMENT 'archivo en pro/uploads/lealtad/; NULL = el icono' AFTER bg_image");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = 'fayxzvov_crm' AND TABLE_NAME = 'card_type' AND COLUMN_NAME = 'header_image') > 0, 'DO 0',
              "ALTER TABLE fayxzvov_crm.card_type ADD COLUMN header_image VARCHAR(120) NULL DEFAULT NULL COMMENT 'archivo en pro/uploads/lealtad/; NULL = sin encabezado' AFTER logo_image");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Revisión: las 5 columnas y cómo quedaron los tipos.
SELECT COLUMN_NAME, COLUMN_TYPE, COLUMN_DEFAULT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = 'fayxzvov_crm' AND TABLE_NAME = 'card_type' AND COLUMN_NAME IN ('design', 'orientation', 'bg_image', 'logo_image', 'header_image')
ORDER BY ORDINAL_POSITION;

SELECT design, orientation, COUNT(*) AS tipos FROM fayxzvov_crm.card_type GROUP BY design, orientation;
