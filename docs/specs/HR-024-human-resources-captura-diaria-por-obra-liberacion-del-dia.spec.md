---
spec_id: HR-024
type: new-module
variant: crud
title: Captura diaria por Obra, liberación del día, habilitación 24 h y apoyos
module: Recursos Humanos
module_key: human_resources
status: implementado
implemented: 2026-12-01
author: Jorge Peña
reviewers: []
branch: 
created: 2026-12-01
profile: docs/specs/_project.json
docs:
  - docs/controller-structure-and-notifications.md
  - docs/ui-kit-design-system.md
  - docs/ui-kit-table-structure.md
  - docs/livewire-conventions.md
open_questions: 0
---

# HR-024 · Recursos Humanos — Captura diaria por Obra, liberación del día, habilitación 24 h y apoyos

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** Módulo nuevo (CRUD)

> ✓ Estado: **Implementado** (2026-12-01). Este spec describe código que ya existe: no lo vuelvas a implementar. Los cambios nuevos van en un spec de extensión (C1–C4).

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`
- `docs/livewire-conventions.md`

## 1. Propósito

La captura diaria del Supervisor o el Gerente: el padrón de su Obra hoy, la incidencia de cada persona (en bloque o una por una), el incentivo semanal del jueves y "Liberar incidencias" para cerrar el día. Lo que no se captura a tiempo no se adivina después: otro día solo se captura si RH lo habilita 24 horas. Incluye los apoyos entre Obras (para costos) y el panel de Avisos de RH.

**Flujo de interacción**

1. Supervisor abre Asistencias: elige Obra (si tiene varias) y día (Hoy por omisión; Ayer y los demás días de la semana en consulta).
2. Ve el padrón con filtros (cuadrilla, cargo, estado, búsqueda) y marcas por fila: Vacaciones aprobadas, Descanso aprobado, Descanso rechazado (Falta bloqueada), Salida en RH, Pre-registro, Corrección pendiente.
3. Selecciona a todos (casilla del encabezado), una cuadrilla o personas, y aplica una incidencia en bloque; o cambia la de una persona.
4. Jueves (o último día pagado de un pago anticipado): define el incentivo A, B, C, D o N/A de cada persona.
5. "Liberar incidencias": si falta alguien en Pendiente o sin incentivo, no avanza y dice cuántos.
6. RH, desde la consulta por Obra (HR-033), "Habilitar captura al Supervisor (24 h)" para una Obra y fecha; el Supervisor ve "Fecha habilitada por RH hasta dd/mm hh:mm" y captura y libera ese día.
7. "Apoyo…" en una fila: la persona apoyó a otra Obra medio día o día completo.

## 2. Modelos

### AttendanceDayRelease — tabla `attendance_day_releases`

auditable: sí · soft_deletes: no

| Columna | Tipo | Null | Notas |
|---|---|---|---|
| `project_work_id` | foreignId | no | Único junto con date. |
| `date` | date | no |  |
| `released_by_user_id` | foreignId | no |  |
| `released_at` | timestamp | no |  |

Relaciones:
- `belongsTo` → ProjectWork (`project_work_id`)
- `belongsTo` → User (`released_by_user_id`)

### AttendanceUnlock — tabla `attendance_unlocks` · detalle de AttendanceDayRelease (sin pantalla propia)

auditable: sí · soft_deletes: no

| Columna | Tipo | Null | Notas |
|---|---|---|---|
| `project_work_id` | foreignId | no |  |
| `date` | date | no | Día habilitado. |
| `reason` | text | no | Motivo de RH, o "Automática: asignación desde el dd/mm de {nombre}". |
| `granted_by_user_id` | foreignId | sí | Null en las automáticas. |
| `granted_at` | timestamp | no |  |
| `expires_at` | timestamp | no | granted_at + 24 h. |
| `revoked_at` | timestamp | sí |  |
| `revoked_by_user_id` | foreignId | sí |  |

Relaciones:
- `belongsTo` → ProjectWork (`project_work_id`)
- `belongsTo` → User (`granted_by_user_id`)

### WorkerSupport — tabla `worker_supports` · detalle de AttendanceDayRelease (sin pantalla propia)

auditable: sí · soft_deletes: no

| Columna | Tipo | Null | Notas |
|---|---|---|---|
| `worker_id` | foreignId | no | Único junto con date. |
| `date` | date | no |  |
| `from_project_work_id` | foreignId | no | Obra donde está asignado y capturado. |
| `to_project_work_id` | foreignId | no | Obra a la que apoyó. |
| `fraction` | string | no | half \| full (Medio día · Día completo). |
| `set_by_user_id` | foreignId | no |  |

Relaciones:
- `belongsTo` → Worker (`worker_id`)
- `belongsTo` → ProjectWork (`from_project_work_id`)
- `belongsTo` → ProjectWork (`to_project_work_id`)

### AttendanceBulkCapture — tabla `attendance_bulk_captures` · detalle de AttendanceDayRelease (sin pantalla propia)

auditable: no · soft_deletes: no

| Columna | Tipo | Null | Notas |
|---|---|---|---|
| `project_work_id` | foreignId | no |  |
| `date` | date | no |  |
| `incident` | string | no |  |
| `applied_count` | unsignedInteger | no | Personas a las que se aplicó. |
| `roster_count` | unsignedInteger | no | Tamaño del padrón ese día. |
| `user_id` | foreignId | no | Quién aplicó. |

Relaciones:
- `belongsTo` → ProjectWork (`project_work_id`)
- `belongsTo` → User (`user_id`)

## 3. Rutas

- **Prefijo:** `/human_resources/daily-attendance`
- **Nombres de ruta:** `human_resources.daily-attendance.*`
- **Middleware:** `auth + permission:hr_attendances.{view|create|update}`

## 4. Vistas

Carpeta: `resources/views/human_resources/daily-attendance` · layout: `layouts.app`

| Vista | Render | Comportamiento |
|---|---|---|
| `index.blade.php` | Blade + Livewire | Captura diaria: selector de Obra y día, aviso del estado del día (abierto, liberado por X, habilitado por RH hasta…, solo consulta), tabla del padrón con filtros, casillas, incidencia por fila (lista según el bloqueo del día), apoyo, incentivo los días que toca, barra de acciones en bloque y botón "Liberar incidencias". En celular la tabla se desplaza dentro de su recuadro y los diálogos caben en pantalla (D6-09). |

**Búsqueda / filtros:** Filtros del padrón: cuadrilla, cargo, estado (pendiente, capturado, bloqueado) y nombre o apodo

## 5. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-016, HR-017, HR-018, HR-019 y HR-023. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- El Supervisor ve sus Obras de captura (HR-017); el Gerente, todas las Obras de sus Proyectos. La Oficina la captura RH.
- Incidencias de hoy: se capturan hasta que se libera el día. Cualquier otra fecha es solo consulta, salvo con una habilitación vigente (no revocada y antes de expires_at) para esa Obra y fecha (prototipo: `canFieldEditIncident`).
- Lista de incidencias por día (prototipo: `allowedIncidents`): un día normal ofrece Asistencia, Falta y Libranza A, B y C (no Descanso ni Vacaciones). Con vacaciones aprobadas (HR-028) solo Vacaciones o Vacaciones trabajadas; con descanso aprobado (HR-027) solo Descanso o Descanso trabajado; con descanso rechazado el día es Falta bloqueada y la fila ofrece "Solicitar corrección" aunque sea hoy (HR-029). Esos días aparecen precargados aunque nadie los capture.
- Choque entre Obras: si la persona ya tiene registro ese día en otra Obra, la captura se rechaza con "Ya lo registró {Obra} ese día. Si es un error, solicita corrección." (prototipo: `setIncident`).
- En bloque: aplica la incidencia a la selección; las filas bloqueadas o con choque no cambian y el resumen dice cuántas no se aplicaron y por qué. Cada aplicación guarda un AttendanceBulkCapture (base del control "100 % Asistencia en bloque", HR-034) (prototipo: `setIncidentBulk`, D6-01).
- Incentivo semanal: el jueves del periodo (o el último día pagado si hay pago anticipado, HR-041) cada persona del padrón necesita letra A, B, C, D o N/A antes de liberar. Se guarda en `incentives` con category = incentive, rate_type = letra (N/A se guarda como "NA") e incentive_date = ese día; uno por persona y periodo. La Oficina siempre N/A. Quien no tiene `hr_incentives.view` no ve la columna (prototipo: `setIncentive`, `isIncentiveDay`).
- Liberar incidencias crea el AttendanceDayRelease. No avanza si alguien sigue en Pendiente ("N trabajador(es) siguen en Pendiente.") o, en día de incentivo, si alguien no tiene letra ("Es jueves: N trabajador(es) sin incentivo A, B, C, D o N/A.") (prototipo: `concludeDayProblems`, `concludeDay`).
- Habilitar captura (RH, desde HR-033): crea un AttendanceUnlock de 24 h con motivo; se puede retirar antes. Una asignación nueva con fecha de inicio pasada (HR-019) crea habilitaciones automáticas para la Obra que recibe, un día por fecha hasta ayer, salvo periodos ya autorizados (prototipo: `grantUnlock`, `autoUnlockRetro`, D6-19). La habilitación abre solo incidencias, no horas extra.
- Capturar con fecha distinta a hoy (habilitada) registra NotificationService "Captura fuera de plazo" con el motivo de la habilitación.
- Apoyo: solo en días con incidencia trabajada; Obra destino distinta y fracción Medio día o Día completo. Es informativo: no cambia la nómina, solo mueve costo en Costos (HR-045). Se borra si el día deja de ser trabajado (prototipo: `setSupport`).
- Avisos de RH: componente en el encabezado de las pantallas de RH con el número de avisos y su lista, calculados al abrir (no se guardan). Este spec agrega para quien captura: a partir de las 18:00 "{Obra}: captura incompleta (N pendiente(s)) o día sin liberar."; el día de incentivo "{Obra}: hoy es jueves, define el incentivo semanal de cada trabajador."; y para RH "Obras sin liberar ayer: …". Los specs siguientes agregan los suyos (prototipo: `notifications`, rules.js:2501; la hora de las 18:00 sale de ahí).
- Entrega de los avisos (decisión del equipo 2026-12-01; el prototipo dice que en producción llegan "como notificación (push o correo)", router.js, pero el perfil excluye correo, Notifications, jobs y tareas programadas): los avisos se calculan en el componente al abrir la pantalla; además, cada resultado de una solicitud (aprobada o rechazada por RH, en HR-021, HR-022 y HR-026 a HR-029) se envía a la bandeja personal de quien la pidió con `NotificationService::sendToRecipients`. Correo y push quedan para un spec aparte.
- Acciones por fila que se habilitan cuando exista su spec: Proponer descanso (HR-027), Solicitar vacaciones (HR-028), Solicitar corrección (HR-029), Ya no está en mi Obra (HR-022), HE fuera de plazo (HR-026) y el botón "Alta en obra…" (HR-030).

## 6. Validaciones

| Campo | Regla |
|---|---|
| `incident` | required\|in:(lista permitida del día) |
| `worker_ids` | required\|array (en bloque); cada uno en el padrón de la Obra ese día |
| `rate_type (incentivo)` | required en día de incentivo\|in:A,B,C,D,NA |
| `unlock.reason` | required\|string\|max:500 |
| `support.fraction` | required\|in:half,full |

## 7. Excepciones a los docs

Estas reglas de este spec **sustituyen** a las de docs/ solo para este cambio:

- La pantalla es un solo index con componente Livewire: no hay create, show, edit ni destroy. Las acciones son métodos del componente (capturar, aplicar en bloque, incentivo, apoyo, liberar) y las rutas POST `unlock` y `unlock.revoke` para RH.
- AttendanceUnlock, WorkerSupport y AttendanceBulkCapture se capturan desde esta pantalla (o desde la consulta de RH en HR-033); no tienen rutas propias de CRUD.

## 8. Preguntas abiertas

- [x] ¿La captura por cuadrilla actual (`worker-groups/{id}/attendance`) se retira al tener esta pantalla, o conviven un tiempo? → **No conviven: la retira HR-049 antes de este spec (el RH anterior no se usa).**
- [x] ¿La hora de los avisos de captura incompleta (18:00) es la correcta para todas las Obras? → **Sí, 18:00 para todas: es la hora del prototipo (`notifications`, `hour >= 18`).**
- [x] ¿Los avisos deben llegar también por correo o push? (el prototipo dice que en producción llegan a la hora configurada; aquí solo se calculan en pantalla) → **No en este spec (decisión del equipo 2026-12-01): pantalla más bandeja personal para los resultados (regla de entrega de los avisos). Correo y push, en un spec aparte.**

## 9. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

**Además, fuera de alcance en este spec:**

- Las horas extra (HR-025).
- La captura general de RH (HR-033).
- Enviar avisos por correo o push.

## 10. Orden de implementación

1. Migraciones (en orden de FKs)
2. Modelos: fillable, casts, relaciones
3. Controller(s) y rutas en routes/web.php
4. Componentes Livewire
5. Vistas Blade y entrada en el menú de navegación

## 11. Criterios de aceptación

- [ ] `php artisan migrate` corre sin errores; las migraciones se crean en orden de dependencia de FKs.
- [ ] `AttendanceDayRelease` declara `$fillable`, `$casts` y las relaciones belongsTo(ProjectWork), belongsTo(User).
- [ ] `AttendanceUnlock` declara `$fillable`, `$casts` y las relaciones belongsTo(ProjectWork), belongsTo(User).
- [ ] `WorkerSupport` declara `$fillable`, `$casts` y las relaciones belongsTo(Worker), belongsTo(ProjectWork), belongsTo(ProjectWork).
- [ ] `AttendanceBulkCapture` declara `$fillable`, `$casts` y las relaciones belongsTo(ProjectWork), belongsTo(User).
- [ ] `Route::resource('human_resources.daily-attendance', AttendanceDayReleaseController::class)` bajo middleware `auth + permission:hr_attendances.{view|create|update}`; `create()` redirige a `human_resources.daily-attendance.index`.
- [ ] `AttendanceUnlock` se crea y edita desde la pantalla de `AttendanceDayRelease`; no tiene controller ni rutas propios.
- [ ] `WorkerSupport` se crea y edita desde la pantalla de `AttendanceDayRelease`; no tiene controller ni rutas propios.
- [ ] `AttendanceBulkCapture` se crea y edita desde la pantalla de `AttendanceDayRelease`; no tiene controller ni rutas propios.
- [ ] Existe `resources/views/human_resources/daily-attendance/index.blade.php` que extiende `layouts.app` y monta un componente Livewire según docs/livewire-conventions.md.
- [ ] El módulo tiene su entrada en el menú de navegación (parcial de `resources/views/layouts/`) apuntando a `human_resources.daily-attendance.index`.
- [ ] El index pagina con `paginate(25)`; búsqueda/filtros: Filtros del padrón: cuadrilla, cargo, estado (pendiente, capturado, bloqueado) y nombre o apodo.
- [ ] Los errores de validación se muestran en el formulario y el modal de creación se reabre si hay errores.
- [ ] Eliminar pide confirmación previa.
- [ ] store/update/destroy de AttendanceDayRelease, AttendanceUnlock, WorkerSupport registran NotificationService con `type` = nombre del modelo (también desde componentes Livewire).
- [ ] Los mensajes flash usan las llaves success / error / info.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-024]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
