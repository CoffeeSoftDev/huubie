-- =============================================================================
-- Developer › Accesos › Logo: el logo de Huubie en la barra de la aplicación
-- Fecha:     17/12/2026
-- BD:        la del .env de pro (DB_NAME, hoy fayxzvov_app)
-- Rollback:  2026-12-17_logo-huubie-rollback.sql
--
-- Una sola configuración para toda la aplicación (renglón id = 1):
--   show_logo      1 = la barra enseña el logo de Huubie; 0 = oculto (queda
--                  solo el nombre de la empresa).
--   logo_light     el logo cargado para la barra clara (pro/uploads/brand/).
--                  NULL = el de siempre (assets/img/huubie_light.png).
--   logo_dark      el de la barra oscura. NULL = el de la barra clara cargado
--                  o, sin ninguno, el de siempre (assets/img/huubie.svg).
--   favicon        la miniatura de la pestaña del navegador. NULL = la de
--                  siempre (assets/img/favicon.svg).
--   only_sections  0 = el logo sale en todos los apartados; 1 = solo en los
--                  de app_logo_section y, con on_home = 1, en el Inicio.
--   on_login       con only_sections = 1: el logo sale en el login y en
--                  recuperar contraseña (core/helpers/_Brand.php). Mostrar,
--                  el logo cargado y la miniatura también aplican ahí.
--
-- Sin renglón = todo como antes. Se puede volver a correr.
-- Correr ANTES de subir el código: sin las tablas, la pestaña avisa que falta
-- la migración y la barra sigue igual.
-- =============================================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS app_logo (
    id            TINYINT(1)   NOT NULL,
    show_logo     TINYINT(1)   NOT NULL DEFAULT 1,
    logo_light    VARCHAR(120) NULL DEFAULT NULL,
    logo_dark     VARCHAR(120) NULL DEFAULT NULL,
    favicon       VARCHAR(120) NULL DEFAULT NULL,
    only_sections TINYINT(1)   NOT NULL DEFAULT 0,
    on_home       TINYINT(1)   NOT NULL DEFAULT 1,
    on_login      TINYINT(1)   NOT NULL DEFAULT 1,
    updated_at    DATETIME     NULL DEFAULT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- on_login llegó después: si la tabla ya existía sin ella, se agrega.
SET @has := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'app_logo' AND COLUMN_NAME = 'on_login'
);
SET @sql := IF(@has = 0,
    'ALTER TABLE app_logo ADD COLUMN on_login TINYINT(1) NOT NULL DEFAULT 1 AFTER on_home',
    'SELECT ''app_logo.on_login ya existe'' AS aviso');
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;

CREATE TABLE IF NOT EXISTS app_logo_section (
    section_id INT(11) NOT NULL,
    PRIMARY KEY (section_id),
    CONSTRAINT fk_app_logo_section_section FOREIGN KEY (section_id) REFERENCES sections (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- El renglón único, como está hoy: logo visible en todos lados.
INSERT INTO app_logo (id, show_logo, only_sections, on_home, on_login, updated_at)
SELECT 1, 1, 0, 1, 1, NOW()
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM app_logo WHERE id = 1);

-- -- Comprobacion --

SELECT * FROM app_logo;
