-- =====================================================================
--  CRM SMED  ·  Trazabilidad cotizacion -> orden de pago
--  Importar DESPUES de 04_logs.sql
--
--  PROBLEMA QUE RESUELVE
--  Hasta ahora, al aprobar una cotizacion el boton "Orden de pago" solo
--  imprimia un PDF: no se creaba ningun registro. La orden no existia en
--  la BD, no salia en el listado y su numero se inventaba al vuelo.
--
--  SOLUCION
--  La orden pasa a ser un registro REAL en `cotizaciones` (tipo='orden'),
--  con su propio numero OP-, sus propios items, y una FOREIGN KEY
--  `origen_id` que apunta a la cotizacion de la que nacio.
--
--    cotizaciones
--      id=10  tipo=cotizacion  COT-2026-0010  origen_id=NULL
--      id=15  tipo=orden       OP-2026-0015   origen_id=10   <-- FK
--
--  origen_id queda NULL en:
--    - las cotizaciones (obvio),
--    - las ordenes DIRECTAS (mantenimiento sin cotizacion previa).
--
--  ON DELETE SET NULL: si se borra la cotizacion, la orden sobrevive
--  (es un documento de cobro; no debe evaporarse), solo pierde el enlace.
-- =====================================================================

SET NAMES utf8mb4;

ALTER TABLE `cotizaciones`
  ADD COLUMN `origen_id` INT DEFAULT NULL COMMENT 'Cotizacion de la que nacio esta orden de pago'
    AFTER `tipo`,
  ADD KEY `idx_cotizacion_origen` (`origen_id`),
  ADD CONSTRAINT `fk_cotizacion_origen`
    FOREIGN KEY (`origen_id`) REFERENCES `cotizaciones` (`id`) ON DELETE SET NULL;
