# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

CRM interno de **SMED Technology**. PHP 8.3 + MySQL/MariaDB (PDO), **sin frameworks, sin composer, sin build**. Pensado para hosting compartido Hostinger (LiteSpeed). Todo el código, comentarios, UI y documentación están en **español**; mantenerlo así.

Documentos del proyecto que hay que respetar/actualizar:
- `README.md` — descripción funcional de cada módulo y la lista de migraciones a importar en Hostinger.
- `DECISIONES.md` — decisiones de arquitectura con su porqué (no re-discutirlas) y pendientes.
- `BITACORA.md` — bitácora fechada (entrada más reciente arriba). Añadir una entrada al terminar trabajo relevante.

## Entorno local (Docker)

No hay tests automatizados ni linter: todo se verifica a mano en el navegador (`http://localhost:8080`, login `admin@smed.local` / `demo12345`).

```bash
docker start crm-db crm-web          # contenedores ya creados (caso habitual)
docker stop crm-web crm-db
docker logs -f crm-web               # errores PHP (display_errors está a 0)
# alternativa: docker compose -f .devlocal/docker-compose.yml up -d --build
```

- El proyecto se monta como volumen en `crm-web`: los cambios en PHP se ven al recargar, sin reiniciar.
- `includes/config.php` (no versionado) se crea desde `includes/config.example.php`; en local `host => 'crm-db'`.
- `.env` (no versionado, bloqueado por `.htaccess`) se crea desde `.env.example`; guarda `GROQ_API_KEY` / `GROQ_MODEL`. Se lee con `env('CLAVE')` (`includes/db.php`).
- Solo `01_schema.sql` y `02_seed.sql` se importan solos al crear la BD. Las demás migraciones se aplican a mano:
  `docker exec -i crm-db mariadb -u root -proot u938972921_crm < database/NN_xxx.sql`
- Comprobar sintaxis de un archivo: `docker exec crm-web php -l /var/www/html/<archivo>.php`
- Consultas rápidas: `docker exec -it crm-db mariadb -u root -proot u938972921_crm`

## Arquitectura

**Una página PHP por pantalla en la raíz** (`cotizaciones.php`, `finanzas.php`, …). Cada una:
1. `require __DIR__ . '/includes/bootstrap.php';` — carga config/db/functions/auth/audit/permisos y los helpers de módulo (`proyectos.php`, `clientes.php`, `finanzas.php`, `archivo.php`, `catalogo.php`), define `APP_VERSION`, envía `Cache-Control: no-store` y ejecuta `revisarPurgas()` (mantenimiento perezoso, sin cron). `includes/agente.php` (Groq) se incluye solo donde se usa.
2. `requierePermiso('<clave>')` — control de acceso **en servidor** (403), no solo ocultando el menú.
3. Maneja el POST arriba (`verificarCsrf()`, acción, `registrarLog()`, `flash()`, `redirect()` — patrón PRG), luego consulta y pinta HTML entre `includes/layout_header.php` (define `$titulo` antes) y `layout_footer.php`.

Endpoints JSON pequeños (`asunto_add.php`, `asunto_del.php`, `asunto_items.php`, `aviso_ocultar.php`) siguen el mismo esquema pero responden JSON y también exigen CSRF.

Piezas transversales:
- **Nada se borra (v2.0.0)**: las tablas de negocio tienen `archivado_en`/`archivado_por`. "Eliminar" = `archivar($entidad, $ids)`; `restaurar()` lo devuelve. **Toda consulta de listas, desplegables y métricas debe filtrar `archivado_en IS NULL`**; las fichas por id pueden mostrar el registro archivado con aviso. Entidades en `ARCHIVABLES` (`includes/archivo.php`); una tabla nueva que se pueda "eliminar" se añade ahí. El único `DELETE` real de datos de negocio es la purga a los 2 años, aprobada por un admin (`archivo_purgas`). No añadir `DELETE FROM` en páginas.
- **Colación en producción ≠ local**: en Hostinger la conexión usa `utf8mb4_general_ci` y las tablas `utf8mb4_unicode_ci`. Comparar con `=` un texto *calculado* (`DATE_FORMAT(...)`, `CONCAT(...)` de literales) contra un parámetro lanza `Illegal mix of collations` (error 1267) y, si ocurre en la cabecera, tumba TODO el CRM. Para fechas usa rangos (`fecha BETWEEN ? AND ?`); compara columnas, no expresiones.
- **Variables en el layout**: `layout_header.php` se ejecuta en el ámbito de cada página; no usar nombres cortos (`$d`, `$r`, `$g`…) dentro de él o pisará variables de la página.
- **Permisos** (`includes/permisos.php`): catálogo `PERMISOS` agrupado; el rol `admin` siempre puede todo (`puede()`); los demás según `usuario_permisos`, cacheados en `$_SESSION['permisos']` (llamar `olvidarPermisosEnSesion()` al cambiarlos). Un permiso nuevo se añade a `PERMISOS` (aparece solo en `usuarios.php`). Los roles (`admin`/`gerencia`/`operaciones`, `requireRol()`) siguen usándose en algunas acciones.
- **Auditoría** (`includes/audit.php`): `registrarLog($accion, $entidad, $id, $detalle, $datos)` en toda alta/baja/cambio. Nunca lanza excepción. Acciones/entidades nuevas → añadirlas a `AUDIT_ACCIONES` / `AUDIT_ENTIDADES` (las usa el filtro del gestor de eventos).
- **Tolerancia a BD sin migrar**: los helpers envuelven consultas de tablas nuevas en `try/catch` y devuelven vacío, para que la app no se caiga si falta una migración. Seguir ese patrón.
- **Menú**: barra lateral fija en `includes/layout_header.php` (también la campanita de avisos de suscripciones). Un módulo nuevo debe añadirse ahí, condicionado con `puede()`.
- **Exportación** (`includes/export.php`): `despacharExport()` genera CSV o `.xlsx` real en PHP puro (ZIP manual, sin `ZipArchive`). Las exportaciones respetan los filtros activos.
- **PDF**: Dompdf vendorizado en `lib/dompdf/` (no tocar): `cotizacion_pdf.php`, `exportarPdfTabla()` (catálogo) y el informe mensual. Dompdf no soporta flex/grid/gradientes ni emojis: plantillas con tablas y fuente `DejaVu Sans` si hacen falta símbolos. La firma `assets/img/firma-diego.png` solo existe en el servidor; el PDF la usa si `is_file()`.
- **Importación** (`catalogo_importar.php`): `leerArchivoTabla()` lee CSV o `.xlsx` en PHP puro (el contenedor local no tiene la extensión `zip`). Columnas = las de exportación (`COLUMNAS_SERVICIOS`/`COLUMNAS_PRODUCTOS`).
- **Agente financiero** (`includes/agente.php`): Groq vía curl (API compatible OpenAI). Contexto = `agenteContexto($mes)` en JSON a partir de `datosInforme()`; respuesta en Markdown renderizada con `mdSeguro()` (escapa antes de formatear). Si el modelo no existe, prueba `GROQ_MODELOS_RESPALDO`. Historial en `agente_consultas`.
- **Consola SQL** (`sql.php`): solo lectura, valida la sentencia, fuerza `LIMIT`, usa `dbReadOnly()` (conexión `db_ro` si está configurada).
- Front-end: `assets/css/app.css` + JS inline/`assets/js/cotizador.js`; sin librerías externas (los gráficos de métricas son HTML/CSS puro). Tema claro/oscuro vía `data-tema`.

### Modelo de datos (lo no obvio)
- **Códigos del catálogo** `S{D|N|S}-###` (Dev, Networks+Guard, Support) según `categorias.pilar`; consecutivo por pilar compartido entre servicios y productos en `codigo_secuencias` (`siguienteCodigo()` es atómico). No se escriben a mano ni se reutilizan; `codigo_anterior` guarda el previo.
- **Órdenes de pago → clientes**: `cotizaciones.cliente_id`. `sincronizarClienteDeOrden()` (en `includes/clientes.php`) se llama al emitir/guardar una orden y `sincronizarClientesPendientes()` al abrir Clientes.
- **Cotizaciones y órdenes de pago comparten la tabla `cotizaciones`**, separadas por `tipo` (`'cotizacion'|'orden'`). Una orden generada desde una cotización apunta a ella con `origen_id` (`ON DELETE SET NULL`: la orden sobrevive). Vistas `orden_de_pago` / `cotizacion` en `06_vistas.sql`.
- **Métricas sin doble conteo**: cuentan todas las cotizaciones + solo las órdenes *directas* (`origen_id IS NULL`).
- Precios: `precio = costo / (1 - margen/100)`, margen 0–99 (`precioVenta()`, `normalizarMargen()`), pesos enteros sin IVA; recargo B2B si total > $100.000.
- **Clientes y Proveedores** usan la misma tabla `clientes` con columna `rol`. `clientes.php`/`proveedores.php` y `cliente.php`/`proveedor.php` son wrappers de 2 líneas que fijan `$ROL` e incluyen `includes/contactos_lista.php` / `contactos_detalle.php`. Los estados y textos por rol salen de `rolConfig()` en `includes/clientes.php` — no hardcodear estados.
- `prospectos` = pool de la Cámara de Comercio (~1M filas en local, cargado con `LOAD DATA`); el `.xlsx` crudo no va a git ni a Hostinger.
- **Finanzas**: base = ingresos manuales + órdenes con `pago_confirmado`; proyección = órdenes sin confirmar; egresos = movimientos `egreso`, `naturaleza` `fijo` (enlazados a `gastos_fijos` por `gasto_fijo_id`) o `variable`. `detectarGastosRecurrentes()` convierte en fijo un variable repetido 3 meses. Alertas de pago: `alertasGastosFijos()` (campanita).

### Reglas de negocio que no se deben romper (ver DECISIONES.md)
- **Proyectos/suscripciones SaaS (MRR) y Cotizaciones/Servicios son negocios separados**: no unificar modelos ni "fusionar" clientes repetidos entre ambos.
- Estado `negociacion` nunca suma al MRR (solo `activo` cuenta).
- Descartar un aviso guarda una firma (estado + fecha); si la situación cambia, el aviso reaparece.

## Migraciones

`database/NN_nombre.sql`, numeradas y aplicadas en orden (no existe `08`). Una migración nueva:
- usa el siguiente número y comenta en la cabecera tras cuál se importa;
- debe añadirse a la lista de importación en `README.md` (sección *Puesta en marcha (Hostinger)*);
- se aplica a mano en local con `docker exec` (ver arriba).

## Despliegue

Versión actual: **2.0.0** (`APP_VERSION` en `bootstrap.php`; se muestra en el menú y el pie).

Hostinger, subdominio propio (ej. `crm.smedtech.com.co`), proyecto independiente del sitio público. `.htaccess` bloquea `includes/`, `database/`, `.sql`, `.md`, `.env` y `config.php`. `setup.php` crea el primer admin y debe borrarse del servidor después. Rama de trabajo actual: `beta`; principal: `main`.
