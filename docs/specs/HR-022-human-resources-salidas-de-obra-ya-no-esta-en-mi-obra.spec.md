---
spec_id: HR-022
type: new-module
variant: workflow
title: Salidas de Obra: "Ya no está en mi Obra"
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
open_questions: 0
---

# HR-022 · Recursos Humanos — Salidas de Obra: "Ya no está en mi Obra"

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** Módulo nuevo (CRUD + Workflow)

> ✓ Estado: **Implementado** (2026-12-01). Este spec describe código que ya existe: no lo vuelvas a implementar. Los cambios nuevos van en un spec de extensión (C1–C4).

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`

## 1. Propósito

Que el Supervisor o el Gerente avise a RH que alguien dejó su Obra (se fue a otra, renunció o dejó de venir, otro motivo) y que RH decida qué hacer: reasignarlo, registrar la baja, dejarlo sin asignación o rechazar el aviso. Mientras RH decide, la persona sigue en el padrón y se captura como siempre (Falta si no vino).

**Flujo de interacción**

Supervisor / Gerente:
1. En Asistencias, Mis trabajadores o el perfil, selecciona a una o varias personas → "Ya no está en mi Obra…".
2. Captura el último día en la Obra (hoy o antes), el motivo (Se fue a otra Obra, Renunció o dejó de venir, Otro motivo) y una nota.
3. La persona queda marcada "Salida en RH" en su padrón.

RH (Bandeja de personal → Salidas de Obra):
4. Ve por fila: persona, Obra, último día, motivo, nota, quién avisó y "Cierre: dd/mm (tiene captura)" cuando hay días capturados después del último día.
5. Acciones: "Reasignar…" (Obra y fecha), "Registrar baja…", "Dejar sin asignación", "Rechazar…" (motivo). En bloque: Dejar sin asignación o Rechazar.
6. Quien avisó ve el resultado agrupado en sus avisos.

## 2. Modelos

### WorkerReleaseRequest — tabla `worker_release_requests`

auditable: sí · soft_deletes: no

| Columna | Tipo | Null | Notas |
|---|---|---|---|
| `worker_id` | foreignId | no |  |
| `worker_assignment_id` | foreignId | no | Asignación vigente al avisar. |
| `project_work_id` | foreignId | no |  |
| `last_day` | date | no | Último día en la Obra. No futuro, no antes de su llegada. |
| `reason` | string | no | moved \| quit \| other (Se fue a otra Obra · Renunció o dejó de venir · Otro motivo). |
| `note` | text | sí |  |
| `requested_by_user_id` | foreignId | no |  |
| `status` | string | no | pending \| reassigned \| terminated \| unassigned \| rejected. Default pending. |
| `resolved_by_user_id` | foreignId | sí |  |
| `resolved_at` | timestamp | sí |  |
| `resolution` | text | sí | Motivo de la decisión de RH. |

Relaciones:
- `belongsTo` → Worker (`worker_id`)
- `belongsTo` → WorkerAssignment (`worker_assignment_id`)
- `belongsTo` → ProjectWork (`project_work_id`)
- `belongsTo` → User (`requested_by_user_id`)

## 3. Rutas

- **Prefijo:** `/human_resources/release-requests`
- **Nombres de ruta:** `human_resources.release-requests.*`
- **Middleware:** `auth + permission:hr_release_requests.{view|create|authorize}`

## 4. Vistas

Carpeta: `resources/views/human_resources/release-requests` · layout: `layouts.app`

| Vista | Render | Comportamiento |
|---|---|---|
| `index.blade.php` | Blade | Para RH redirige a la Bandeja de personal en la pestaña "Salidas de Obra" (tabla con casillas, acciones por fila y en bloque). Para Supervisor/Gerente lista sus avisos con estatus y resolución. |

**Búsqueda / filtros:** RH: filtros por Proyecto, Obra, motivo y búsqueda por nombre

## 5. Estatus y transiciones

| Valor | Etiqueta | Puede pasar a |
|---|---|---|
| `pending` | Pendiente en RH | reassigned, terminated, unassigned, rejected |
| `reassigned` | Reasignado | — |
| `terminated` | Baja registrada | — |
| `unassigned` | Sin asignación | — |
| `rejected` | Rechazada | — |

## 6. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-016, HR-019 y HR-021. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- El aviso se rechaza por persona con su motivo si: no está en una de las Obras del usuario; no tiene asignación vigente; falta el último día; el último día es futuro ("el último día no puede ser futuro"); es anterior a su llegada; o ya tiene una salida pendiente ("ya tiene una salida pendiente en RH"). Las demás personas de la selección sí se envían (prototipo: `requestRelease`, D6-04).
- Mientras está pendiente la persona sigue en el padrón con la marca "Salida en RH" y se captura normal.
- Estatus calculado "Ya se movió por otra vía": un aviso pendiente cuya asignación ya no es la vigente (conflicto resuelto, baja del ERP, reasignación) se muestra así y ya no tiene acciones (prototipo: `releaseStatus`).
- Fecha de cierre = el último día avisado o el último día ya capturado en esa Obra si es posterior; se muestra "Cierre: dd/mm (tiene captura)" (prototipo: `releaseCloseDate`, D6-12).
- Reasignar usa HR-019 con Obra y fecha. Registrar baja… (prototipo: `resolveRelease` → `registerTermination` → `processTermination`, rules.js:1305, 1343 y 429): en una transacción cierra la asignación vigente con end_date = fecha de cierre y closed_reason "Baja ({motivo})", y crea la baja con `WorkerTerminationService::terminate()` con termination_date = fecha de cierre, project_work_id = Obra del aviso y reason = nota de RH o el motivo del aviso. El diálogo pide también el tipo de baja (resignation, dismissal o rest), que la validación actual exige; por omisión resignation si el motivo del aviso es quit (sin respaldo en el prototipo, que solo pide fecha y motivo). Todo esto vive en un método nuevo `WorkerTerminationService::terminateAndCloseAssignment(Worker $worker, array $data)` (cierra la asignación y llama a `terminate()`); "Registrar baja…" solo llama a ese método. HR-032 después lo une con `terminate()` para que toda baja pase por un solo método y agrega la cancelación de descansos y vacaciones posteriores. Dejar sin asignación cierra la asignación en la fecha de cierre: la persona pasa a "Sin asignación" e Incongruencias. Rechazar pide motivo y la persona sigue en la Obra.
- En bloque solo aplican Dejar sin asignación y Rechazar (reasignar necesita destino).
- Avisos del solicitante (últimos 2 días): "Salidas de Obra resueltas por RH (N): {nombre}: {resultado}…", en warn si alguna fue rechazada.
- Bandeja personal (decisión de HR-024): al resolver una salida de Obra (reasignada, baja, sin asignación o rechazada), el resultado se envía a la bandeja personal de quien la pidió con `NotificationService::sendToRecipients`, con el mismo texto del aviso. En una resolución en bloque o un visto bueno, un solo mensaje por solicitante con el resumen agrupado por resultado (como agrupa el prototipo sus avisos, `notifications`, rules.js:2528-2540).
- Contador de RH: "N salida(s) de Obra por resolver en la bandeja".
- Dirección consulta en solo lectura, como da la matriz implementada en HR-016 (`hr_release_requests`: DIR V): ve la pestaña "Salidas de Obra" de la Bandeja de personal con todos los avisos y su resolución, sin casillas ni botones. (Sin respaldo en el prototipo, donde Dirección no abre la Bandeja de personal; se respeta la matriz vigente.)
- Los avisos no se borran ni se retiran (prototipo: `requestRelease` y `resolveRelease` no tienen borrado; cada fila solo ofrece Reasignar, Registrar baja, Dejar sin asignación y Rechazar, assignment.js:368). Un aviso equivocado lo rechaza RH con motivo (estatus rejected) y queda en el historial. No hay ruta destroy ni botón de eliminar para ningún rol.

## 7. Validaciones

| Campo | Regla |
|---|---|
| `worker_ids` | required\|array\|min:1 |
| `last_day` | required\|date\|before_or_equal:today |
| `reason` | required\|in:moved,quit,other |
| `note` | nullable\|string\|max:500 |
| `resolution` | required al rechazar\|string\|max:500 |
| `termination_type` | required al registrar baja\|in:resignation,dismissal,rest |

## 8. Excepciones a los docs

Estas reglas de este spec **sustituyen** a las de docs/ solo para este cambio:

- No hay vistas show ni edit: el aviso se crea desde modales en Asistencias, Mis trabajadores y el perfil, y se resuelve en la Bandeja de personal.
- No hay eliminar: los criterios generales "Eliminar pide confirmación previa" y el registro de NotificationService en destroy no aplican. Solo se registran store (aviso) y la resolución de RH.

## 9. Preguntas abiertas

- [x] Con motivo "Renunció o dejó de venir", ¿RH siempre registra baja, o a veces solo deja sin asignación? → **RH decide en cada caso; el motivo no fuerza la acción. En el prototipo cada fila ofrece las cuatro acciones (assignment.js:368) y `resolveRelease` acepta cualquiera; en la demo D6-12 "Renunció" se resuelve con Registrar baja y "Otro motivo" con Dejar sin asignación.**

## 10. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

## 11. Orden de implementación

1. Migraciones (en orden de FKs)
2. Modelos: fillable, casts, relaciones
3. Controller(s) y rutas en routes/web.php
4. Vistas Blade y entrada en el menú de navegación

## 12. Criterios de aceptación

- [ ] `php artisan migrate` corre sin errores; las migraciones se crean en orden de dependencia de FKs.
- [ ] `WorkerReleaseRequest` declara `$fillable`, `$casts` y las relaciones belongsTo(Worker), belongsTo(WorkerAssignment), belongsTo(ProjectWork), belongsTo(User).
- [ ] `Route::resource('human_resources.release-requests', WorkerReleaseRequestController::class)` bajo middleware `auth + permission:hr_release_requests.{view|create|authorize}`; `create()` redirige a `human_resources.release-requests.index`.
- [ ] Existe `resources/views/human_resources/release-requests/index.blade.php` que extiende `layouts.app`.
- [ ] El módulo tiene su entrada en el menú de navegación (parcial de `resources/views/layouts/`) apuntando a `human_resources.release-requests.index`.
- [ ] El index pagina con `paginate(25)`; búsqueda/filtros: RH: filtros por Proyecto, Obra, motivo y búsqueda por nombre.
- [ ] Los errores de validación se muestran en el formulario y el modal de creación se reabre si hay errores.
- [ ] Eliminar pide confirmación previa.
- [ ] store/update/destroy de WorkerReleaseRequest registran NotificationService con `type` = nombre del modelo (también desde componentes Livewire).
- [ ] Los mensajes flash usan las llaves success / error / info.
- [ ] El estatus solo cambia por las transiciones declaradas en la tabla de estatus; una transición no permitida regresa con flash `error`.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-022]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
