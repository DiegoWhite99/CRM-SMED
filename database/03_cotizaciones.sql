-- =====================================================================
--  CRM SMED  ·  Modulo 2: Calculadora de presupuestos / Cotizaciones
--  Importar DESPUES de 01_schema.sql y 02_seed.sql
--
--  Regla de negocio:
--    - Utilidad LIBRE por linea, calculada como MARGEN SOBRE LA VENTA:
--        precio_venta = costo_base / (1 - margen/100)
--        margen entre 0 y 99 (30 es solo el valor sugerido por defecto)
--    - base_es_costo = 1 -> la base es costo y se le aplica el margen
--    - base_es_costo = 0 -> la base YA es precio de venta (servicio fijo)
--    - Sin IVA: la cotizacion maneja Subtotal, Recargo y Total.
--    - RECARGO empresas (solo B2B): si (subtotal - descuento) > 100.000,
--        recargo = 3% del subtotal de servicios + 6% del subtotal de productos.
--        total = subtotal - descuento + recargo.  (precios al peso, sin redondeo a miles)
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `cotizacion_items`;
DROP TABLE IF EXISTS `cotizaciones`;

CREATE TABLE `cotizaciones` (
  `id`               INT AUTO_INCREMENT PRIMARY KEY,
  `numero`           VARCHAR(20)  DEFAULT NULL,
  `tipo`             ENUM('cotizacion','orden') NOT NULL DEFAULT 'cotizacion',
  `asunto`           VARCHAR(255) DEFAULT NULL,
  `cliente_nombre`   VARCHAR(160) NOT NULL,
  `cliente_nit`      VARCHAR(40)  DEFAULT NULL,
  `cliente_contacto` VARCHAR(120) DEFAULT NULL,
  `cliente_telefono` VARCHAR(60)  DEFAULT NULL,
  `cliente_email`    VARCHAR(160) DEFAULT NULL,
  `cliente_direccion` VARCHAR(200) DEFAULT NULL,
  `cliente_ciudad`   VARCHAR(80)  DEFAULT NULL,
  `segmento`         ENUM('B2B','B2C') NOT NULL DEFAULT 'B2C',
  `forma_pago`       VARCHAR(120) DEFAULT NULL,
  `anticipo`         VARCHAR(60)  DEFAULT NULL,
  `notas`            TEXT         DEFAULT NULL,
  `descuento`        DECIMAL(14,2) NOT NULL DEFAULT 0,
  `descuento_tipo`   ENUM('monto','porcentaje') NOT NULL DEFAULT 'monto',
  `subtotal`         DECIMAL(14,2) NOT NULL DEFAULT 0,
  `recargo`          DECIMAL(14,2) NOT NULL DEFAULT 0,
  `total`            DECIMAL(14,2) NOT NULL DEFAULT 0,
  `utilidad_total`   DECIMAL(14,2) NOT NULL DEFAULT 0,
  `estado`           ENUM('borrador','enviada','aprobada','rechazada') NOT NULL DEFAULT 'borrador',
  `usuario_id`       INT          DEFAULT NULL,
  `creado_en`        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `actualizado_en`   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_cotizacion_numero` (`numero`),
  KEY `idx_cotizacion_usuario` (`usuario_id`),
  CONSTRAINT `fk_cotizacion_usuario`
    FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cotizacion_items` (
  `id`             INT AUTO_INCREMENT PRIMARY KEY,
  `cotizacion_id`  INT NOT NULL,
  `tipo_origen`    ENUM('servicio','producto','libre') NOT NULL DEFAULT 'libre',
  `servicio_id`    INT DEFAULT NULL,
  `producto_id`    INT DEFAULT NULL,
  `referencia`     VARCHAR(120) DEFAULT NULL,
  `descripcion`    VARCHAR(255) NOT NULL,
  `unidad`         VARCHAR(30)  NOT NULL DEFAULT 'UN',
  `cantidad`       DECIMAL(10,2) NOT NULL DEFAULT 1,
  `base_es_costo`  TINYINT(1)   NOT NULL DEFAULT 1,
  `costo_base`     DECIMAL(12,2) NOT NULL DEFAULT 0,
  `margen_pct`     DECIMAL(5,2)  NOT NULL DEFAULT 30,
  `precio_unit`    DECIMAL(12,2) NOT NULL DEFAULT 0,
  `subtotal`       DECIMAL(14,2) NOT NULL DEFAULT 0,
  `orden`          INT NOT NULL DEFAULT 0,
  KEY `idx_item_cotizacion` (`cotizacion_id`),
  CONSTRAINT `fk_item_cotizacion`
    FOREIGN KEY (`cotizacion_id`) REFERENCES `cotizaciones` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_item_servicio`
    FOREIGN KEY (`servicio_id`) REFERENCES `servicios` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_item_producto`
    FOREIGN KEY (`producto_id`) REFERENCES `productos` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
