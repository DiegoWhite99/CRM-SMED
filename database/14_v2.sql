-- =====================================================================
--  CRM SMED  ·  VERSION 2.0.0
--  Importar DESPUES de 13_finanzas.sql
--
--  1. ARCHIVADO: los registros ya no se borran. Pasan a "archivado"
--     (archivado_en / archivado_por) y se pueden restaurar. A los 2 años de
--     archivados se programa su eliminacion definitiva, con aviso 5 dias
--     antes y SOLO si un admin la aprueba (tabla archivo_purgas).
--  2. NOMENCLATURA del catalogo: S + pilar + consecutivo  ->  SD-001,
--     SN-001, SS-001. Pilares: D = Smed Dev, N = Smed Networks (incluye
--     Smed Guard), S = Smed Support. Servicios y productos de un mismo
--     pilar comparten consecutivo. El codigo viejo queda en codigo_anterior.
--  3. ORDENES -> CLIENTES: cotizaciones.cliente_id enlaza la orden de pago
--     con el cliente al que se le emitio (se crea solo si no existe).
--  4. FINANZAS: gastos fijos (con dia de pago y alerta) vs variables, y
--     se archivan los ingresos manuales registrados hasta hoy (base en $0).
--  5. AGENTE financiero (Groq): historial de reportes y consultas.
-- =====================================================================

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
--  1. ARCHIVADO (columnas en cada tabla que antes se borraba)
-- ---------------------------------------------------------------------
ALTER TABLE `servicios`     ADD COLUMN `archivado_en` DATETIME NULL, ADD COLUMN `archivado_por` INT NULL, ADD KEY `idx_archivado` (`archivado_en`);
ALTER TABLE `productos`     ADD COLUMN `archivado_en` DATETIME NULL, ADD COLUMN `archivado_por` INT NULL, ADD KEY `idx_archivado` (`archivado_en`);
ALTER TABLE `cotizaciones`  ADD COLUMN `archivado_en` DATETIME NULL, ADD COLUMN `archivado_por` INT NULL, ADD KEY `idx_archivado` (`archivado_en`);
ALTER TABLE `clientes`      ADD COLUMN `archivado_en` DATETIME NULL, ADD COLUMN `archivado_por` INT NULL, ADD KEY `idx_archivado` (`archivado_en`);
ALTER TABLE `movimientos`   ADD COLUMN `archivado_en` DATETIME NULL, ADD COLUMN `archivado_por` INT NULL, ADD KEY `idx_archivado` (`archivado_en`);
ALTER TABLE `proyectos`     ADD COLUMN `archivado_en` DATETIME NULL, ADD COLUMN `archivado_por` INT NULL, ADD KEY `idx_archivado` (`archivado_en`);
ALTER TABLE `suscripciones` ADD COLUMN `archivado_en` DATETIME NULL, ADD COLUMN `archivado_por` INT NULL, ADD KEY `idx_archivado` (`archivado_en`);
ALTER TABLE `asuntos`       ADD COLUMN `archivado_en` DATETIME NULL, ADD COLUMN `archivado_por` INT NULL, ADD KEY `idx_archivado` (`archivado_en`);
ALTER TABLE `usuarios`      ADD COLUMN `archivado_en` DATETIME NULL, ADD COLUMN `archivado_por` INT NULL, ADD KEY `idx_archivado` (`archivado_en`);

-- Eliminaciones programadas. Cada fila agrupa los registros archivados hasta
-- `corte`: se eliminan cuando cumplen 2 años, y solo si estado='aprobada'.
DROP TABLE IF EXISTS `archivo_purgas`;
CREATE TABLE `archivo_purgas` (
  `id`               INT AUTO_INCREMENT PRIMARY KEY,
  `desde`            DATETIME NOT NULL COMMENT 'Archivado mas antiguo que cubre',
  `corte`            DATETIME NOT NULL COMMENT 'Cubre lo archivado hasta esta fecha',
  `fecha_programada` DATE NOT NULL     COMMENT 'Dia en que lo mas antiguo cumple 2 años',
  `estado`           ENUM('pendiente','aprobada','ejecutada') NOT NULL DEFAULT 'pendiente',
  `aprobado_por`     INT NULL,
  `aprobado_nombre`  VARCHAR(120) NULL,
  `aprobado_en`      DATETIME NULL,
  `ejecutado_en`     DATETIME NULL,
  `eliminados`       INT NOT NULL DEFAULT 0,
  `creado_en`        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_estado` (`estado`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  2. NOMENCLATURA  S + pilar + consecutivo
-- ---------------------------------------------------------------------
ALTER TABLE `categorias` ADD COLUMN `pilar` CHAR(1) NOT NULL DEFAULT 'S' COMMENT 'D=Dev, N=Networks, S=Support';
UPDATE `categorias` SET `pilar` = 'S' WHERE `slug` = 'smed-support';
UPDATE `categorias` SET `pilar` = 'D' WHERE `slug` = 'smed-dev';
UPDATE `categorias` SET `pilar` = 'N' WHERE `slug` IN ('smed-networks', 'smed-guard');

ALTER TABLE `servicios` ADD COLUMN `codigo_anterior` VARCHAR(30) NULL AFTER `codigo`;
ALTER TABLE `productos` ADD COLUMN `codigo_anterior` VARCHAR(40) NULL AFTER `codigo`;

-- Todo producto debe pertenecer a un pilar: los que no tenian categoria van a Support.
UPDATE `productos` SET `categoria_id` = (SELECT id FROM categorias WHERE slug = 'smed-support')
 WHERE `categoria_id` IS NULL;

-- Consecutivo por pilar (compartido por servicios y productos).
DROP TABLE IF EXISTS `codigo_secuencias`;
CREATE TABLE `codigo_secuencias` (
  `pilar`  CHAR(1) PRIMARY KEY,
  `ultimo` INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Renumerar el catalogo actual: dentro de cada pilar, primero los servicios
-- (por categoria y nombre) y luego los productos.
DROP TEMPORARY TABLE IF EXISTS `_nuevos_codigos`;
CREATE TEMPORARY TABLE `_nuevos_codigos` AS
SELECT t, id, pilar,
       ROW_NUMBER() OVER (PARTITION BY pilar ORDER BY orden_t, cat, nombre, id) AS n
  FROM (
    SELECT 's' AS t, s.id, c.pilar, 0 AS orden_t, s.categoria_id AS cat, s.nombre
      FROM servicios s JOIN categorias c ON c.id = s.categoria_id
    UNION ALL
    SELECT 'p', p.id, c.pilar, 1, p.categoria_id, p.nombre
      FROM productos p JOIN categorias c ON c.id = p.categoria_id
  ) x;

UPDATE servicios s JOIN _nuevos_codigos n ON n.t = 's' AND n.id = s.id
   SET s.codigo_anterior = s.codigo,
       s.codigo = CONCAT('S', n.pilar, '-', LPAD(n.n, 3, '0'));
UPDATE productos p JOIN _nuevos_codigos n ON n.t = 'p' AND n.id = p.id
   SET p.codigo_anterior = p.codigo,
       p.codigo = CONCAT('S', n.pilar, '-', LPAD(n.n, 3, '0'));

INSERT INTO codigo_secuencias (pilar, ultimo) VALUES ('D', 0), ('N', 0), ('S', 0);
UPDATE codigo_secuencias q
   JOIN (SELECT pilar, MAX(n) m FROM _nuevos_codigos GROUP BY pilar) x ON x.pilar = q.pilar
   SET q.ultimo = x.m;
DROP TEMPORARY TABLE `_nuevos_codigos`;

-- ---------------------------------------------------------------------
--  3. ORDENES DE PAGO -> CLIENTES
-- ---------------------------------------------------------------------
ALTER TABLE `cotizaciones`
  ADD COLUMN `cliente_id` INT NULL COMMENT 'Cliente (modulo Clientes) al que se emitio la orden',
  ADD KEY `idx_cotizacion_cliente` (`cliente_id`),
  ADD CONSTRAINT `fk_cotizacion_cliente` FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`) ON DELETE SET NULL;

-- ---------------------------------------------------------------------
--  4. FINANZAS: gastos fijos vs variables
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `gastos_fijos`;
CREATE TABLE `gastos_fijos` (
  `id`             INT AUTO_INCREMENT PRIMARY KEY,
  `concepto`       VARCHAR(200) NOT NULL,
  `categoria`      VARCHAR(40)  NOT NULL DEFAULT 'otros',
  `monto`          BIGINT       NOT NULL,              -- valor esperado de cada pago
  `periodicidad`   ENUM('mensual','anual') NOT NULL DEFAULT 'mensual',
  `dia_pago`       TINYINT      NOT NULL DEFAULT 1,    -- dia del mes (1-31)
  `mes_pago`       TINYINT      NULL,                  -- solo anual (1-12)
  `auto_detectado` TINYINT(1)   NOT NULL DEFAULT 0,    -- lo creo el sistema al ver que se repite
  `notas`          VARCHAR(500) NULL,
  `activo`         TINYINT(1)   NOT NULL DEFAULT 1,
  `creado_por`     INT NULL,
  `creado_en`      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `archivado_en`   DATETIME NULL,
  `archivado_por`  INT NULL,
  KEY `idx_archivado` (`archivado_en`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `movimientos`
  ADD COLUMN `naturaleza`    ENUM('variable','fijo') NOT NULL DEFAULT 'variable' AFTER `tipo`,
  ADD COLUMN `gasto_fijo_id` INT NULL AFTER `naturaleza`,
  ADD KEY `idx_gasto_fijo` (`gasto_fijo_id`),
  ADD CONSTRAINT `fk_mov_gasto_fijo` FOREIGN KEY (`gasto_fijo_id`) REFERENCES `gastos_fijos` (`id`) ON DELETE SET NULL;

-- Ingresos en cero: los ingresos manuales registrados hasta hoy se archivan.
UPDATE `movimientos` SET `archivado_en` = NOW() WHERE `tipo` = 'ingreso' AND `archivado_en` IS NULL;

-- ---------------------------------------------------------------------
--  5. AGENTE FINANCIERO (Groq): historial
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `agente_consultas`;
CREATE TABLE `agente_consultas` (
  `id`             INT AUTO_INCREMENT PRIMARY KEY,
  `mes`            CHAR(7)      NOT NULL,              -- 'YYYY-MM' analizado
  `tipo`           ENUM('reporte','pregunta') NOT NULL DEFAULT 'pregunta',
  `pregunta`       TEXT NULL,
  `respuesta`      MEDIUMTEXT NOT NULL,
  `modelo`         VARCHAR(80) NULL,
  `usuario_id`     INT NULL,
  `usuario_nombre` VARCHAR(120) NULL,
  `creado_en`      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_mes` (`mes`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
