# Decisiones y pendientes · CRM SMED

Lo que se decidió y **por qué**, para no volver a discutirlo; y lo que queda por hacer.

---

## Decisiones de arquitectura

### 1. Las PLATAFORMAS y los SERVICIOS son dos negocios distintos. No se mezclan

**Decisión (12/07/2026):** el módulo de **Proyectos** (SMED Bakery, SMED Sports…) y el de
**Cotizaciones / Servicios** (SMED Support, Dev, Networks, Guard) son **mundos independientes**.
No se unifican en una "ficha de cliente" común.

**Por qué:**

- Bakery y Sports son **producto SaaS**: un cliente paga una **cuota recurrente** por usar una
  plataforma que ya existe. El ingreso es **MRR**.
- Support / Networks / Guard son **servicios de proyecto**: se cotiza un trabajo concreto, se
  aprueba, se ejecuta y se cobra. El ingreso es **puntual**.

Son ciclos de venta, de cobro y de operación **diferentes**. Que una clienta de Bakery
también necesite una red **no los convierte en lo mismo**: eso es *otro proceso*, con su
cotización y su orden de pago, por el camino normal.

**Consecuencia práctica:** un mismo nombre puede aparecer en Cotizaciones y en Suscripciones.
**Es correcto.** No hay que "arreglarlo" fusionándolos. SMED no vende un "todo en uno".

> Si algún día se quiere ver a un cliente de forma transversal, será una **consulta de lectura**
> (la consola SQL ya lo permite), nunca una fusión de los dos modelos.

### 2. El estado "en negociación" nunca cuenta como ingreso

Un cliente con el que se está hablando **no es dinero**. Va en una cifra aparte
(*"Podrías ganar"*), nunca sumado al MRR real. Mezclarlos llevaría a decisiones malas.

### 3. Descartar un aviso no borra la deuda

La campanita permite ocultar avisos, pero si la **situación cambia** (p. ej. un cliente pasa a
mora), el aviso **reaparece**. Un botón de "borrar" que hiciera olvidar un impago sería una
forma cómoda de perder dinero.

### 4. La orden de pago sobrevive a su cotización

`ON DELETE SET NULL`: si se borra la cotización, la orden **no** se borra — es un documento de
cobro. Solo pierde el enlace.

### 5. Nada se borra: se archiva (v2.0.0, 29/11/2026)

**Decisión:** ningún registro se elimina desde la interfaz; pasa a **archivado** y se puede restaurar.
La eliminación definitiva solo ocurre a los **2 años** de archivado, con aviso **5 días antes**, y
**únicamente si un admin la aprueba**. Sin aprobación, no se borra nada.

**Por qué:** un borrado accidental (o malintencionado) no debe hacer perder información del negocio;
y la limpieza de datos viejos debe ser una decisión consciente, con respaldo descargable.

### 6. Guard cuenta como Networks en los códigos (v2.0.0)

Los códigos usan solo tres pilares (SD, SN, SS). **Smed Guard** (videovigilancia) va con **SN**.
La categoría Guard se conserva para filtrar y reportar.

---

## Pendientes

### Antes de desplegar (bloqueantes)

- [ ] **`git init` + primer commit.** Hoy no hay control de versiones: ni historial, ni vuelta
      atrás. Es lo más urgente y lo más barato.
- [ ] **Vaciar los datos de prueba.** Los clientes de las plataformas son inventados
      (Panadería Doña Ana, BetaGym Centro…): `DELETE FROM suscripciones;`
- [ ] **Borrar `setup.php`** del servidor en cuanto se cree el primer admin.
- [ ] **Usuario MySQL de solo lectura** (`db_ro` en `config.php`) para blindar la consola SQL.
- [ ] **Importar las migraciones** en Hostinger, en orden (`01` → `10`).

### Después del despliegue

- [ ] **Pantalla de gestión de usuarios.** Los roles `gerencia` y `operaciones` están
      programados, pero **no hay forma de dar de alta a nadie** sin entrar por SQL. Hoy solo
      existe 1 usuario. Si entra alguien al equipo, no se le puede dar acceso.
- [ ] **Pasarela de pagos con cobro recurrente** — *aplazado a propósito, no ahora*.
      Wompi o MercadoPago (pasarelas colombianas con soporte de recurrencia). El objetivo:
      que el estado `moroso` se marque **solo** cuando falle el cobro, en vez de depender de
      revisar las renovaciones a mano. Es lo que hace que el modelo de cuotas escale.
- [ ] **Límite de intentos de login.** Hoy se pueden probar contraseñas a lo bruto; los fallos
      se registran, pero no se bloquea nada.
- [ ] **Señal de uso desde las plataformas.** El CRM sabe *que* un cliente compró Bakery, pero
      no sabe **si la usa**. Si cada plataforma expusiera un endpoint simple
      (`/api/stats?cliente=X` → último acceso), el CRM podría avisar de *"no entra hace 25 días"*
      — el aviso más fiable de que va a cancelar, semanas antes de que pase.
- [ ] **Tests automatizados.** Cero por ahora: todo se verifica a mano.
- [ ] **Copias de seguridad** de la base de datos.
