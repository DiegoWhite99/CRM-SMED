-- =====================================================================
--  CRM SMED  ·  Modulo 6: Clientes y seguimiento comercial
--  Importar DESPUES de 11_permisos.sql
--
--  IDEA (arquitectura):
--    - `prospectos`  = la piscina CRUDA de la Camara de Comercio (bulk).
--                      Son leads en frio: un directorio buscable. Puede
--                      tener cientos de miles de filas. NO se les hace
--                      seguimiento uno a uno; es el material de mineria.
--    - `clientes`    = solo los que SI se estan trabajando. Aqui vive el
--                      embudo (estados), el seguimiento y los vinculos.
--                      Un prospecto se "promueve" a cliente con un clic.
--    - `cliente_vinculos`     = que servicio/producto/proyecto/cotizacion
--                      esta ligado a cada cliente.
--    - `cliente_seguimiento`  = la bitacora del cliente (notas, llamadas,
--                      cambios de estado) en orden cronologico.
--
--  Este archivo NO trae los datos de la Camara: esos se cargan aparte
--  (LOAD DATA) porque son un archivo enorme que no va al repositorio.
-- =====================================================================

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
--  PROSPECTOS  ·  pool crudo de la Camara de Comercio
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `prospectos`;
CREATE TABLE `prospectos` (
  `id`                    INT AUTO_INCREMENT PRIMARY KEY,
  `org_juridica`          VARCHAR(60)  NULL,      -- Est. Ag. Suc / Persona ...
  `categoria`             VARCHAR(120) NULL,      -- ESTABLECIMIENTO DE COMERCIO, AGENCIA...
  `fecha_matricula`       DATE         NULL,
  `razon_social`          VARCHAR(255) NOT NULL,
  `tipo_identificacion`   VARCHAR(40)  NULL,
  `numero_identificacion` VARCHAR(40)  NULL,
  `actividad_economica`   VARCHAR(255) NULL,
  `actividad_economica2`  VARCHAR(255) NULL,
  `actividad_economica3`  VARCHAR(255) NULL,
  `actividad_economica4`  VARCHAR(255) NULL,
  `tamano_empresa`        VARCHAR(60)  NULL,
  `departamento`          VARCHAR(80)  NULL,
  `municipio`             VARCHAR(80)  NULL,
  `direccion`             VARCHAR(200) NULL,
  `correo`                VARCHAR(160) NULL,
  `rep_legal`             VARCHAR(160) NULL,
  `promovido`             TINYINT NOT NULL DEFAULT 0,   -- ya es cliente
  `cliente_id`            INT NULL,                     -- a que cliente se promovio
  `creado_en`             TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_razon`  (`razon_social`),
  KEY `idx_depto`  (`departamento`),
  KEY `idx_muni`   (`municipio`),
  KEY `idx_promo`  (`promovido`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  CLIENTES  ·  los que SI se trabajan (embudo + seguimiento)
--
--  El embudo (estado) es la "mejor idea" propuesta:
--    prospecto  -> posible cliente, aun sin contactar
--    contactado -> ya se le escribio/llamo
--    interesado -> mostro interes
--    cotizado   -> se le envio cotizacion / propuesta
--    cliente    -> cerrado: cliente activo (ganado)
--    descartado -> no interesado / se perdio
-- ---------------------------------------------------------------------
--  UN mismo registro puede ser CLIENTE o PROVEEDOR (columna `rol`): se
--  comparte la ficha base y el seguimiento. Desde el pool se promueve como
--  cliente o como proveedor, y en la ficha se puede convertir de uno a otro.
--  Cada rol tiene su propio ciclo de estados:
--    cliente   (venta):    prospecto -> contactado -> interesado -> cotizado -> cliente (+descartado)
--    proveedor (registro): registrado -> evaluacion -> aprobado -> activo (+inactivo)
--  Campos propios de proveedor (NULL en clientes): categoria_suministro,
--  condiciones_pago, calificacion.
DROP TABLE IF EXISTS `clientes`;
CREATE TABLE `clientes` (
  `id`                    INT AUTO_INCREMENT PRIMARY KEY,
  `rol`                   ENUM('cliente','proveedor') NOT NULL DEFAULT 'cliente',
  `prospecto_id`          INT NULL,               -- de que prospecto salio (si aplica)
  `razon_social`          VARCHAR(255) NOT NULL,
  `tipo_cliente`          ENUM('natural','juridica') NOT NULL DEFAULT 'juridica',
  `tipo_identificacion`   VARCHAR(40)  NULL,      -- NIT / CC / CE ...
  `numero_identificacion` VARCHAR(40)  NULL,
  `contacto`              VARCHAR(160) NULL,      -- persona con quien se habla
  `rep_legal`             VARCHAR(160) NULL,
  `correo`                VARCHAR(160) NULL,
  `telefono`              VARCHAR(60)  NULL,
  `actividad_economica`   VARCHAR(255) NULL,
  `categoria_suministro`  VARCHAR(160) NULL,      -- proveedor: que nos suministra
  `condiciones_pago`      VARCHAR(120) NULL,      -- proveedor: forma/plazo de pago
  `calificacion`          TINYINT      NULL,      -- proveedor: 1..5
  `tamano_empresa`        VARCHAR(60)  NULL,
  `departamento`          VARCHAR(80)  NULL,
  `municipio`             VARCHAR(80)  NULL,
  `direccion`             VARCHAR(200) NULL,
  `estado`                ENUM('prospecto','contactado','interesado','cotizado','cliente','descartado',
                               'registrado','evaluacion','aprobado','activo','inactivo')
                          NOT NULL DEFAULT 'prospecto',
  `origen`                ENUM('camara','manual','cotizacion') NOT NULL DEFAULT 'manual',
  `notas`                 TEXT NULL,
  `proximo_seguimiento`   DATE NULL,              -- fecha del proximo contacto
  `responsable_id`        INT NULL,               -- usuario a cargo
  `creado_en`             TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `actualizado_en`        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_rol`    (`rol`),
  KEY `idx_estado` (`estado`),
  KEY `idx_tipo`   (`tipo_cliente`),
  KEY `idx_razon`  (`razon_social`),
  KEY `idx_prox`   (`proximo_seguimiento`),
  CONSTRAINT `fk_cliente_responsable`
    FOREIGN KEY (`responsable_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  VINCULOS  ·  que le vendemos / le ofrecemos a cada cliente
--  Polimorfico: tipo + ref_id apuntan a servicios/productos/proyectos/cotizaciones.
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `cliente_vinculos`;
CREATE TABLE `cliente_vinculos` (
  `id`         INT AUTO_INCREMENT PRIMARY KEY,
  `cliente_id` INT NOT NULL,
  `tipo`       ENUM('servicio','producto','proyecto','cotizacion') NOT NULL,
  `ref_id`     INT NOT NULL,
  `etiqueta`   VARCHAR(200) NULL,       -- copia del nombre, por si el origen se borra
  `nota`       VARCHAR(255) NULL,
  `creado_en`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_cliente` (`cliente_id`),
  UNIQUE KEY `uq_vinculo` (`cliente_id`,`tipo`,`ref_id`),
  CONSTRAINT `fk_vinculo_cliente`
    FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  SEGUIMIENTO  ·  la bitacora de cada cliente (timeline)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `cliente_seguimiento`;
CREATE TABLE `cliente_seguimiento` (
  `id`             INT AUTO_INCREMENT PRIMARY KEY,
  `cliente_id`     INT NOT NULL,
  `usuario_id`     INT NULL,
  `usuario_nombre` VARCHAR(120) NULL,
  `tipo`           ENUM('nota','llamada','correo','reunion','whatsapp','estado') NOT NULL DEFAULT 'nota',
  `detalle`        VARCHAR(1000) NULL,
  `estado_nuevo`   VARCHAR(30) NULL,    -- cuando tipo='estado'
  `creado_en`      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_cliente` (`cliente_id`,`creado_en`),
  CONSTRAINT `fk_seguimiento_cliente`
    FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
