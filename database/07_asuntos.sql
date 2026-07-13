-- =====================================================================
--  CRM SMED  ·  Asuntos (tipos de trabajo) y su catalogo asociado
--  Importar DESPUES de 06_vistas.sql
--
--  QUE RESUELVE
--  El "Asunto" de una cotizacion era texto libre. Ahora es ademas un
--  desplegable de tipos de trabajo (PC Gamer, Mantenimiento preventivo,
--  Cableado de red...). Al elegir uno, el selector "Agregar del catalogo"
--  se filtra y muestra SOLO los servicios/productos de ese asunto.
--
--  El texto libre sigue funcionando: puedes escribir un asunto que no
--  este en la lista (entonces el catalogo no se filtra).
--
--    asuntos            un tipo de trabajo ("PC Gamer")
--    asunto_items       que servicios/productos suele llevar
--    cotizaciones.asunto_id   FK opcional: que asunto se eligio
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `asunto_items`;
DROP TABLE IF EXISTS `asuntos`;

CREATE TABLE `asuntos` (
  `id`          INT AUTO_INCREMENT PRIMARY KEY,
  `nombre`      VARCHAR(120) NOT NULL,
  `descripcion` VARCHAR(255) DEFAULT NULL,
  `activo`      TINYINT(1)   NOT NULL DEFAULT 1,
  `orden`       INT          NOT NULL DEFAULT 0,
  `creado_en`   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_asunto_nombre` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cada fila enlaza el asunto con UN servicio o UN producto.
CREATE TABLE `asunto_items` (
  `id`          INT AUTO_INCREMENT PRIMARY KEY,
  `asunto_id`   INT NOT NULL,
  `servicio_id` INT DEFAULT NULL,
  `producto_id` INT DEFAULT NULL,
  KEY `idx_ai_asunto` (`asunto_id`),
  CONSTRAINT `fk_ai_asunto`   FOREIGN KEY (`asunto_id`)   REFERENCES `asuntos` (`id`)   ON DELETE CASCADE,
  CONSTRAINT `fk_ai_servicio` FOREIGN KEY (`servicio_id`) REFERENCES `servicios` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ai_producto` FOREIGN KEY (`producto_id`) REFERENCES `productos` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chk_ai_uno` CHECK (
    (`servicio_id` IS NOT NULL AND `producto_id` IS NULL) OR
    (`servicio_id` IS NULL AND `producto_id` IS NOT NULL)
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Que asunto se eligio en la cotizacion (NULL si se escribio texto libre).
ALTER TABLE `cotizaciones`
  ADD COLUMN `asunto_id` INT DEFAULT NULL COMMENT 'Asunto elegido del desplegable' AFTER `asunto`,
  ADD KEY `idx_cotizacion_asunto` (`asunto_id`),
  ADD CONSTRAINT `fk_cotizacion_asunto`
    FOREIGN KEY (`asunto_id`) REFERENCES `asuntos` (`id`) ON DELETE SET NULL;

SET FOREIGN_KEY_CHECKS = 1;

-- =====================================================================
--  SIEMBRA: asuntos de ejemplo con lo que suele llevar cada uno.
--  Se enlazan por CODIGO (no por id) para no depender del autoincrement.
-- =====================================================================

INSERT INTO `asuntos` (`nombre`, `descripcion`, `orden`) VALUES
  ('PC Gamer',                  'Armado / mejora de equipo gamer',            1),
  ('Mantenimiento preventivo',  'Limpieza, revision y optimizacion',          2),
  ('Formateo e instalacion',    'Formateo, sistema operativo y software',     3),
  ('Mejora de equipo (upgrade)','Ampliacion de RAM y disco SSD',              4),
  ('Cableado de red',           'Red estructurada, cableado y switches',      5),
  ('Instalacion CCTV',          'Camaras de seguridad y monitoreo',           6);

-- --- PC Gamer: ensamble/upgrade + los componentes ---------------------
INSERT INTO `asunto_items` (`asunto_id`, `servicio_id`)
SELECT a.id, s.id FROM asuntos a JOIN servicios s
  ON s.codigo IN ('ASSSP-23','INSDSP-13','UPRASP-14','GCSP-15','INSDRSP-11','FOSP-02','OPSP-05','INPSP-19')
WHERE a.nombre = 'PC Gamer';
INSERT INTO `asunto_items` (`asunto_id`, `producto_id`)
SELECT a.id, p.id FROM asuntos a JOIN productos p
  ON p.codigo IN ('PROD-SSD480','PROD-RAM8')
WHERE a.nombre = 'PC Gamer';

-- --- Mantenimiento preventivo ----------------------------------------
INSERT INTO `asunto_items` (`asunto_id`, `servicio_id`)
SELECT a.id, s.id FROM asuntos a JOIN servicios s
  ON s.codigo IN ('MPSP-01','DGSP-03','OPSP-05','GCSP-15','SPLAPSP-18')
WHERE a.nombre = 'Mantenimiento preventivo';

-- --- Formateo e instalacion ------------------------------------------
INSERT INTO `asunto_items` (`asunto_id`, `servicio_id`)
SELECT a.id, s.id FROM asuntos a JOIN servicios s
  ON s.codigo IN ('FOSP-02','ACSSP-07','INSSP-06','INSDRSP-11','MDTSP-10','TOLSP-21','DRACSP-17')
WHERE a.nombre = 'Formateo e instalacion';

-- --- Mejora de equipo (upgrade) --------------------------------------
INSERT INTO `asunto_items` (`asunto_id`, `servicio_id`)
SELECT a.id, s.id FROM asuntos a JOIN servicios s
  ON s.codigo IN ('INSDSP-13','UPRASP-14','MDTSP-10','SETSDSP-22','ASSSP-23')
WHERE a.nombre = 'Mejora de equipo (upgrade)';
INSERT INTO `asunto_items` (`asunto_id`, `producto_id`)
SELECT a.id, p.id FROM asuntos a JOIN productos p
  ON p.codigo IN ('PROD-SSD480','PROD-RAM8')
WHERE a.nombre = 'Mejora de equipo (upgrade)';

-- --- Cableado de red: todos los servicios de Smed Networks -----------
INSERT INTO `asunto_items` (`asunto_id`, `servicio_id`)
SELECT a.id, s.id FROM asuntos a JOIN servicios s ON s.categoria_id = 3
WHERE a.nombre = 'Cableado de red';
INSERT INTO `asunto_items` (`asunto_id`, `producto_id`)
SELECT a.id, p.id FROM asuntos a JOIN productos p
  ON p.codigo IN ('PROD-UTP6','PROD-SW8')
WHERE a.nombre = 'Cableado de red';

-- --- Instalacion CCTV: todos los servicios de Smed Guard -------------
INSERT INTO `asunto_items` (`asunto_id`, `servicio_id`)
SELECT a.id, s.id FROM asuntos a JOIN servicios s ON s.categoria_id = 4
WHERE a.nombre = 'Instalacion CCTV';
INSERT INTO `asunto_items` (`asunto_id`, `producto_id`)
SELECT a.id, p.id FROM asuntos a JOIN productos p
  ON p.codigo IN ('PROD-CAMIP2','PROD-UTP6')
WHERE a.nombre = 'Instalacion CCTV';
