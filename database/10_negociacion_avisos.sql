-- =====================================================================
--  CRM SMED  ·  Estado "en negociacion" + avisos descartables
--  Importar DESPUES de 09_proyectos.sql
--
--  1) NEGOCIACION
--     Un cliente puede estar hablandose antes de pagar. Ese estado faltaba:
--       negociacion -> hablando, aun no paga  (NO cuenta para el MRR)
--       prueba      -> probando, aun no paga  (NO cuenta)
--       activo      -> paga                   (SI cuenta)
--       moroso      -> deberia pagar y no paga(NO cuenta, pero avisa)
--       cancelado   -> se fue                 (NO cuenta)
--     Los de negociacion son el "pipeline": ingreso POTENCIAL, no real.
--
--  2) AVISOS DESCARTABLES
--     La campanita permite quitar un aviso de en medio. Se guarda POR USUARIO
--     junto con una "firma" del aviso (estado + fecha de renovacion): si la
--     situacion cambia (p.ej. de "renueva pronto" pasa a "en mora"), la firma
--     cambia y el aviso VUELVE a aparecer. Descartar no es olvidar.
-- =====================================================================

SET NAMES utf8mb4;

ALTER TABLE `suscripciones`
  MODIFY COLUMN `estado`
    ENUM('negociacion','prueba','activo','moroso','cancelado') NOT NULL DEFAULT 'activo';

DROP TABLE IF EXISTS `avisos_ocultos`;

CREATE TABLE `avisos_ocultos` (
  `id`             INT AUTO_INCREMENT PRIMARY KEY,
  `usuario_id`     INT NOT NULL,
  `suscripcion_id` INT NOT NULL,
  `firma`          VARCHAR(64) NOT NULL COMMENT 'estado+renovacion: si cambia, el aviso reaparece',
  `creado_en`      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_aviso_usuario` (`usuario_id`, `suscripcion_id`),
  CONSTRAINT `fk_aviso_usuario`
    FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_aviso_suscripcion`
    FOREIGN KEY (`suscripcion_id`) REFERENCES `suscripciones` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
