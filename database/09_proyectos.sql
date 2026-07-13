-- =====================================================================
--  CRM SMED  ·  Modulo 4: Proyectos (plataformas SaaS) y suscripciones
--  Importar DESPUES de 08 (o del ultimo que exista)
--
--  LA IDEA
--    proyecto      = una plataforma que SMED desarrolla y VENDE
--                    (SMED Bakery, SMED Sports, SMED Academy...)
--    suscripcion   = un cliente que la compro y paga una cuota
--                    (B2B o B2C, con su plan, su cuota y su renovacion)
--
--  De ahi sale el MRR (ingreso recurrente mensual), que es la cifra que
--  de verdad importa en un negocio de plataformas:
--      cuota mensual -> cuenta tal cual
--      cuota anual   -> se divide entre 12
--      solo cuentan las suscripciones en estado 'activo'
--
--  El estado de actividad (en linea / caida) se guarda cacheado en el
--  propio proyecto: se refresca al abrir la pantalla, no en cada consulta.
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `suscripciones`;
DROP TABLE IF EXISTS `proyectos`;

CREATE TABLE `proyectos` (
  `id`             INT AUTO_INCREMENT PRIMARY KEY,
  `nombre`         VARCHAR(120) NOT NULL,
  `descripcion`    VARCHAR(255) DEFAULT NULL,
  `url`            VARCHAR(255) DEFAULT NULL COMMENT 'NULL si aun no esta publicada',
  `emoji`          VARCHAR(8)   DEFAULT NULL COMMENT 'Icono de la tarjeta',
  `estado`         ENUM('produccion','beta','desarrollo','pausado') NOT NULL DEFAULT 'desarrollo',
  `activo`         TINYINT(1)   NOT NULL DEFAULT 1,
  `orden`          INT          NOT NULL DEFAULT 0,

  -- Cache del ultimo chequeo de actividad (ping)
  `ping_ok`        TINYINT(1)   DEFAULT NULL COMMENT '1 en linea · 0 caida · NULL sin comprobar',
  `ping_ms`        INT          DEFAULT NULL,
  `ping_codigo`    SMALLINT     DEFAULT NULL COMMENT 'Codigo HTTP de la ultima respuesta',
  `ping_en`        DATETIME     DEFAULT NULL,

  `creado_en`      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_proyecto_nombre` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `suscripciones` (
  `id`                 INT AUTO_INCREMENT PRIMARY KEY,
  `proyecto_id`        INT NOT NULL,

  -- Cliente que compro la plataforma
  `cliente_nombre`     VARCHAR(160) NOT NULL,
  `cliente_nit`        VARCHAR(40)  DEFAULT NULL,
  `cliente_contacto`   VARCHAR(120) DEFAULT NULL,
  `cliente_email`      VARCHAR(160) DEFAULT NULL,
  `cliente_telefono`   VARCHAR(60)  DEFAULT NULL,
  `segmento`           ENUM('B2B','B2C') NOT NULL DEFAULT 'B2C',

  -- Que paga y cada cuanto
  `plan`               VARCHAR(80)   DEFAULT NULL COMMENT 'Basico, Pro, Enterprise...',
  `precio`             DECIMAL(12,2) NOT NULL DEFAULT 0,
  `periodicidad`       ENUM('mensual','anual') NOT NULL DEFAULT 'mensual',
  `estado`             ENUM('prueba','activo','moroso','cancelado') NOT NULL DEFAULT 'activo',

  `fecha_inicio`       DATE DEFAULT NULL,
  `proxima_renovacion` DATE DEFAULT NULL,

  -- Instancia propia del cliente, si la tiene (ej. donaana.bakery.smedtech.com.co)
  `url_instancia`      VARCHAR(255) DEFAULT NULL,

  -- De que cotizacion nacio (si nacio de una)
  `cotizacion_id`      INT DEFAULT NULL,

  `notas`              TEXT DEFAULT NULL,
  `creado_en`          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `actualizado_en`     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

  KEY `idx_sus_proyecto` (`proyecto_id`),
  KEY `idx_sus_estado`   (`estado`),
  KEY `idx_sus_renov`    (`proxima_renovacion`),
  CONSTRAINT `fk_sus_proyecto`
    FOREIGN KEY (`proyecto_id`) REFERENCES `proyectos` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sus_cotizacion`
    FOREIGN KEY (`cotizacion_id`) REFERENCES `cotizaciones` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- =====================================================================
--  SIEMBRA: las plataformas reales de SMED (segun smedtech.com.co)
-- =====================================================================
INSERT INTO `proyectos` (`nombre`, `descripcion`, `url`, `emoji`, `estado`, `orden`) VALUES
  ('SMED Bakery',  'Gestion de panaderia: menu QR, pedidos, inventario y analitica de ventas con IA',
                   'https://bakery.smedtech.com.co/',  '🥖', 'produccion', 1),
  ('SMED Sports',  'Gestion de gimnasios: membresias, rutinas, asistencia y seguimiento de resultados',
                   'https://betagym.smedtech.com.co/', '💪', 'beta',       2),
  ('SMED Academy', 'Infraestructura educativa (integracion con Moodle)',
                   NULL, '🎓', 'desarrollo', 3),
  ('SMED Home',    'Domotica: automatizacion de iluminacion y seguridad del hogar',
                   NULL, '🏠', 'desarrollo', 4),
  ('SMED Agro',    'Automatizacion agricola con sensores inteligentes e IA',
                   NULL, '🌱', 'desarrollo', 5);
