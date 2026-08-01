-- =====================================================================
--  CRM SMED  ·  Modulo 8: Control de Gastos (finanzas)
--  Importar DESPUES de 12_clientes.sql
--
--  Tres cifras que maneja el negocio:
--    BASE       = plata real que YA entro. Son los movimientos de tipo
--                 'ingreso' (registrados a mano) MAS las ordenes de pago
--                 con el pago confirmado.
--    EGRESOS    = gastos operativos (licencias, comida, viaticos, nomina...),
--                 movimientos de tipo 'egreso'.
--    PROYECCION = suma de las ordenes de pago emitidas pero AUN SIN confirmar.
--                 Cuando se confirma el pago, esa orden deja la proyeccion y
--                 pasa a la base (plata real).
--
--  Por eso se agregan a `cotizaciones` (donde viven las ordenes de pago) las
--  columnas pago_confirmado + fecha_pago.
-- =====================================================================

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
--  MOVIMIENTOS  ·  ingresos manuales (base) y egresos (gastos)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `movimientos`;
CREATE TABLE `movimientos` (
  `id`            INT AUTO_INCREMENT PRIMARY KEY,
  `tipo`          ENUM('ingreso','egreso') NOT NULL,
  `categoria`     VARCHAR(40) NOT NULL DEFAULT 'otros',
  `concepto`      VARCHAR(200) NOT NULL,
  `monto`         BIGINT NOT NULL,               -- pesos colombianos enteros
  `fecha`         DATE NOT NULL,
  `notas`         VARCHAR(500) NULL,
  `creado_por`    INT NULL,
  `creado_nombre` VARCHAR(120) NULL,
  `creado_en`     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_fecha` (`fecha`),
  KEY `idx_tipo`  (`tipo`),
  KEY `idx_cat`   (`categoria`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  Ordenes de pago: marca de pago confirmado (para base vs proyeccion)
-- ---------------------------------------------------------------------
ALTER TABLE `cotizaciones`
  ADD COLUMN `pago_confirmado` TINYINT NOT NULL DEFAULT 0,
  ADD COLUMN `fecha_pago`      DATE NULL;
