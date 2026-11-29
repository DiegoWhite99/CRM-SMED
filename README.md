# CRM SMED · Plataforma interna

Plataforma interna para el equipo de **SMED Technology**. Proyecto **independiente**
del sitio público (`smedtech.com.co`) y del blog — vive en su propio subdominio
(ej. `crm.smedtech.com.co`) y se enlaza por hipervínculo. *Juntos pero no revueltos.*

## Versión 2.0.0

1. **Nada se borra: se archiva.** Todo botón *Eliminar* pasa ahora a **Archivar** (cotizaciones,
   órdenes, servicios, productos, clientes, proveedores, movimientos, gastos fijos, proyectos,
   clientes de plataformas, asuntos y usuarios). Lo archivado sale de listas y métricas pero se
   conserva y se **restaura** desde la pantalla **Archivo** (`archivo.php`, permiso `archivo`).
   - A los **2 años** de archivado se programa su **eliminación definitiva**. **5 días antes** sale
     una alerta en la campanita: *"Los datos archivados del X al Y (N registros) se van a eliminar
     el Z"*. **Solo se elimina si un admin la aprueba**; sin aprobación los datos se conservan y el
     aviso sigue vivo. Antes de aprobar se puede descargar un **respaldo en Excel**.
   - No hay cron: la revisión corre sola al navegar (máx. una vez cada 10 min por sesión).
     Lógica en `includes/archivo.php`.
2. **Nomenclatura del catálogo:** `S` + pilar + consecutivo → **SD-001** (Smed Dev),
   **SN-001** (Smed Networks, incluye Smed Guard), **SS-001** (Smed Support). Servicios y productos
   de un pilar comparten consecutivo; el código lo asigna el sistema y nunca se reutiliza. Si un
   ítem cambia de pilar recibe código nuevo. El código viejo queda en `codigo_anterior` (también
   se puede buscar por él). `includes/catalogo.php`.
3. **Órdenes de pago → Clientes:** al emitir una orden (desde una cotización o directa) el cliente
   aparece solo en **Clientes** en estado *Cliente*, con la orden vinculada y un **seguimiento
   post-venta a 7 días**. Si ya existía (mismo NIT/cédula o mismo nombre) se actualiza.
   Las órdenes antiguas se enlazan al abrir Clientes.
4. **Servicios y Productos:** botones **Excel / PDF / CSV** (respetan filtros) e **Importar**
   (`catalogo_importar.php`): sube `.xlsx` o `.csv` con las mismas columnas de la exportación,
   revisa la **vista previa** con errores por fila y confirma. Código vacío = ítem nuevo; código
   existente = se actualiza. Plantilla descargable.
5. **Control de Gastos:**
   - **Gastos fijos** (día de pago, mensual o anual) con alerta en la campanita **3 días antes** y
     si se vencen; botón *Registrar pago*. Los demás egresos son **variables**.
   - Un gasto variable que se repite **3 meses** (mismo concepto y categoría, últimos 6 meses)
     **se convierte solo en fijo** y se avisa.
   - **Órdenes de pago pendientes** con los días que llevan sin cobrar.
   - Los **ingresos** registrados antes de la v2 se archivaron (base en $0).
   - **Informe mensual** (`finanzas_informe.php`): KPIs vs mes anterior, ingresos vs egresos
     (12 meses), egresos por categoría, fijos vs variables, gastos fijos, top gastos, cobros y
     cartera. Descarga en **PDF** y **Excel**.
6. **Asesor financiero con IA (Groq):** en Control de Gastos, un agente con criterio de
   *administrador de empresas* lee las cifras reales del mes y genera un **reporte** (diagnóstico,
   cifras clave, alertas, recomendaciones y próximos pasos) o responde preguntas. Las consultas se
   guardan (`agente_consultas`) y el último reporte sale en el informe mensual.
   Configuración: archivo **`.env`** (ver abajo). `includes/agente.php`, `finanzas_agente.php`.

Migración: `database/14_v2.sql`.

### Variables de entorno (`.env`)

```bash
cp .env.example .env     # y pega tu clave
```

```
GROQ_API_KEY=gsk_...                 # https://console.groq.com/keys
GROQ_MODEL=openai/gpt-oss-120b       # opcional
```

`.env` no se sube a git y el `.htaccess` lo bloquea por web. Si el modelo deja de existir en Groq,
el agente prueba solo otros de respaldo. Sin clave el CRM funciona igual; solo se desactiva el agente.

## Módulo 5: Admin — usuarios y permisos

Pantalla **Admin** (`usuarios.php`, requiere el permiso `usuarios`). Permite:

- **Crear y eliminar usuarios**, y **activarlos/desactivarlos** con un interruptor.
- **Dar permisos con casillas**, uno a uno. Cada usuario entra **solo** a lo que tenga marcado:

| Grupo | Permisos |
| --- | --- |
| Cotizaciones y cobros | ver/crear · eliminar |
| Catálogo (precios) | ver · crear y editar · eliminar |
| Proyectos (plataformas) | ver · gestionar |
| Datos y reportes | gráficos y métricas · gestor de eventos · consola SQL |
| Administración | gestionar usuarios |

**El rol `admin` lo puede todo, siempre** — no se le pueden quitar permisos, o podría dejarse
a sí mismo fuera del sistema. Por lo mismo, nadie puede **eliminarse, desactivarse ni quitarse
el rol admin a sí mismo**, y no se puede borrar al **último admin activo**.

Los permisos se comprueban **en el servidor** (`requierePermiso()`), no escondiendo el menú:
un usuario sin permiso que escriba la URL a mano recibe un **403**. *Verificado.*

Migración: `database/11_permisos.sql` · lógica: `includes/permisos.php`.

> El menú superior solo muestra las secciones a las que el usuario tiene acceso.

## Gestor de precios (CRUD)

- **Servicios** — catálogo con 3 modos de precio: `fijo`, `variable` (visita
  valoración + cotización) y `requerimientos` (cotización a medida). Datos
  iniciales importados de `Servicios (1).xlsx`.
- **Productos** — insumos/equipos físicos (cámaras, SSD, RAM, switches, cable…).
- **Roles** (`admin`, `gerencia`, `operaciones`) — siguen existiendo como atajo, pero el
  acceso fino lo dan los **permisos** de la pantalla Admin.

## Asuntos (tipos de trabajo)

Un **asunto** ("PC Gamer", "Cableado de red"…) agrupa los servicios y productos que ese
trabajo suele llevar. **Se gestionan por completo desde el propio formulario de cotización**
— no hay pantalla aparte.

El **Asunto** es un desplegable con tres botones que actúan al instante (sin recargar ni
perder el formulario):

- **Guardar** (junto a *"¿No está en la lista?"*) — escribes un asunto nuevo, pulsas Guardar
  (o Enter) y aparece en el desplegable ya seleccionado, guardado para las próximas
  cotizaciones. Si ya existía uno con ese nombre, lo reutiliza en vez de duplicarlo.
  `asunto_add.php` · rol `admin` o `gerencia`.
  **Acto seguido se abre un panel** con todo el catálogo y casillas, para decirle ahí mismo
  qué servicios/productos lleva el asunto nuevo (o *Ahora no*, y lo dejas para luego).
  El asunto **no adivina** su catálogo: lo marcas tú. `asunto_items.php`.
- **Catálogo (n)** (junto al desplegable) — abre el mismo panel para **cualquier** asunto de
  la lista, con sus servicios/productos ya marcados. Ahí los cambias y se guardan. El botón
  muestra cuántos ítems tiene (`Catálogo (10)`, o `Catálogo (vacío)`). `asunto_items.php`.
- **Eliminar** (junto al desplegable) — quita el asunto elegido de la lista, con confirmación.
  Las cotizaciones que lo usaban **conservan su texto** y solo pierden el enlace
  (`asunto_id` → `NULL`); no se pierde nada. `asunto_del.php` · solo `admin`.

Los tres endpoints responden JSON y exigen token CSRF. Toda alta/baja/cambio queda en el
gestor de eventos.

- Al elegir un asunto, el selector **"Agregar del catálogo"** se **filtra** y muestra solo lo
  relacionado (ej. *PC Gamer* → 8 servicios + 2 productos, en vez de los 81 del catálogo).
- Un asunto sin catálogo no filtra nada: el selector muestra el catálogo completo (en vez de
  quedarse vacío).
- La cotización guarda `asunto_id` (FK), útil para reportes: *¿cuánto facturamos en PC Gamer?*

Tablas `asuntos` y `asunto_items` — migración `database/07_asuntos.sql`.

## Módulo 2: Calculadora de presupuestos (cotizaciones)

- Constructor de cotizaciones que combina **servicios + productos** del catálogo.
- **Utilidad libre por línea** (margen sobre la venta: `precio = costo / (1 - margen/100)`).
  Cada línea nace con **30% sugerido**, pero se puede subir o bajar sin restricción
  (rango 0–99%). *No hay mínimo obligatorio.*
- **Recargo empresas (B2B):** si el total supera $100.000 → +3% sobre servicios y +6%
  sobre productos.
- Descuento en **% o $**. Sin IVA. Pesos colombianos (enteros).
- **Export PDF** con el formato SMED (plantilla A-R-00052) vía **Dompdf**
  (`lib/dompdf/`, sin composer). Botón *Descargar PDF* en cada cotización.
  Requiere las extensiones PHP **gd, dom, mbstring** (presentes en Hostinger).

### Cómo se relacionan cotización y orden de pago

Ambas viven en la **misma tabla** (`cotizaciones`), separadas por la columna `tipo`
(`'cotizacion'` | `'orden'`). Comparten estructura e ítems, así que no se duplica el esquema.

Cuando una cotización está **aprobada**, el botón **“Generar orden de pago”** crea una
**orden real**: nuevo registro con su propio número `OP-`, copia de los ítems, y una
**foreign key `origen_id`** que apunta a la cotización de la que nació.

```
cotizaciones
├─ id=10  tipo=cotizacion  COT-2026-0010  origen_id=NULL
└─ id=13  tipo=orden       OP-2026-0013   origen_id=10   ← FK
```

- `origen_id` es `NULL` en las cotizaciones y en las **órdenes directas** (mantenimientos
  sin cotización previa).
- No se puede duplicar: si la orden ya existe, el botón lleva a ella.
- Si se borra la cotización, la orden **sobrevive** (`ON DELETE SET NULL`) — es un documento
  de cobro y no debe evaporarse; solo pierde el enlace.

**Vistas para consultar cómodamente** (`database/06_vistas.sql`) — tablas virtuales, no
duplican datos:

```sql
SELECT * FROM orden_de_pago;   -- solo órdenes (+ columna cotizacion_origen)
SELECT * FROM cotizacion;      -- solo cotizaciones
```

### Cotizaciones y Órdenes de Pago — listado

- **Filtros:** buscador (cliente/número), estado, **rango de fechas** y **rango de total**.
  Al filtrar se muestra el número de resultados y la **suma de los totales**.
- **Borrado:** botón *Eliminar* por fila **y** selección múltiple con casillas
  (*Seleccionar todo* → *Eliminar seleccionados*). Pueden eliminar `admin` y `gerencia`.
- Todo borrado queda registrado en la bitácora (qué documento, de qué cliente y por
  cuánto), así que nada se pierde sin rastro.
- **Exportar a Excel y CSV** — botones que descargan lo que se está viendo, **respetando el
  filtro activo** (estado, fechas, montos, tipo). El `.xlsx` es un archivo real (ZIP `store`
  en PHP puro, sin librerías ni `ZipArchive`): Excel/LibreOffice/Sheets lo abren sin la alerta
  de formato. NIT y teléfono se exportan como **texto** (no pierden ceros); totales como número.
  `includes/export.php`.

## Módulo 4: Proyectos (plataformas SaaS)

> ⚠️ **Los Proyectos (SaaS) y los Servicios/Cotizaciones son negocios SEPARADOS.**
> Bakery y Sports son *producto*: cuota recurrente por usar una plataforma que ya existe.
> Support / Networks / Guard son *servicios de proyecto*: se cotiza, se aprueba, se ejecuta y
> se cobra una vez. Ciclos distintos — **no se unifican**. Que un mismo cliente aparezca en
> ambos lados es correcto, no un error. Ver [DECISIONES.md](DECISIONES.md).

Las plataformas que SMED **desarrolla y vende** (SMED Bakery, SMED Sports, y las que vienen:
Academy, Home, Agro). Dos conceptos:

- **Proyecto** — una plataforma, con su link, su estado (`producción` / `beta` / `en
  desarrollo` / `pausado`) y su **estado de actividad** en vivo.
- **Suscripción** — un cliente que la compró (**B2B** o **B2C**), con su plan, su cuota,
  su periodicidad (mes/año) y su fecha de renovación.

De ahí sale la cifra que importa en un negocio de plataformas: el **MRR** (ingreso recurrente
mensual). La cuota anual se lleva a mes (`/12`) y solo cuentan las suscripciones **activas** —
una en prueba, en mora o cancelada no ingresa.

**Dashboard** (arriba de `proyectos.php`) — pensado para leerse de un vistazo:

1. **El dinero primero**: *Ingreso al mes* (MRR real), *Proyección al año* (×12),
   *Podrías ganar* (+lo que entraría si cierras las negociaciones) y *No estás cobrando*
   (−lo que se pierde por la mora; solo aparece si hay morosos).
2. **Los conteos**: plataformas (cuántas en producción, publicadas, caídas), clientes totales,
   **Empresas (B2B)** y **Personas (B2C)** — cada una con sus activas y sus *en negociación*.
3. **El embudo**: en qué punto está cada cliente
   (`En negociación → En prueba → Pagando → En mora → Cancelados`).

**Estados de un cliente** (embudo): `negociacion` (hablando, aún no paga) · `prueba` (probando,
no paga) · `activo` (**paga** — es el único que cuenta para el MRR) · `moroso` (debería pagar y
no paga) · `cancelado`. Los de negociación son el **pipeline**: ingreso *potencial*, no real —
por eso van en una cifra aparte y nunca se mezclan con el MRR.

**Grid de proyectos** (`proyectos.php`) — una tarjeta por plataforma con su estado de actividad
(punto **y texto**: *En línea 472ms* / *Caída* / *Sin URL*), sus clientes activos (con reparto
B2B/B2C) y su MRR. Una tarjeta final **+ Nuevo proyecto**: pones nombre y link, y se crea su
espacio (le hace el primer ping al momento).

**Ficha del proyecto** (`proyecto.php?id=`) — sus clientes, ordenados por urgencia (los que
están **en mora** arriba), con filtros por estado, segmento y búsqueda. Alta/edición en un panel.

**Estado de actividad** — el servidor hace un `HEAD` a cada URL (timeout 6s) y **cachea el
resultado 5 minutos**, así un F5 no machaca tus servidores. Botón *Comprobar estado ahora*
para forzarlo. Si una plataforma está caída, el CRM sigue funcionando: el ping nunca lanza
excepciones. `includes/proyectos.php`.

**Conectado con el resto del CRM:**

- El **MRR** y el reparto B2B/B2C salen en *Gráficos y métricas*, con un gráfico de MRR por
  plataforma.
- **Campanita de avisos** en la barra superior (visible desde **toda** la app, no solo en
  Proyectos): clientes **en mora** y los que **renuevan en 30 días**. El contador va en rojo
  si hay alguien en mora, y en ámbar si solo hay renovaciones próximas. Cada aviso enlaza a
  su plataforma. Se cierra con clic fuera o `Esc`. Vive en `includes/layout_header.php`.
  **Se pueden descartar** (× por aviso, o *Borrar todos*) — `aviso_ocultar.php`.
  El descarte es **por usuario** y guarda una *firma* del aviso (estado + fecha de renovación):
  si la situación cambia (p. ej. de *renueva pronto* pasa a *en mora*), **el aviso vuelve a
  aparecer**. Descartar es quitarlo de en medio, no borrar la deuda.
  Migración: `database/10_negociacion_avisos.sql`.
- Desde una **cotización aprobada**, un desplegable la convierte en suscripción de una
  plataforma (arrastra cliente, segmento y precio ya rellenos).

Migración: `database/09_proyectos.sql`.

## Módulo 3: SQL (solo `admin`)

Una sola pantalla (`sql.php`) con **tres bloques**, enlazados desde un sub-menú arriba:

- **Consola SQL** — cuadro negro grande con letra verde monoespaciada para lanzar
  consultas de **solo lectura** y ver el resultado en tabla, con ejemplos precargados.
  `Ctrl + Enter` ejecuta. Tras una consulta, botones **Excel / CSV** descargan el resultado
  (re-ejecuta la consulta validada por la conexión de solo lectura; la exportación queda auditada).
- **Limpiar consultas SQL** — el Gestor de eventos se ensucia con las consultas que uno mismo
  lanza. Un botón (solo `admin`) las purga. **Nunca borra** los borrados, ediciones, logins ni
  los **intentos rechazados** — esos son la señal de alarma y se conservan. La propia purga
  queda registrada: quién la hizo y cuántas borró.
- **Gráficos y métricas** (`sql.php#metricas`) — panel de negocio, sin librerías externas
  (HTML/CSS puro). Cifras de cabecera (cotizado, aprobado, utilidad, conversión, órdenes
  por cobrar) y cuatro gráficos: cotizado por mes (12 meses), cotizaciones por estado,
  clientes que más facturan, servicios/productos más vendidos y asuntos que más facturan.
  Consultas en `includes/metricas.php`.
  > **Sin doble conteo:** una orden generada desde una cotización es una *copia* del mismo
  > trabajo, así que los rankings cuentan cada trabajo **una vez** (todas las cotizaciones +
  > las órdenes *directas*, sin cotización previa). Sumar ambas inflaba los totales al doble.
- **Gestor de eventos** (abajo, `sql.php#eventos`) — registro de **quién hizo qué y cuándo**
  (creaciones, ediciones, borrados, cambios de estado, inicios de sesión —también los
  fallidos— y consultas SQL). Filtrable por usuario, evento, entidad, rango de fechas y
  texto. Paginado. *(`logs.php` redirige aquí.)*

Barreras de la consola:

1. Solo rol `admin`.
2. Solo `SELECT / SHOW / DESCRIBE / EXPLAIN`; una única sentencia; sin comentarios SQL;
   sin palabras de escritura ni acceso a ficheros (`INSERT`, `DROP`, `OUTFILE`…).
3. `LIMIT 200` forzado.
4. **Recomendado en producción:** define `db_ro` en `includes/config.php` con un usuario
   MySQL que solo tenga `SELECT` (ver `config.example.php`). Es la barrera real.
5. Cada consulta ejecutada (o rechazada) queda registrada en el gestor de eventos.

## Stack

PHP 8.3 + MySQL (PDO) · sin frameworks · pensado para Hostinger (LiteSpeed).

## Estructura

```
├── index.php          Dashboard / resumen
├── login.php          Inicio de sesión
├── logout.php
├── setup.php          Crea el primer admin (BORRAR tras usarlo)
├── usuarios.php       ADMIN: usuarios, permisos por casillas, activar/desactivar
├── servicios.php      CRUD de servicios  ┐ un solo enlace en el menú
├── productos.php      CRUD de productos  ┘ ("Servicios y Productos"), con sub-pestañas
├── asunto_add.php     (JSON) alta rápida de un asunto
├── asunto_del.php     (JSON) baja de un asunto
├── asunto_items.php   (JSON) catálogo de un asunto
├── cotizaciones.php   Listado (filtros + borrado en lote) de cotizaciones/órdenes
├── proyectos.php      Grid de plataformas SaaS (estado, clientes, MRR)
├── proyecto.php       Clientes/suscripciones de una plataforma
├── sql.php            Consola SQL + Gestor de eventos, en pestañas (solo admin)
├── logs.php           (redirige a sql.php?tab=eventos)
├── includes/
│   ├── config.php          (secretos · NO en git · solo en servidor)
│   ├── config.example.php  Plantilla de configuración (incl. db_ro opcional)
│   ├── bootstrap.php       Une config + db + funciones + auth + audit
│   ├── db.php              Conexión PDO (+ dbReadOnly para la consola SQL)
│   ├── auth.php            Login, sesión, roles
│   ├── audit.php           registrarLog() — bitácora de auditoría
│   ├── functions.php       Helpers (escape, moneda, CSRF, flash, márgenes)
│   ├── layout_header.php   Cabecera + menú
│   ├── subnav_catalogo.php Sub-pestañas Servicios | Productos
│   ├── proyectos.php       Ping de actividad + cálculo del MRR
│   ├── metricas.php        Consultas del panel de gráficos
│   └── layout_footer.php
├── assets/css/app.css
├── database/
│   ├── 01_schema.sql       Tablas
│   ├── 02_seed.sql         Categorías + 81 servicios + productos ejemplo
│   ├── 03_cotizaciones.sql Cotizaciones + items
│   └── 04_logs.sql         Tabla de auditoría
├── .htaccess
└── .gitignore
```

## Arrancar el servidor en local (Docker)

Entorno de previsualización con Docker (Apache + PHP 8.3 + MariaDB). No es
producción; sirve para probar todo en `http://localhost:8080`.

Se levanta con **dos contenedores** (`docker run`, sin Docker Compose):
`crm-db` (MariaDB) y `crm-web` (Apache + PHP), ambos en la red `crmsmed`.

**Requisitos:** Docker instalado y funcionando (`docker ps` sin errores).

### A) Día a día — si los contenedores ya existen

```bash
docker start crm-db          # 1. arrancar la base de datos
docker start crm-web         # 2. arrancar el servidor web
docker ps --filter name=crm  # 3. comprobar que ambos están "Up"
```

Abre **<http://localhost:8080>** → entra en `/login.php`:

- **Correo:** `admin@smed.local`
- **Contraseña:** `demo12345`

Para parar al terminar:

```bash
docker stop crm-web crm-db
```

### B) Primera vez — crear los contenedores desde cero

Ejecuta todo **desde la raíz del proyecto** (`CRM_SMED/`):

```bash
# 1. config.php apuntando a la BD del contenedor (host: crm-db)
cp includes/config.example.php includes/config.php
#    edita includes/config.php -> 'host' => 'crm-db', 'pass' => 'demolocal123'

# 2. red compartida entre los dos contenedores
docker network create crmsmed

# 3. imagen del web (Apache + PHP 8.3 + gd + pdo_mysql)
docker build -t crm-smed-web .devlocal

# 4. base de datos (se crea, importa schema+seed+admin demo al primer arranque)
docker run -d --name crm-db --network crmsmed \
  -e MARIADB_DATABASE=u938972921_crm \
  -e MARIADB_USER=u938972921_smed \
  -e MARIADB_PASSWORD=demolocal123 \
  -e MARIADB_ROOT_PASSWORD=root \
  -v "$(pwd)/database/01_schema.sql:/docker-entrypoint-initdb.d/01_schema.sql:ro" \
  -v "$(pwd)/database/02_seed.sql:/docker-entrypoint-initdb.d/02_seed.sql:ro" \
  -v "$(pwd)/.devlocal/03_admin.sql:/docker-entrypoint-initdb.d/03_admin.sql:ro" \
  mariadb:11

# 5. servidor web (monta el proyecto, publica el puerto 8080)
docker run -d --name crm-web --network crmsmed \
  -p 8080:80 \
  -v "$(pwd):/var/www/html" \
  crm-smed-web
```

> **Nota:** solo `01_schema.sql` y `02_seed.sql` se importan solos. Las migraciones
> posteriores se cargan a mano una vez que la BD esté arriba:
>
> ```bash
> docker exec -i crm-db mariadb -u root -proot u938972921_crm < database/03_cotizaciones.sql
> docker exec -i crm-db mariadb -u root -proot u938972921_crm < database/04_logs.sql
> ```

### Comandos útiles

```bash
docker logs -f crm-web                 # ver logs del servidor web
docker logs -f crm-db                  # ver logs de la base de datos
docker stop crm-web crm-db             # parar
docker rm -f crm-web crm-db            # borrar contenedores (la BD se conserva en su volumen)
```

## Puesta en marcha (Hostinger)

1. **Crear la BD** en *Bases de datos → Administración*
   (ej. `u938972921_crm`, usuario `u938972921_smed`).
2. **Importar** en *phpMyAdmin*, en orden:
   1. `database/01_schema.sql`
   2. `database/02_seed.sql`
   3. `database/03_cotizaciones.sql`
   4. `database/04_logs.sql`
   5. `database/05_orden_origen.sql`
   6. `database/06_vistas.sql`
   7. `database/07_asuntos.sql`
   8. `database/09_proyectos.sql`
   9. `database/10_negociacion_avisos.sql`
   10. `database/11_permisos.sql`
   11. `database/12_clientes.sql`
   12. `database/13_finanzas.sql`
   13. `database/14_v2.sql`  *(v2.0.0)*
   > El módulo Clientes solo crea las tablas (vacías). La base de la Cámara de
   > Comercio (pool de prospectos) se carga aparte con `LOAD DATA`; en hosting
   > compartido conviene importar solo un subconjunto, no el millón de filas.
3. **Configurar:** copiar `includes/config.example.php` → `includes/config.php`
   y poner los datos reales de la BD. (Este archivo no se sube a git.)
   Copiar `.env.example` → `.env` y pegar la clave de Groq. (Tampoco va a git.)
4. **Subir** los archivos al subdominio (Git de Hostinger o Administrador de archivos).
5. **Crear el admin:** abrir `https://crm.smedtech.com.co/setup.php`, crear el usuario.
   **Luego BORRAR `setup.php` del servidor.**
6. Entrar en `/login.php`. ✅

## Seguridad

- Contraseñas con `password_hash` (bcrypt).
- Sentencias preparadas (PDO) — sin SQL injection.
- Token CSRF en todos los formularios.
- Escape de salida con `e()` — sin XSS.
- `.htaccess` bloquea acceso directo a `includes/`, `database/`, `.sql`, `config.php`.
- `noindex, nofollow` — fuera de buscadores.
- **Nada se borra a mano** (v2): se archiva; la eliminación definitiva a los 2 años exige aprobación de un admin.
- **Bitácora de auditoría**: todo archivado/restauración/eliminación/edición/login queda registrado con usuario,
  fecha e IP (`logs.php`, solo admin).
- **Consola SQL** blindada: solo lectura, solo admin, `LIMIT` forzado y — si se configura
  `db_ro` — sobre un usuario MySQL sin permisos de escritura.
