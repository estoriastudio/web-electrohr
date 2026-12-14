---
spec_id: HR-021
type: new-module
variant: workflow
title: Solicitud de personal y visto bueno de RH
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

# HR-021 · Recursos Humanos — Solicitud de personal y visto bueno de RH

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** Módulo nuevo (CRUD + Workflow)

> ✓ Estado: **Implementado** (2026-12-01). Este spec describe código que ya existe: no lo vuelvas a implementar. Los cambios nuevos van en un spec de extensión (C1–C4).

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`
- `docs/livewire-conventions.md`

## 1. Propósito

Que el Supervisor o el Gerente pida a RH la gente que necesita en su Obra, y que RH apruebe con un clic lo que no tiene conflicto. Un mismo trabajador pedido por dos Obras, o pedido estando asignado en otra, llega a RH como conflicto y se resuelve con un clic. Al aprobar se crea la asignación (HR-019).

**Flujo de interacción**

Supervisor / Gerente (Solicitud de personal):
1. Elige Proyecto y Obra (solo las suyas). Ve a todo el personal activo y en pre-registro con su situación: Sin asignación, Asignado en {Obra}, Solicitado por {Obra}, Ya está en esta Obra, Pre-registro.
2. Filtra por nombre o apodo, cuadrilla (ej. OPERADORES), cargo, situación y ubicación; selecciona personas o "Seleccionar cuadrilla" y las agrega al borrador.
3. Pone "A partir de" y pulsa "Enviar solicitud a RH". Puede retirar líneas pendientes.
4. Si otra Obra está pidiendo a alguien de su gente, ve el aviso.

RH (Bandeja de personal):
5. Pestaña "Pendientes": una fila por solicitud (Obra, quién, cuántas personas, a partir de). "Visto bueno" aprueba todas las líneas sin conflicto; las que tienen conflicto pasan a "Conflictos". También "Rechazar…" por persona o la solicitud completa, con motivo.
6. Pestaña "Conflictos": por persona, dónde está hoy y qué Obras la piden. Botones: "Asignar aquí" (en una de las Obras que la piden), "Dejar donde está", "Otra Obra…". Las demás solicitudes de esa persona se rechazan solas.

## 2. Modelos

### StaffRequest — tabla `staff_requests`

auditable: sí · soft_deletes: no

| Columna | Tipo | Null | Notas |
|---|---|---|---|
| `project_work_id` | foreignId | no | Obra que pide. |
| `requested_by_user_id` | foreignId | no |  |
| `start_date` | date | sí | "A partir de". Al aprobar se usa el mayor entre esta fecha y la fecha mínima de HR-019. |
| `status` | string | no | draft \| sent \| closed. Default draft. Un borrador por usuario y Obra. |
| `sent_at` | timestamp | sí |  |

Relaciones:
- `belongsTo` → ProjectWork (`project_work_id`)
- `belongsTo` → User (`requested_by_user_id`)
- `hasMany` → StaffRequestLine

### StaffRequestLine — tabla `staff_request_lines` · detalle de StaffRequest (sin pantalla propia)

auditable: no · soft_deletes: no

| Columna | Tipo | Null | Notas |
|---|---|---|---|
| `staff_request_id` | foreignId | no | cascadeOnDelete. |
| `worker_id` | foreignId | no | Único por solicitud. |
| `worker_group_id` | foreignId | sí | Cuadrilla de la persona al pedirla. |
| `status` | string | no | pending \| approved \| rejected \| withdrawn. Default pending. |
| `effective_date` | date | sí | Fecha con la que quedó asignada. |
| `worker_assignment_id` | foreignId | sí | Asignación que creó al aprobarse. |
| `resolved_by_user_id` | foreignId | sí |  |
| `resolved_at` | timestamp | sí |  |
| `resolution` | text | sí | Motivo del rechazo o nota ("Visto bueno", "Ya estaba en esta Obra", "Resuelto por RH: asignado a SE Güemez"). |

Relaciones:
- `belongsTo` → StaffRequest (`staff_request_id`)
- `belongsTo` → Worker (`worker_id`)
- `belongsTo` → WorkerGroup (`worker_group_id`)
- `belongsTo` → WorkerAssignment (`worker_assignment_id`)

## 3. Rutas

- **Prefijo:** `/human_resources/staff-requests`
- **Nombres de ruta:** `human_resources.staff-requests.*`
- **Middleware:** `auth + permission:hr_staff_requests.{view|create|authorize}`

## 4. Vistas

Carpeta: `resources/views/human_resources/staff-requests` · layout: `layouts.app`

| Vista | Render | Comportamiento |
|---|---|---|
| `index.blade.php` | Blade + Livewire | Supervisor/Gerente: selector de Obra, tabla de personal con filtros y casillas, panel del borrador ("A partir de", quitar, Enviar a RH) y lista de sus solicitudes enviadas con el estatus de cada línea y "Retirar". RH: redirige a la Bandeja de personal (HR-019) en la pestaña Pendientes. |
| `show.blade.php` | Blade | Detalle de una solicitud: Obra, quién, cuándo, a partir de y cada línea con su estatus, fecha efectiva y resolución. |

**Búsqueda / filtros:** Supervisor: nombre o apodo, cuadrilla, cargo, situación y ubicación; muestra 100 filas y "Ver más". RH: búsqueda por Obra o solicitante

## 5. Estatus y transiciones

| Valor | Etiqueta | Puede pasar a |
|---|---|---|
| `draft` | Borrador | sent (Enviar a RH; necesita al menos una línea) |
| `sent` | Enviada a RH | closed (sola, cuando ya no le quedan líneas pendientes) |
| `closed` | Cerrada | — |

## 6. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-016, HR-017 y HR-019. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- El Supervisor o Gerente solo pide para Obras que tiene a su cargo (`assignedProjectWorkIds`). En la tabla no se pueden seleccionar quienes "Ya están en esta Obra".
- Una línea tiene conflicto si la persona tiene asignación vigente en otra Obra, o si otra Obra distinta tiene una línea pendiente por ella en una solicitud enviada (status sent). Las líneas de borradores no cuentan, ni para conflictos ni para la situación "Solicitado por {Obra}" ni para el aviso "Otra Obra está solicitando…" (prototipo: `lineConflict` y `pendingLines`, que solo toma solicitudes SENT, rules.js:172-187).
- Visto bueno: aprueba todas las líneas pendientes sin conflicto con fecha = mayor entre "A partir de" y la fecha mínima de HR-019; crea la asignación (source request) y activa a quien está en pre-registro. Si la persona ya estaba en esa Obra, la línea se aprueba con la nota "Ya estaba en esta Obra" sin crear nada. Las líneas con conflicto no se tocan y aparecen en Conflictos. Registra "Visto bueno de solicitud: N aprobado(s), M a Conflictos" (prototipo: `approveRequest`, D6-10).
- Resolver conflicto (prototipo: `resolveConflict`, D6-11): "Asignar aquí" aprueba esa línea; "Otra Obra…" reasigna con Obra y fecha elegidas (HR-019); "Dejar donde está" no mueve a nadie. En los tres casos las demás líneas pendientes de esa persona se rechazan con "Resuelto por RH: {se queda en | asignado a} {Obra}".
- Rechazar una línea o la solicitud completa pide motivo. Retirar (solicitante) solo aplica a líneas pendientes y queda como withdrawn.
- La solicitud pasa a closed sola cuando ninguna línea queda pendiente.
- Aviso al Supervisor/Gerente: "Otra Obra está solicitando a N trabajador(es) de tu personal" mientras exista una línea pendiente de otra Obra por alguien asignado a sus Obras (prototipo: `requestedAway`).
- Contador de RH: "N solicitud(es) de personal pendientes en la bandeja" (solicitudes en sent).
- Bandeja personal (decisión de HR-024): al resolver las líneas de una solicitud (visto bueno, rechazo o conflicto resuelto), el resultado se envía a la bandeja personal de quien la pidió con `NotificationService::sendToRecipients`: "Solicitud {folio} · {Obra}: N aprobada(s) desde dd/mm, M rechazada(s) (motivo)". En una resolución en bloque o un visto bueno, un solo mensaje por solicitante con el resumen agrupado por resultado (como agrupa el prototipo sus avisos, `notifications`, rules.js:2528-2540).
- Una salida de Obra pendiente (HR-022) de una persona que se movió por aquí queda como "Ya se movió por otra vía".
- Dirección consulta en solo lectura, como da la matriz implementada en HR-016 (`hr_staff_requests`: DIR V): ve la pestaña "Pendientes" de la Bandeja de personal con todas las solicitudes y su resolución, sin casillas ni botones. (Sin respaldo en el prototipo, donde Dirección no abre la Bandeja de personal; se respeta la matriz vigente.)
- Eliminar solo aplica al borrador: su autor lo descarta con confirmación ("Descartar solicitud: los trabajadores regresarán a la lista.") y se borra junto con sus líneas; dentro del borrador se quitan personas o una cuadrilla. Una solicitud enviada nunca se borra: el solicitante retira sus líneas pendientes ("Retirar…", status withdrawn, con registro en la bitácora) y RH rechaza con motivo (prototipo: assignment.js:149-151 y 116, `withdrawRequestLines`).

## 7. Validaciones

| Campo | Regla |
|---|---|
| `project_work_id` | required\|exists:project_works,id; dentro de las Obras del usuario |
| `worker_ids` | required\|array\|min:1; cada uno activo o en pre-registro |
| `start_date` | required\|date; dentro del periodo de nómina en curso (viernes a jueves); por omisión hoy (prototipo assignment.js:61 y 97) |
| `resolution` | required al rechazar\|string\|max:500 |

## 8. Excepciones a los docs

Estas reglas de este spec **sustituyen** a las de docs/ solo para este cambio:

- Eliminar: la ruta destroy solo acepta solicitudes en draft de su autor (regla de borrador) y no registra NotificationService, porque el borrador no se envió (prototipo assignment.js:151); con una solicitud enviada responde con flash error.
- No hay vista edit: el borrador se edita en el index (componente Livewire) y una solicitud enviada ya no se edita, solo se retiran líneas.
- Las pestañas Pendientes y Conflictos viven en la Bandeja de personal de HR-019 (resources/views/human_resources/worker-assignments/), no en una vista propia de este módulo.

## 9. Preguntas abiertas

- [x] ¿"A partir de" puede ser una fecha pasada de la semana en curso (el prototipo lo acepta y la topa con la fecha mínima)? → **Sí, cualquier día del periodo en curso (viernes a jueves), pasado o futuro; por omisión hoy. El campo del prototipo tiene min = inicio y max = fin de la semana activa (assignment.js:61 y 97) y al aprobar se usa el mayor entre esa fecha y la fecha mínima (`approveRequest`).**
- [x] ¿El Gerente puede pedir para cualquier Obra de su Proyecto aunque no sea supervisor de captura de ella? (en el prototipo sí) → **Sí: en el prototipo las Obras del Gerente son todas las de los Proyectos que gerencia (`sitesOfUser` para MANAGER, store.js) y las mismas aparecen en su Solicitud de personal.**

## 10. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

**Además, fuera de alcance en este spec:**

- Notificaciones por correo o push (los avisos se calculan en pantalla).

## 11. Orden de implementación

1. Migraciones (en orden de FKs)
2. Modelos: fillable, casts, relaciones
3. Controller(s) y rutas en routes/web.php
4. Componentes Livewire
5. Vistas Blade y entrada en el menú de navegación

## 12. Criterios de aceptación

- [ ] `php artisan migrate` corre sin errores; las migraciones se crean en orden de dependencia de FKs.
- [ ] `StaffRequest` declara `$fillable`, `$casts` y las relaciones belongsTo(ProjectWork), belongsTo(User), hasMany(StaffRequestLine).
- [ ] `StaffRequestLine` declara `$fillable`, `$casts` y las relaciones belongsTo(StaffRequest), belongsTo(Worker), belongsTo(WorkerGroup), belongsTo(WorkerAssignment).
- [ ] `Route::resource('human_resources.staff-requests', StaffRequestController::class)` bajo middleware `auth + permission:hr_staff_requests.{view|create|authorize}`; `create()` redirige a `human_resources.staff-requests.index`.
- [ ] `StaffRequestLine` se crea y edita desde la pantalla de `StaffRequest`; no tiene controller ni rutas propios.
- [ ] Existe `resources/views/human_resources/staff-requests/index.blade.php` que extiende `layouts.app` y monta un componente Livewire según docs/livewire-conventions.md.
- [ ] Existe `resources/views/human_resources/staff-requests/show.blade.php` que extiende `layouts.app`.
- [ ] El módulo tiene su entrada en el menú de navegación (parcial de `resources/views/layouts/`) apuntando a `human_resources.staff-requests.index`.
- [ ] El index pagina con `paginate(25)`; búsqueda/filtros: Supervisor: nombre o apodo, cuadrilla, cargo, situación y ubicación; muestra 100 filas y "Ver más". RH: búsqueda por Obra o solicitante.
- [ ] Los errores de validación se muestran en el formulario y el modal de creación se reabre si hay errores.
- [ ] Eliminar pide confirmación previa.
- [ ] store/update/destroy de StaffRequest registran NotificationService con `type` = nombre del modelo (también desde componentes Livewire).
- [ ] Los mensajes flash usan las llaves success / error / info.
- [ ] El estatus solo cambia por las transiciones declaradas en la tabla de estatus; una transición no permitida regresa con flash `error`.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-021]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
