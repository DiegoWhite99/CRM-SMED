-- =====================================================================
--  CRM SMED  ·  Datos iniciales (seed)
--  Importar DESPUES de 01_schema.sql
--  Origen de los servicios: "Servicios (1).xlsx"
--  Clasificacion de precios:
--    fijo            -> precio exacto
--    variable        -> visita de valoracion + cotizacion (valor_visita)
--    requerimientos  -> "depende de los requerimientos"
-- =====================================================================

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
--  Categorias (4 lineas de negocio)
-- ---------------------------------------------------------------------
INSERT INTO `categorias` (`id`, `nombre`, `slug`, `descripcion`) VALUES
  (1, 'Smed Support',  'smed-support',  'Soporte y mantenimiento tecnico de equipos'),
  (2, 'Smed Dev',      'smed-dev',      'Desarrollo de software, web y sistemas'),
  (3, 'Smed Networks', 'smed-networks', 'Redes, infraestructura y conectividad'),
  (4, 'Smed Guard',    'smed-guard',    'Videovigilancia y sistemas de seguridad');

-- ---------------------------------------------------------------------
--  Servicios
-- ---------------------------------------------------------------------

-- ===== Smed Support (categoria 1) =====
INSERT INTO `servicios`
  (`categoria_id`,`segmento`,`nombre`,`codigo`,`descripcion`,`tipo_precio`,`precio`,`valor_visita`) VALUES
  (1,'BOTH','Mantenimiento Preventivo','MPSP-01','Limpieza interna, revision general y optimizacion del sistema.','fijo',80000,NULL),
  (1,'BOTH','Formateo e instalacion de sistema operativo','FOSP-02','Instalacion limpia de Windows o Linux con drivers y configuracion basica.','fijo',65000,NULL),
  (1,'BOTH','Diagnostico tecnico de equipos','DGSP-03','Analisis completo para detectar fallas de hardware o software.','fijo',50000,NULL),
  (1,'BOTH','Reparacion de computadores','RPSP-04','Correccion de fallas fisicas o logicas en equipos.','variable',NULL,50000),
  (1,'BOTH','Optimizacion de equipos lentos','OPSP-05','Mejora de rendimiento mediante ajustes de software y sistema.','variable',NULL,50000),
  (1,'BOTH','Instalacion de software especifico','INSSP-06','Configuracion de programas necesarios para trabajo o estudio.','variable',NULL,50000),
  (1,'BOTH','Actualizacion de sistemas operativos','ACSSP-07','Instalacion de versiones actualizadas y parches del sistema.','fijo',20000,NULL),
  (1,'BOTH','Soporte tecnico remoto','SRSP-08','Resolucion de problemas a distancia.','variable',NULL,30000),
  (1,'BOTH','Soporte tecnico presencial','SPPSP-09','Intervencion tecnica en sitio.','variable',NULL,50000),
  (1,'BOTH','Migracion de datos entre equipos','MDTSP-10','Transferencia segura de archivos entre computadores.','fijo',50000,NULL),
  (1,'BOTH','Instalacion de drivers y perifericos','INSDRSP-11','Configuracion de impresoras, camaras, scanners, etc.','fijo',50000,NULL),
  (1,'BOTH','Recuperacion de archivos eliminados','BCKSP-12','Restauracion de informacion perdida.','variable',NULL,85000),
  (1,'BOTH','Instalacion de discos SSD','INSDSP-13','Mejora de velocidad mediante actualizacion de almacenamiento.','fijo',50000,NULL),
  (1,'BOTH','Actualizacion de memoria RAM','UPRASP-14','Incremento del rendimiento mediante ampliacion de memoria.','variable',NULL,NULL),
  (1,'BOTH','Diagnostico de sobrecalentamiento','GCSP-15','Evaluacion termica de equipos.','fijo',40000,NULL),
  (1,'B2B','Reinstalacion de software empresarial','B2BSP-16','Configuracion de aplicaciones de trabajo.','fijo',50000,NULL),
  (1,'BOTH','Configuracion de cuentas de usuario','DRACSP-17','Gestion de perfiles y permisos en sistemas.','fijo',20000,NULL),
  (1,'BOTH','Mantenimiento de laptops','SPLAPSP-18','Servicio tecnico especializado en portatiles.','variable',NULL,NULL),
  (1,'BOTH','Instalacion de perifericos','INPSP-19','Configuracion de dispositivos externos.','fijo',10000,NULL),
  (1,'BOTH','Instalacion de herramientas de productividad','TOLSP-21','Configuracion de suites de oficina.','fijo',20000,NULL),
  (1,'BOTH','Configuracion de almacenamiento externo','SETSDSP-22','Discos duros externos y backups locales.','variable',NULL,NULL),
  (1,'BOTH','Asesoria tecnica para compra de equipos','ASSSP-23','Recomendacion de hardware segun necesidades.','fijo',20000,NULL);

-- ===== Smed Dev (categoria 2) -- todos: depende de los requerimientos =====
INSERT INTO `servicios`
  (`categoria_id`,`segmento`,`nombre`,`codigo`,`descripcion`,`tipo_precio`,`precio`,`valor_visita`) VALUES
  (2,'B2B','Desarrollo de paginas Web Corporativas','DWSDV-01','Creacion de sitios web profesionales para empresas, con diseno moderno y optimizacion basica.','requerimientos',NULL,NULL),
  (2,'B2B','Desarrollo de landing pages','DLSDV-02','Creacion de paginas enfocadas en campanas, productos o captacion de clientes.','requerimientos',NULL,NULL),
  (2,'B2B','Desarrollo de aplicaciones web','DASDV-03','Construccion de plataformas accesibles desde navegador para gestion de procesos o datos.','requerimientos',NULL,NULL),
  (2,'B2B','Desarrollo de sistemas empresariales','DSESDV-04','Desarrollo de software personalizado para gestion interna de empresas.','requerimientos',NULL,NULL),
  (2,'B2B','Desarrollo de paneles administrativos','DPASDV-05','Creacion de dashboards para gestion de usuarios, datos o procesos empresariales.','requerimientos',NULL,NULL),
  (2,'B2B','Desarrollo de Apis','DAPSDV-06','Creacion de interfaces que permiten la comunicacion entre sistemas o plataformas.','requerimientos',NULL,NULL),
  (2,'B2B','Integracion de sistemas','ITSSDV-07','Conexion entre plataformas tecnologicas como CRMs, ERPs o servicios externos.','requerimientos',NULL,NULL),
  (2,'B2B','Automatizacion de procesos digitales','APDSDV-08','Implementacion de herramientas para eliminar tareas manuales repetitivas.','requerimientos',NULL,NULL),
  (2,'B2B','Desarrollo de portales Web','DPWSDV-09','Creacion de plataformas web con acceso para usuarios o clientes.','requerimientos',NULL,NULL),
  (2,'B2B','Desarrollo intranet empresarial','DLANSDV-10','Implementacion de plataformas internas para comunicacion y gestion de empresas.','requerimientos',NULL,NULL),
  (2,'BOTH','Mantenimiento de aplicaciones','MDEVSDV-11','Actualizacion, correccion de errores y mejoras tecnicas en sistemas web existentes.','requerimientos',NULL,NULL),
  (2,'B2B','Migracion de sitios web','MGDSDV-12','Traslado de sistemas web entre servidores o infraestructuras.','requerimientos',NULL,NULL),
  (2,'B2B','Implementacion de BD','IMBDSDV-13','Diseno e instalacion de bases de datos para aplicaciones o sistemas.','requerimientos',NULL,NULL),
  (2,'B2B','Integracion apis externas','INAPEXSDV-14','Conexion de aplicaciones con servicios de terceros como pagos, mensajeria o datos.','requerimientos',NULL,NULL),
  (2,'B2B','Desarrollo de sistemas gestion','DSGSDV-15','Plataformas para administracion de inventario, clientes o procesos empresariales.','requerimientos',NULL,NULL),
  (2,'B2B','Plataforma SaaS','DPSASDV-16','Creacion de software accesible en linea bajo modelo de servicio.','requerimientos',NULL,NULL),
  (2,'B2B','Dashboard y analiticas','ANADSDV-17','Sistemas visuales para analisis de datos empresariales.','requerimientos',NULL,NULL),
  (2,'B2B','Implementacion de autenticacion y gestion de usuarios','AUGUSDV-18','Sistemas de login, permisos y control de acceso para aplicaciones.','requerimientos',NULL,NULL),
  (2,'BOTH','Consultoria tecnologica en desarrollo','CONSDV-19','Asesoria para diseno de soluciones digitales o arquitectura de software.','requerimientos',NULL,NULL);

-- ===== Smed Networks (categoria 3) -- todos: depende de los requerimientos =====
INSERT INTO `servicios`
  (`categoria_id`,`segmento`,`nombre`,`codigo`,`descripcion`,`tipo_precio`,`precio`,`valor_visita`) VALUES
  (3,'BOTH','Instalacion de redes LAN','RLASN-01','Implementacion de redes cableadas para conectar multiples dispositivos dentro de un espacio fisico.','requerimientos',NULL,NULL),
  (3,'BOTH','Configuracion de routers','STROUSN-02','Configuracion de routers para gestionar la red interna, optimizar conectividad y aplicar seguridad basica.','requerimientos',NULL,NULL),
  (3,'BOTH','Instalacion de switches','ISWSN-03','Instalacion y configuracion de switches para expandir y administrar redes cableadas.','requerimientos',NULL,NULL),
  (3,'BOTH','Cableado estructurado','CABSN-04','Instalacion organizada de cableado de red para garantizar estabilidad, orden y facilidad de mantenimiento.','requerimientos',NULL,NULL),
  (3,'BOTH','Instalacion de puntos de red','INPOSN-05','Implementacion de tomas Ethernet para conectar dispositivos a la red cableada.','requerimientos',NULL,NULL),
  (3,'BOTH','Organizacion de cableado de red','ORACKSN-06','Reordenamiento y etiquetado de cableado existente para mejorar estabilidad y mantenimiento de la red.','requerimientos',NULL,NULL),
  (3,'BOTH','Diagnostico de red local','DIASN-07','Analisis tecnico de la red interna para detectar fallas de conectividad o rendimiento.','requerimientos',NULL,NULL),
  (3,'BOTH','Optimizacion de red interna','OPRINSN-08','Ajustes tecnicos para mejorar estabilidad, velocidad y eficiencia de la red local.','requerimientos',NULL,NULL),
  (3,'B2B','Diseno de infraestructura de red','DISINSN-09','Planificacion tecnica de redes para hogares, oficinas o entornos empresariales.','requerimientos',NULL,NULL),
  (3,'B2B','Instalacion de racks de comunicaciones','INSRSN-10','Implementacion de racks para organizar equipos de red y cableado de forma profesional.','requerimientos',NULL,NULL),
  (3,'B2B','Segmentacion de red (VLAN)','SEGSN-11','Configuracion de redes virtuales para separar trafico y mejorar seguridad y gestion.','requerimientos',NULL,NULL),
  (3,'B2B','Implementacion de servidores de red','IMPSERSN-12','Instalacion y configuracion de servidores para servicios internos o almacenamiento en red.','requerimientos',NULL,NULL),
  (3,'B2C','Configuracion de servicios de red (DHCP / DNS)','SETNETSN-13','Implementacion y configuracion de servicios de direccionamiento y resolucion dentro de la red.','requerimientos',NULL,NULL),
  (3,'B2C','Implementacion de VPN','VPNSN-14','Configuracion de redes privadas virtuales para acceso remoto seguro a la red interna.','requerimientos',NULL,NULL),
  (3,'BOTH','Instalacion de puntos de acceso WiFi','WIFSN-15','Implementacion de dispositivos inalambricos para ampliar cobertura de red.','requerimientos',NULL,NULL),
  (3,'B2C','Implementacion de WiFi empresarial','EMPWFSN-16','Diseno e instalacion de redes inalambricas optimizadas para multiples usuarios.','requerimientos',NULL,NULL),
  (3,'B2C','Monitoreo de infraestructura de red','MONIRSN-17','Supervision tecnica de dispositivos de red para detectar fallas o degradacion del servicio.','requerimientos',NULL,NULL),
  (3,'B2C','Auditoria de infraestructura de red','AUDRESN-18','Evaluacion tecnica de redes existentes para identificar problemas o mejoras necesarias.','requerimientos',NULL,NULL),
  (3,'B2C','Seguridad basica de red','SEBASSN-19','Configuracion de parametros de seguridad en routers, switches y dispositivos de red.','requerimientos',NULL,NULL),
  (3,'B2C','Consultoria en infraestructura de red','CONISN-20','Asesoria tecnica para diseno, expansion o mejora de redes tecnologicas.','requerimientos',NULL,NULL);

-- ===== Smed Guard (categoria 4) -- todos: depende de los requerimientos =====
INSERT INTO `servicios`
  (`categoria_id`,`segmento`,`nombre`,`codigo`,`descripcion`,`tipo_precio`,`precio`,`valor_visita`) VALUES
  (4,'B2C','Instalacion de camaras de seguridad','ICSG-01','Instalacion y configuracion de camaras de videovigilancia para hogares o negocios.','requerimientos',NULL,NULL),
  (4,'B2C','Configuracion de camaras IP','CCIPSG-02','Configuracion de camaras de red para monitoreo remoto.','requerimientos',NULL,NULL),
  (4,'B2B','Implementacion de sistemas de videovigilancia','ISVSG-03','Instalacion completa de infraestructura de camaras para empresas.','requerimientos',NULL,NULL),
  (4,'BOTH','Instalacion de DVR','IDVRSG-04','Configuracion de grabadores digitales para almacenamiento de video.','requerimientos',NULL,NULL),
  (4,'BOTH','Instalacion de NVR','INVRSG-05','Configuracion de grabadores de red para sistemas de camaras IP.','requerimientos',NULL,NULL),
  (4,'BOTH','Configuracion de monitoreo remoto','CMRSG-06','Configuracion de acceso a camaras desde celular o computador.','requerimientos',NULL,NULL),
  (4,'BOTH','Diagnostico de sistemas de camaras','DSCG-07','Evaluacion tecnica para detectar fallas en sistemas de videovigilancia.','requerimientos',NULL,NULL),
  (4,'BOTH','Mantenimiento preventivo de camaras','MPCSG-08','Limpieza, revision y verificacion del funcionamiento del sistema de camaras.','requerimientos',NULL,NULL),
  (4,'BOTH','Reparacion de sistemas de camaras','RSCG-09','Correccion de fallas en camaras, grabadores o cableado.','requerimientos',NULL,NULL),
  (4,'BOTH','Reconfiguracion de sistemas de videovigilancia','RSVSG-10','Ajuste y optimizacion de configuraciones de grabacion y monitoreo.','requerimientos',NULL,NULL),
  (4,'B2B','Diseno de sistema de videovigilancia','DSVSG-11','Planificacion estrategica de cobertura de camaras para instalaciones.','requerimientos',NULL,NULL),
  (4,'BOTH','Instalacion de camaras WiFi','ICWSG-12','Implementacion de camaras inalambricas para vigilancia.','requerimientos',NULL,NULL),
  (4,'BOTH','Instalacion de camaras cableadas','ICCSG-13','Instalacion de camaras mediante cableado estructurado.','requerimientos',NULL,NULL),
  (4,'B2B','Implementacion de centro de monitoreo','ICMG-14','Configuracion de estaciones de monitoreo para supervision de camaras.','requerimientos',NULL,NULL),
  (4,'BOTH','Configuracion de grabacion y almacenamiento','CGASG-15','Ajuste de parametros de grabacion y almacenamiento de video.','requerimientos',NULL,NULL),
  (4,'BOTH','Optimizacion de cobertura de camaras','OCCSG-16','Ajuste de posiciones y configuraciones para mejorar vigilancia.','requerimientos',NULL,NULL),
  (4,'B2B','Integracion de camaras con red empresarial','ICREG-17','Conexion del sistema de videovigilancia con la infraestructura de red.','requerimientos',NULL,NULL),
  (4,'BOTH','Configuracion de alertas de movimiento','CAMSG-18','Implementacion de deteccion de movimiento y notificaciones automaticas.','requerimientos',NULL,NULL),
  (4,'BOTH','Migracion de sistemas de camaras','MSCG-19','Actualizacion o cambio de infraestructura de videovigilancia.','requerimientos',NULL,NULL),
  (4,'BOTH','Consultoria en sistemas de videovigilancia','CSVSG-20','Asesoria tecnica para seleccion, diseno o expansion de sistemas de camaras.','requerimientos',NULL,NULL);

-- ---------------------------------------------------------------------
--  Productos de ejemplo (catalogo de insumos/equipos) -- edita libremente
-- ---------------------------------------------------------------------
INSERT INTO `productos`
  (`categoria_id`,`nombre`,`codigo`,`descripcion`,`unidad`,`precio_unitario`,`costo`,`stock`) VALUES
  (1,'Disco SSD 480GB','PROD-SSD480','Unidad de estado solido SATA 480GB','unidad',120000,85000,0),
  (1,'Memoria RAM 8GB DDR4','PROD-RAM8','Modulo de memoria RAM 8GB DDR4','unidad',95000,70000,0),
  (3,'Cable UTP Cat6 (metro)','PROD-UTP6','Cable de red UTP categoria 6','metro',2500,1500,0),
  (3,'Switch 8 puertos Gigabit','PROD-SW8','Switch de red 8 puertos 10/100/1000','unidad',150000,110000,0),
  (4,'Camara IP 2MP','PROD-CAMIP2','Camara de videovigilancia IP 2 megapixeles','unidad',180000,130000,0);
