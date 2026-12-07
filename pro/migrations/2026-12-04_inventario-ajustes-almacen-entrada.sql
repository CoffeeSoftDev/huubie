-- =============================================================================
-- Inventarios: ajustes por empresa (inventory_setting)
-- Fecha:     04/12/2026
-- BD:        fayxzvov_inventarios
-- Rollback:  2026-12-04_inventario-ajustes-almacen-entrada-rollback.sql
--
-- Una fila por empresa. Primera opción:
--   inflow_show_warehouse  1 = «Nueva entrada» pide el Almacén (como hoy).
--                          0 = no lo pide: la entrada cae en el almacén
--                              «Por defecto» de la sucursal.
-- Se cambia en Inventarios › Catálogo de insumos › Almacenes.
-- Sin fila = 1 (se crea al guardar la opción la primera vez).
--
-- Orden en prod: ANTES del código. Se puede volver a correr.
-- =============================================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS fayxzvov_inventarios.inventory_setting (
  `company_id`            INT        NOT NULL,
  `inflow_show_warehouse` TINYINT(4) NOT NULL DEFAULT 1 COMMENT '1 = Nueva entrada pide el almacén; 0 = usa el Por defecto de la sucursal',
  `created_at`            DATETIME   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`            DATETIME   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`company_id`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_general_ci;
