-- =====================================================================
--  CRM SMED  ·  Plataforma interna  ·  Esquema de base de datos
--  Motor: MySQL / MariaDB (Hostinger · phpMyAdmin)
--  Importar en phpMyAdmin DESPUES de crear la base de datos.
--  Orden de importacion:  01_schema.sql  ->  02_seed.sql
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
--  Categorias  (las 4 lineas de negocio: Support, Dev, Networks, Guard)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `categorias`;
CREATE TABLE `categorias` (
  `id`          INT AUTO_INCREMENT PRIMARY KEY,
  `nombre`      VARCHAR(80)  NOT NULL,
  `slug`        VARCHAR(80)  NOT NULL,
  `descripcion` VARCHAR(255) DEFAULT NULL,
  `activo`      TINYINT(1)   NOT NULL DEFAULT 1,
  `creado_en`   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_categoria_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  Servicios  (catalogo de servicios con sus 3 modos de precio)
--    tipo_precio:
--      'fijo'           -> precio tiene el valor exacto
--      'variable'       -> requiere visita de valoracion + cotizacion;
--                          valor_visita = costo de la visita (puede ser NULL)
--      'requerimientos' -> "depende de los requerimientos" (cotizacion a medida)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `servicios`;
CREATE TABLE `servicios` (
  `id`             INT AUTO_INCREMENT PRIMARY KEY,
  `categoria_id`   INT NOT NULL,
  `segmento`       ENUM('B2B','B2C','BOTH') NOT NULL DEFAULT 'BOTH',
  `nombre`         VARCHAR(160) NOT NULL,
  `codigo`         VARCHAR(30)  NOT NULL,
  `descripcion`    TEXT         DEFAULT NULL,
  `tipo_precio`    ENUM('fijo','variable','requerimientos') NOT NULL DEFAULT 'fijo',
  `precio`         DECIMAL(12,2) DEFAULT NULL,
  `valor_visita`   DECIMAL(12,2) DEFAULT NULL,
  `activo`         TINYINT(1)   NOT NULL DEFAULT 1,
  `creado_en`      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `actualizado_en` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_servicio_codigo` (`codigo`),
  KEY `idx_servicio_categoria` (`categoria_id`),
  CONSTRAINT `fk_servicio_categoria`
    FOREIGN KEY (`categoria_id`) REFERENCES `categorias` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  Productos  (insumos/equipos fisicos que consumen los servicios:
--              camaras, SSD, RAM, switches, cable, etc.)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `productos`;
CREATE TABLE `productos` (
  `id`              INT AUTO_INCREMENT PRIMARY KEY,
  `categoria_id`    INT DEFAULT NULL,
  `nombre`          VARCHAR(160) NOT NULL,
  `codigo`          VARCHAR(40)  DEFAULT NULL,
  `descripcion`     TEXT         DEFAULT NULL,
  `unidad`          VARCHAR(30)  NOT NULL DEFAULT 'unidad',
  `precio_unitario` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `costo`           DECIMAL(12,2) DEFAULT NULL,
  `stock`           INT          DEFAULT NULL,
  `activo`          TINYINT(1)   NOT NULL DEFAULT 1,
  `creado_en`       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `actualizado_en`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_producto_codigo` (`codigo`),
  KEY `idx_producto_categoria` (`categoria_id`),
  CONSTRAINT `fk_producto_categoria`
    FOREIGN KEY (`categoria_id`) REFERENCES `categorias` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  Usuarios  (login interno del equipo SMED, con roles)
--    rol:  admin | gerencia | operaciones
--    password_hash = hash bcrypt (password_hash() de PHP)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `usuarios`;
CREATE TABLE `usuarios` (
  `id`            INT AUTO_INCREMENT PRIMARY KEY,
  `nombre`        VARCHAR(120) NOT NULL,
  `email`         VARCHAR(160) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `rol`           ENUM('admin','gerencia','operaciones') NOT NULL DEFAULT 'operaciones',
  `activo`        TINYINT(1)   NOT NULL DEFAULT 1,
  `ultimo_acceso` TIMESTAMP    NULL DEFAULT NULL,
  `creado_en`     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_usuario_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
