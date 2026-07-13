-- =====================================================================
--  CRM SMED  ·  Modulo 5: Usuarios y permisos granulares
--  Importar DESPUES de 10_negociacion_avisos.sql
--
--  ANTES: solo habia 3 roles fijos (admin / gerencia / operaciones) y no
--  existia pantalla para dar de alta a nadie. Habia 1 solo usuario.
--
--  AHORA: cada usuario tiene una lista de PERMISOS marcables con casillas.
--    - El rol sigue existiendo (compatibilidad y como atajo).
--    - El rol `admin` lo puede TODO, siempre. No se le pueden quitar
--      permisos: si no, un admin podria dejarse fuera del sistema.
--    - Los demas roles solo pueden lo que tengan marcado.
--
--  NOTA DE SEGURIDAD: aqui NO se crea ningun usuario ni contraseña.
--  Este archivo va al repositorio (publico). Los usuarios se crean desde
--  la pantalla Admin del CRM.
-- =====================================================================

SET NAMES utf8mb4;

DROP TABLE IF EXISTS `usuario_permisos`;

CREATE TABLE `usuario_permisos` (
  `id`         INT AUTO_INCREMENT PRIMARY KEY,
  `usuario_id` INT NOT NULL,
  `permiso`    VARCHAR(40) NOT NULL,
  `creado_en`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_usuario_permiso` (`usuario_id`, `permiso`),
  KEY `idx_permiso` (`permiso`),
  CONSTRAINT `fk_permiso_usuario`
    FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
