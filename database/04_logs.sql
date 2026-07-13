-- =====================================================================
--  CRM SMED  ·  Modulo 3: Bitacora de auditoria (logs)
--  Importar DESPUES de 01_schema.sql, 02_seed.sql y 03_cotizaciones.sql
--
--  Registra QUIEN hizo QUE y CUANDO sobre los datos del CRM.
--    - accion : crear | editar | eliminar | estado | login | login_fallido | consulta_sql
--    - entidad: cotizacion | orden | servicio | producto | usuario | sistema
--    - detalle: texto legible ("COT-2026-0048 · Cliente X · total 1.200.000")
--    - datos  : JSON opcional con el antes/despues (para depurar)
--
--  El usuario_id queda en NULL si se borra el usuario (la bitacora se conserva,
--  y usuario_nombre guarda una copia del nombre para no perder el rastro).
-- =====================================================================

SET NAMES utf8mb4;

DROP TABLE IF EXISTS `auditoria`;

CREATE TABLE `auditoria` (
  `id`             INT AUTO_INCREMENT PRIMARY KEY,
  `usuario_id`     INT          DEFAULT NULL,
  `usuario_nombre` VARCHAR(120) DEFAULT NULL,
  `accion`         VARCHAR(30)  NOT NULL,
  `entidad`        VARCHAR(30)  NOT NULL DEFAULT 'sistema',
  `entidad_id`     INT          DEFAULT NULL,
  `detalle`        VARCHAR(500) DEFAULT NULL,
  `datos`          TEXT         DEFAULT NULL,
  `ip`             VARCHAR(45)  DEFAULT NULL,
  `creado_en`      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_audit_usuario` (`usuario_id`),
  KEY `idx_audit_fecha`   (`creado_en`),
  KEY `idx_audit_accion`  (`accion`),
  KEY `idx_audit_entidad` (`entidad`, `entidad_id`),
  CONSTRAINT `fk_audit_usuario`
    FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
