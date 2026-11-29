# Bitácora · CRM SMED

Registro fechado del trabajo en el proyecto. Entrada más reciente arriba.

## 2026-11-29 · v2.0.2 · responsive (telefonos) + modal de usuarios

- **Modal "Editar usuario"**: las casillas de permisos se salían del cuadro y no se llegaba a
  Guardar. El `<form>` no heredaba el alto máximo del cuadro; ahora es columna flex con
  `min-height:0`, el cuerpo se desplaza por dentro y los botones quedan siempre visibles.
- **Responsive (≤640 px)**: barra superior sin desbordes (solo logo en ≤480 px), sin la sombra del
  menú cerrado asomando; cabeceras con botones debajo del título; tablas que se deslizan de lado
  (códigos y fechas en una línea); sub-pestañas en una fila deslizable; filtros de dos en dos;
  campanita a lo ancho; modales a pantalla; informe con KPIs en 2 columnas y meses sin año.
  *Verificado* con capturas a 390 px de Control de Gastos, informe, servicios, cotizaciones,
  clientes, archivo y el modal de usuarios.
- Permisos renombrados: "Eliminar" → "Archivar" (cotizaciones y catálogo).

## 2026-11-29 · Hotfix v2.0.1 · el CRM se cayó al crear el primer gasto fijo

- **Causa:** `estadoGastoFijo()` comparaba `DATE_FORMAT(fecha,'%Y-%m') = ?`. En producción la
  colación de la conexión (`utf8mb4_general_ci`) no coincide con la de las tablas
  (`utf8mb4_unicode_ci`) → error 1267 "Illegal mix of collations". Como la campanita revisa los
  gastos fijos en la cabecera, se cayeron todas las páginas en cuanto existió el primer gasto fijo.
  En local (Docker) no se reproducía.
- **Arreglo:** comparar por rango de fechas (`fecha BETWEEN ? AND ?`). *Verificado en producción:*
  finanzas, informe, inicio, archivo (con búsqueda), clientes, órdenes y servicios cargan bien.

## 2026-11-29 · Versión 2.0.0

- **Archivado en vez de borrado** en todo el CRM (`includes/archivo.php`, `archivo.php`). Purga
  definitiva a los 2 años con aviso 5 días antes en la campanita y **aprobación obligatoria** de un
  admin (tabla `archivo_purgas`), con respaldo Excel previo. *Verificado:* archivar → restaurar →
  purga programada → sin aprobar no borra → aprobada borra y queda en la bitácora.
- **Códigos SD/SN/SS-###** para servicios y productos (Guard = SN). Se renumeró el catálogo
  (81 servicios + 5 productos); el código viejo queda en `codigo_anterior`.
- **Órdenes de pago → Clientes** automático (`sincronizarClienteDeOrden`), con vínculo a la orden y
  seguimiento post-venta a 7 días. *Ojo con los datos de prueba:* "SMED" y "Dario" comparten el NIT
  901958992-1, así que quedaron como un solo cliente.
- **Catálogo:** exportar Excel/PDF/CSV e **importar** `.xlsx`/`.csv` con vista previa
  (`catalogo_importar.php`; lector de `.xlsx` en PHP puro, sin `ZipArchive`). *Verificado* con un
  Excel exportado (40 filas reconocidas) y un CSV con fila nueva, actualización y error.
- **Control de Gastos:** gastos fijos con alertas, detección automática de recurrentes, órdenes
  pendientes con días, ingresos previos archivados, **informe mensual** con gráficas + PDF/Excel.
- **Asesor financiero con Groq** (`openai/gpt-oss-120b`, respaldo automático a otros modelos).
  Clave en el nuevo archivo **`.env`** (fuera de git, bloqueado por `.htaccess`).
- Migración `database/14_v2.sql`. Respaldo local previo en el scratchpad de la sesión.
- **Desplegado en producción** (`crm.smedtech.com.co`, por SSH + rsync, sin `setup.php`). Respaldo
  previo en el servidor: `~/backups_crm/crm_archivos_v1_20261129_181910.tar.gz` y
  `~/backups_crm/crm_bd_v1_20261129_181910.sql.gz`. Migración 14 aplicada; `.env` con permisos 600
  y bloqueado por web (403). Al abrir Clientes, las 4 órdenes reales quedaron ligadas a
  IPS Santa Martha y PROFITLINE SAS.

## 2026-07-15

- **Módulo 6: Clientes y seguimiento comercial** (`clientes.php`, `cliente.php`,
  `includes/clientes.php`, `database/12_clientes.sql`). Nuevo apartado en el menú.
  Arquitectura en dos capas, para no ahogar el seguimiento con leads en frío:
  - **Prospectos** = pool crudo de la Cámara de Comercio (tabla `prospectos`).
    Directorio buscable/filtrable/paginado (50 por página) para minar leads.
  - **Clientes** = solo los que se trabajan de verdad (tabla `clientes`), con el
    **embudo de estados**: `Posible cliente → Contactado → Interesado → Cotizado →
    Cliente` (+ `Descartado`). Un prospecto se **promueve** a cliente con un clic
    (hereda datos y deduce persona natural/jurídica de la columna `org_juridica`).
  - **Dashboard de seguimiento**: clientes activos, en embudo, tasa de conversión,
    naturales vs jurídicas, seguimientos vencidos/próximos y el embudo visual.
  - **Ficha de cliente** con **bitácora de seguimiento** (timeline: nota, llamada,
    correo, WhatsApp, reunión, cambio de estado), **próximo seguimiento** agendable
    y **vínculos** a servicios/productos/proyectos/cotizaciones (`cliente_vinculos`).
  - Permisos nuevos `clientes` / `clientes_editar`; auditoría de `cliente`/`prospecto`;
    export Excel/CSV de la lista (respeta filtros).
- **Carga de la base de la Cámara de Comercio.** Se importaron **1.048.575** registros
  al pool de prospectos (629k establecimientos, 279k persona natural, 140k jurídica) por
  streaming del `.xlsx` (116 MB) → TSV → `LOAD DATA`. Tabla `prospectos` ≈ 474 MB.
  *OJO al desplegar:* en Hostinger compartido conviene NO subir el millón entero; el
  módulo funciona igual con un subconjunto. En local (Docker) corre sin problema.
- **Bug corregido en la verificación:** el `<select>` de cambio rápido de estado en la
  lista se auto-enviaba solo al cargar la página (Chrome autorrellena el select y dispara
  `change`), cambiando el estado de un cliente con solo abrir la lista. Se blindó: ahora
  solo envía si hubo interacción real (pointer/teclado) y el valor cambió. *Verificado:*
  navegar ida y vuelta (bfcache) ya no altera ningún estado.
- **Menú lateral fijo (a la derecha).** Se cambió el menú desplegable por una **barra
  lateral estática** en el borde derecho, siempre visible en escritorio (`.sidebar` en
  `layout_header.php` + CSS; `body{padding-right}` reserva su espacio). En móvil se guarda
  y entra como cajón con el botón hamburguesa. *(Se puede mover a la izquierda cambiando
  `right`→`left` y el padding.)*
- **Módulo 7: Proveedores** (registro/homologación, NO un clon de Clientes). Un mismo
  registro puede ser **cliente o proveedor** (columna `clientes.rol`): se comparte la ficha
  base y el seguimiento vía `includes/contactos_lista.php` y `includes/contactos_detalle.php`;
  `clientes.php`/`cliente.php` y `proveedores.php`/`proveedor.php` son wrappers de 2 líneas.
  - **Proveedor = ciclo de homologación**, no embudo de venta: `Registrado → En evaluación →
    Aprobado → Activo` (+`Inactivo`). Estado terminal de éxito `activo`, negativo `inactivo`
    (config por rol en `rolConfig()`, con clave `descarte` para no hardcodear estados).
  - **Ficha enfocada a proveedor**: campos propios `categoria_suministro` (¿qué nos
    suministra?), `condiciones_pago` y `calificacion` (1–5 estrellas). La sección de
    vínculos pasa a **"Qué nos suministra"** (solo servicios/productos del catálogo, sin
    proyectos ni cotizaciones ni frases de venta).
  - Desde el pool de la Cámara se **promueve como cliente o proveedor** (dos botones), y en
    la ficha hay **Convertir en cliente/proveedor** (reinicia el ciclo). Si entras por la URL
    del rol equivocado, redirige sola.
  - *Verificado:* labels de homologación, guardar campos de proveedor (categoría/pago/
    calificación), que el lado Cliente no muestra campos de proveedor ni cambió su embudo.
- **Fix caché del navegador.** Al cambiar un estado en una ficha y volver atrás, el
  dashboard mostraba datos viejos (bfcache). Se agregó `Cache-Control: no-store` en
  `bootstrap.php` para todas las páginas dinámicas: ahora siempre se ve el dato fresco.
  *Verificado:* el header sale en todas las páginas; login y exportaciones intactos.
- **Módulo 8: Control de Gastos** (`finanzas.php`, `includes/finanzas.php`,
  `database/13_finanzas.sql`). Nuevo apartado en el menú. Maneja tres cifras por mes:
  - **Base** (ingresos reales) = movimientos tipo `ingreso` (a mano) + órdenes de pago
    con el pago confirmado.
  - **Egresos** = gastos operativos (licencias, comidas, viáticos, nómina, arriendo…),
    con desglose "en qué se va el dinero".
  - **Proyección** = suma de las órdenes de pago emitidas y **sin confirmar** (cartera).
    Al **Confirmar pago** (botón), la orden sale de proyección y entra a la base.
  - Se conecta con Orden de Pago vía dos columnas nuevas en `cotizaciones`:
    `pago_confirmado` + `fecha_pago`. Selector de mes (‹ / mes / ›), balance = base −
    egresos, export Excel/CSV, permisos `finanzas` / `finanzas_editar`.
  - *Verificado:* registrar egreso/ingreso (parseo COP "500.000"→500000), confirmar una
    orden ($401.700) mueve el dinero de proyección a base exactamente; balance correcto.

## 2026-07-12

Se retoma el proyecto tras la pausa de junio. Tres cambios:

- **Margen de utilidad libre (se quita el mínimo del 30%).** Antes el servidor forzaba
  un margen ≥ 30% (`max()` en `precioVenta()` y en el JS). Ahora el porcentaje se asigna
  libremente por línea, en el rango 0–99%; el 30% queda solo como **valor sugerido** al
  crear una línea nueva. Constante `MARGEN_MINIMO` → `MARGEN_SUGERIDO` + `MARGEN_MAXIMO`.
  *Verificado:* una línea al 15% guarda 117.647 y al 0% guarda 100.000 (antes ambas
  se forzaban a 142.857).
- **Cotizaciones y Órdenes de Pago.** Se añade filtro por **rango de fechas** y **rango de
  total** (además del buscador y estado que ya existían), con resumen de resultados y suma.
  Nuevo **borrado en lote** con casillas + *Seleccionar todo*, conservando el botón
  *Eliminar* por fila. El rol `gerencia` ya puede eliminar (antes solo `admin`).
- **Módulo 3: bitácora y consola SQL** (`logs.php` y `sql.php`, solo `admin`). Nueva tabla
  `auditoria` (`database/04_logs.sql`) y helper `registrarLog()` enganchado a login,
  servicios, productos y cotizaciones/órdenes. La consola SQL es de **solo lectura** y está
  blindada (un solo `SELECT`, sin comentarios, `LIMIT 200`, y soporta un usuario MySQL
  `db_ro` sin permisos de escritura). *Verificado:* se rechazan `DELETE`, `UPDATE`,
  `;  DROP`, comentarios `--` e `INTO OUTFILE`.

- **Asuntos que filtran el catálogo + campo Detalle.** El *Asunto* era texto libre. Ahora es
  un **desplegable** ("PC Gamer", "Cableado de red"…) y al elegirlo el selector *"Agregar del
  catálogo"* se filtra y muestra solo los servicios/productos de ese trabajo (PC Gamer →
  8 servicios y 2 productos, en vez de los 81 del catálogo). Tablas `asuntos` y `asunto_items`
  con FK `cotizaciones.asunto_id` (`database/07_asuntos.sql`), sembradas con 6 tipos.
  Se llegó a crear una pantalla `asuntos.php` para gestionarlos, pero **se eliminó**: quedó
  redundante en cuanto los tres botones del formulario (Guardar / Catálogo / Eliminar) ya
  hacían lo mismo sin salir de la cotización. Un hueco menos en el menú.
  En la primera versión el asunto salía **duplicado** (el desplegable y el texto libre decían
  lo mismo). Corregido: ahora el segundo campo es *"¿No está en la lista?"* con un botón
  **Guardar** que da de alta el asunto **al instante** (`asunto_add.php`, JSON + CSRF) y lo
  deja seleccionado en el desplegable sin recargar la página ni perder el formulario. Queda
  en la tabla `asuntos` para las próximas cotizaciones; si el nombre ya existe se reutiliza
  en vez de duplicar. Los dos campos son excluyentes: al usar uno, el otro se limpia solo.
  Al crear un asunto nuevo se abre un **panel con casillas** para marcarle ahí mismo su
  catálogo (`asunto_items.php`), sin salir de la cotización. El panel se puede abrir también
  para **cualquier asunto ya existente**, con el botón **Catálogo (n)** junto al desplegable:
  llega con sus ítems ya marcados y el número indica cuántos lleva. Se descartó adivinarlo por
  palabras clave: con "Software" colaba servicios que no venían a cuento y con "PC Gamer"
  no encontraba **ninguno** (la palabra "gamer" no aparece en el catálogo). Si se pulsa
  *Ahora no*, el asunto queda sin catálogo y el selector muestra todo (en vez de quedarse
  vacío) hasta que se le marquen ítems.
  Se añade también un botón **Eliminar** junto al desplegable (`asunto_del.php`, solo `admin`):
  borra el asunto de la lista con confirmación, y las cotizaciones que lo usaban conservan su
  texto — solo pierden la FK (`ON DELETE SET NULL`). Verificado que no se pierde nada.
  Las categorías (Smed Support/Dev/Networks/Guard) se quedan como están: son líneas de
  negocio, no tipos de trabajo.
- **Menú desplegable + modo oscuro.** El nav horizontal ya no cabía (7 secciones): ahora es un
  **botón desplegable** que muestra la sección actual y abre el panel con todas (clic fuera o
  `Esc` cierra). Y un **botón de tema** (sol/luna) junto a la campanita: claro/oscuro, se
  recuerda en el navegador (`localStorage`) y respeta la preferencia del sistema la primera
  vez; se aplica **antes de pintar** para que no haya destello blanco. Para que el oscuro no
  se rompiera, primero se convirtieron ~30 colores fijos del CSS en variables semánticas
  (`--superficie`, `--input-bg`, `--hover`…). El logo (negro) se invierte en oscuro con
  `filter:invert`. La consola SQL no cambia: una terminal es negra en ambos temas.
- **Exportar a Excel (.xlsx) y CSV** en Cotizaciones, Órdenes de Pago y la consola SQL
  (`includes/export.php`). El contenedor no tiene `ZipArchive`, así que se descartó el truco de
  HTML-como-xls (hace saltar la alerta "el formato no coincide" en Excel) y se generó un **XLSX
  real a mano**: ZIP método *store* en PHP puro. Validado con `openpyxl` (librería real de Excel):
  abre limpio, los totales van como número y el NIT como texto (no pierde ceros ni se va a
  notación científica). Los botones **respetan el filtro activo** y la exportación de SQL
  re-valida la consulta (bloquea `DELETE` con 400) y queda en el gestor de eventos.
- **Módulo 5: Admin — usuarios y permisos granulares** (`database/11_permisos.sql`,
  `includes/permisos.php`, `usuarios.php`). Era el hueco más grave del sistema: había **1 solo
  usuario** y **ninguna forma de dar de alta a nadie** sin entrar por SQL (factor bus = 1).
  Ahora hay pantalla **Admin** para crear/eliminar usuarios, activarlos con un interruptor y
  darles permisos **con casillas** (11 permisos en 5 grupos: cotizaciones, catálogo, proyectos,
  datos/reportes y administración). El menú solo muestra lo que cada uno puede abrir, pero la
  barrera real está **en el servidor** (`requierePermiso()`): un usuario sin permiso que escriba
  la URL a mano recibe **403** — verificado con un usuario de prueba.
  Salvaguardas: el rol `admin` lo puede todo siempre (no se le pueden quitar permisos), nadie
  puede eliminarse/desactivarse/degradarse a sí mismo, y no se puede borrar al último admin
  activo. La contraseña **no** va en la migración (el repo es público): los usuarios se crean
  desde la propia pantalla.
- **Módulo 4: Proyectos (plataformas SaaS)** — `database/09_proyectos.sql`, `proyectos.php`,
  `proyecto.php`, `includes/proyectos.php`. Se modeló el negocio de plataformas con dos
  conceptos: **proyecto** (la plataforma que SMED vende) y **suscripción** (el cliente B2B/B2C
  que la compró, con plan, cuota, periodicidad y renovación). De ahí sale el **MRR** (la cuota
  anual se lleva a mes; solo cuentan las activas).
  Grid de tarjetas con **estado de actividad real** (ping `HEAD` con timeout 6s, cacheado 5 min
  para no machacar los servidores en cada F5; nunca lanza excepciones, una plataforma caída no
  puede tumbar el CRM). Tarjeta **+ Nuevo proyecto**: nombre + link y se crea el espacio, con
  primer ping incluido.
  Sembrado con las plataformas reales de `smedtech.com.co`: Bakery (producción), Sports (beta)
  y Academy / Home / Agro (en desarrollo, sin URL).
  Conectado con lo que ya existía: MRR en *Gráficos y métricas* y botón para convertir una
  **cotización aprobada en suscripción**.
  Los avisos empezaron como un banner rojo en Proyectos y un panel en Inicio; se sustituyeron
  por una **campanita en la barra superior** (`includes/layout_header.php`), visible desde toda
  la app, con contador rojo si hay mora y ámbar si solo hay renovaciones. Cada aviso enlaza a
  su plataforma. Menos ruido y siempre a la vista.
  Después se añadió **descartar avisos** (× por aviso o *Borrar todos*, `aviso_ocultar.php`,
  tabla `avisos_ocultos`): el descarte es por usuario y guarda una **firma** del aviso
  (estado + fecha de renovación), de modo que si la situación cambia el aviso **reaparece**.
  Verificado: al pasar un cliente descartado a *mora*, el aviso vuelve a salir.
- **Dashboard en Proyectos + estado "en negociación"** (`database/10_negociacion_avisos.sql`).
  Nuevo estado `negociacion` en el embudo (`negociación → prueba → pagando → mora → cancelado`).
  Los de negociación son **pipeline**: ingreso *potencial*, nunca se suman al MRR real.
  El dashboard se ordenó por prioridad de lectura: (1) el dinero — ingreso al mes, proyección
  al año, *podrías ganar* si cierras las negociaciones, *no estás cobrando* por la mora;
  (2) los conteos — plataformas, clientes, **empresas B2B** y **personas B2C**, cada una con
  activas y en negociación; (3) el embudo visual.
- **Gráficos y métricas dentro de SQL** (`sql.php#metricas`, consultas en
  `includes/metricas.php`). Cifras de cabecera (cotizado, aprobado, utilidad, conversión,
  órdenes por cobrar) y gráficos de barras: cotizado por mes, cotizaciones por estado,
  top clientes, top servicios/productos y top asuntos. **Sin librerías externas** — HTML/CSS
  puro, así no hay CDN que el `.htaccess` o un CSP bloqueen. Paleta validada para daltonismo
  (ΔE 28.6) y toda barra lleva etiqueta y valor visibles, nunca color a secas.
  Al renderizarlo y mirarlo aparecieron **dos fallos que los números no delataban**:
  (1) **doble conteo** — los rankings sumaban la cotización *y* su orden de pago, que es una
  copia del mismo trabajo (un cliente aparecía con el doble de facturación); ahora se cuenta
  cada trabajo una vez (cotizaciones + órdenes directas). (2) los estados con **0** pintaban
  una barrita de color, aparentando datos donde no había.
- **Menú más corto: Servicios y Productos comparten un solo enlace.** Ocupaban dos huecos del
  nav. Ahora hay un único **"Servicios y Productos"** y dentro un sub-menú de pestañas
  (`includes/subnav_catalogo.php`) para saltar entre ambos. No se fusionó el código: cada
  pantalla sigue en su archivo, solo comparten la barra de pestañas. El menú pasa de 7 a 6
  entradas.
- **Arreglo de fondo: la orden de pago generada desde una cotización no existía.** El botón
  "Orden de pago" de una cotización aprobada **solo imprimía un PDF**: no creaba registro, no
  salía en el listado de Órdenes, y su número `OP-` se inventaba al vuelo a partir del id de
  la cotización. Ahora el botón **"Generar orden de pago"** crea una **orden real**
  (`tipo='orden'`) con su propio número, copia de los ítems y una **FK `origen_id`** hacia la
  cotización (`database/05_orden_origen.sql`). Con guarda anti-duplicado (si ya existe, lleva
  a ella) y `ON DELETE SET NULL` para que la orden sobreviva si se borra la cotización.
  El PDF ya usa el número guardado y cita la cotización de origen.
- **Vistas `orden_de_pago` y `cotizacion`** (`database/06_vistas.sql`) — tablas virtuales para
  poder escribir `SELECT * FROM orden_de_pago` en la consola sin duplicar datos. Se decidió
  **no** crear una tabla física separada: cotización y orden comparten estructura e ítems, y
  separarlas obligaba a duplicar todas las columnas y una segunda tabla de ítems.
- **Consola SQL en cuadro negro + Gestor de eventos en la misma página.** El `textarea` salía
  blanco porque la regla `.field textarea` de `app.css` pisaba a `.sql-box`. Ahora es un
  cuadro **negro grande** (340px de alto) con letra **verde monoespaciada**, y los resultados
  salen en tabla sobre el mismo fondo negro (`Ctrl + Enter` ejecuta). La bitácora deja de ser
  una pantalla aparte y pasa a llamarse **"Gestor de eventos"**, justo debajo de la consola
  en `sql.php` (sin pestañas). `logs.php` queda como redirección para no romper enlaces.
- **Arreglo: el PDF de la orden de pago no mostraba el trabajo realizado.** La plantilla
  de orden (`cotizacion_pdf.php`) nunca imprimía el campo `notas` —el que en el formulario
  se llama *"Trabajo realizado / observaciones"*—, aunque la plantilla de cotización sí lo
  hacía. Se añade el bloque **TRABAJO REALIZADO** entre los ítems y el total, respetando
  los saltos de línea. *Verificado* generando un PDF real y extrayendo su texto.

Archivos tocados: `includes/functions.php`, `includes/db.php`, `includes/auth.php`,
`includes/audit.php` (nuevo), `includes/bootstrap.php`, `includes/layout_header.php`,
`includes/config.example.php`, `cotizaciones.php`, `cotizacion_form.php`, `servicios.php`,
`productos.php`, `index.php`, `logs.php` (nuevo), `sql.php` (nuevo), `cotizacion_pdf.php`,
`assets/js/cotizador.js`, `assets/css/app.css`, `database/04_logs.sql` (nuevo).

## 2026-06-29

- **Documentación de arranque local.** Se añadió al [README](README.md) la sección
  *"Arrancar el servidor en local (Docker)"* con el método real (`docker run`, sin
  Docker Compose): caso A (día a día, `docker start crm-db` + `docker start crm-web`)
  y caso B (crear los contenedores desde cero).
- **Servidor levantado y verificado.** Se arrancaron los contenedores `crm-db` y
  `crm-web` (red `crmsmed`). App respondiendo en `http://localhost:8080`
  (`/` → `/login.php`, sin errores). Admin demo: `admin@smed.local` / `demo12345`.
- Se confirmó que el entorno local **no usa Docker Compose** (el plugin no está
  instalado); se documentaron los comandos `docker run` reconstruidos a partir de
  los contenedores existentes.
