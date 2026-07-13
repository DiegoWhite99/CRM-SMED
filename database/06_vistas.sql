-- =====================================================================
--  CRM SMED  ·  Vistas de consulta
--  Importar DESPUES de 05_orden_origen.sql
--
--  Cotizaciones y ordenes viven en la MISMA tabla (`cotizaciones`),
--  separadas por la columna `tipo`. Eso evita duplicar el esquema, pero
--  hace incomodo consultarlas: hay que acordarse del WHERE tipo=...
--
--  Estas VISTAS son "tablas virtuales" (un SELECT con nombre). Permiten
--  escribir en la consola SQL:
--
--      SELECT * FROM orden_de_pago;
--      SELECT * FROM cotizacion;
--
--  Los datos NO se duplican: la vista lee siempre de `cotizaciones`, asi
--  que siempre esta al dia. Son de solo lectura para nuestro uso.
-- =====================================================================

SET NAMES utf8mb4;

DROP VIEW IF EXISTS `orden_de_pago`;
DROP VIEW IF EXISTS `cotizacion`;

-- Ordenes de pago (directas y las generadas desde una cotizacion).
-- `cotizacion_origen` trae el numero de la cotizacion de la que nacio.
CREATE VIEW `orden_de_pago` AS
SELECT
    c.id,
    c.numero,
    c.origen_id,
    o.numero            AS cotizacion_origen,
    c.asunto,
    c.cliente_nombre,
    c.cliente_nit,
    c.cliente_contacto,
    c.cliente_telefono,
    c.cliente_email,
    c.cliente_ciudad,
    c.segmento,
    c.forma_pago,
    c.anticipo,
    c.notas             AS trabajo_realizado,
    c.subtotal,
    c.descuento,
    c.recargo,
    c.total,
    c.utilidad_total,
    c.estado,
    u.nombre            AS creada_por,
    c.creado_en,
    c.actualizado_en
FROM cotizaciones c
LEFT JOIN cotizaciones o ON o.id = c.origen_id
LEFT JOIN usuarios     u ON u.id = c.usuario_id
WHERE c.tipo = 'orden';

-- Cotizaciones (sin las ordenes).
CREATE VIEW `cotizacion` AS
SELECT
    c.id,
    c.numero,
    c.asunto,
    c.cliente_nombre,
    c.cliente_nit,
    c.cliente_contacto,
    c.cliente_telefono,
    c.cliente_email,
    c.cliente_ciudad,
    c.segmento,
    c.forma_pago,
    c.anticipo,
    c.notas,
    c.subtotal,
    c.descuento,
    c.recargo,
    c.total,
    c.utilidad_total,
    c.estado,
    u.nombre AS creada_por,
    c.creado_en,
    c.actualizado_en
FROM cotizaciones c
LEFT JOIN usuarios u ON u.id = c.usuario_id
WHERE c.tipo = 'cotizacion';
