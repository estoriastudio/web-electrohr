---
spec_id: HR-019
type: new-module
variant: workflow
title: Asignaciones de personal a Obra y Bandeja de personal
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

# HR-019 · Recursos Humanos — Asignaciones de personal a Obra y Bandeja de personal

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** Módulo nuevo (CRUD + Workflow)

> ✓ Estado: **Implementado** (2026-12-01). Este spec describe código que ya existe: no lo vuelvas a implementar. Los cambios nuevos van en un spec de extensión (C1–C4).

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`

## 1. Propósito

Saber en qué Obra trabaja cada persona cada día. Una asignación dice desde y hasta cuándo una persona está en el padrón de una Obra (o de la Oficina); el padrón de un día es la base de la captura, de la nómina por Proyecto y de los costos. RH reasigna, anula una asignación hecha por error y ve a quién le falta Obra. Este spec también crea la "Bandeja de personal" de RH: la pantalla con pestañas donde los specs siguientes agregan Pendientes, Conflictos, Salidas de Obra, Descansos, Vacaciones, HE fuera de plazo y Altas en obra.

**Flujo de interacción**

1. RH abre Recursos Humanos → Bandeja de personal. Pestañas de este spec: "Sin asignación" e "Historial".
2. "Sin asignación": activos sin Obra ni Oficina; acción "Asignar…" (Obra y fecha).
3. "Historial": todas las asignaciones con búsqueda por persona, Obra, cuadrilla y estatus; por fila "Reasignar…" (Obra destino y fecha) y "Anular…" (motivo; avisa cuántos días capturados se anulan).
4. Desde el perfil del trabajador: "Agregar a Oficina" / "Quitar de Oficina".
5. La persona aparece en el padrón de la Obra desde la fecha de inicio.

## 2. Modelos

### WorkerAssignment — tabla `worker_assignments`

auditable: sí · soft_deletes: no

| Columna | Tipo | Null | Notas |
|---|---|---|---|
| `worker_id` | foreignId | no | cascadeOnDelete no: restrictOnDelete. |
| `project_work_id` | foreignId | no | Obra (o la Oficina, HR-017). |
| `worker_group_id` | foreignId | sí | Cuadrilla de la persona al asignarla; solo historial. |
| `start_date` | date | no | Primer día en el padrón. |
| `end_date` | date | sí | Último día. Null = vigente. |
| `status` | string | no | active \| closed \| voided. Default active. closed cuando tiene end_date; voided al anularla. |
| `is_provisional` | boolean | no | Default false. True en la asignación que crea un Alta en obra hasta que RH activa a la persona (HR-030). |
| `source` | string | no | request \| reassignment \| retroactive \| field_registration \| office. De dónde salió. |
| `replaced_assignment_id` | foreignId | sí | La asignación que cerró al crearse (se restaura si esta se anula). FK a worker_assignments. |
| `closed_reason` | string | sí | Ej. "Reasignación de RH", "Baja (Renuncia voluntaria)", "Salida de Obra SL-12". |
| `approved_by_user_id` | foreignId | sí | Quién la creó o aprobó. |
| `approved_at` | timestamp | sí |  |
| `voided_by_user_id` | foreignId | sí |  |
| `voided_at` | timestamp | sí |  |
| `void_reason` | text | sí |  |

Relaciones:
- `belongsTo` → Worker (`worker_id`)
- `belongsTo` → ProjectWork (`project_work_id`)
- `belongsTo` → WorkerGroup (`worker_group_id`)
- `belongsTo` → User (`approved_by_user_id`)

## 3. Rutas

- **Prefijo:** `/human_resources/worker-assignments`
- **Nombres de ruta:** `human_resources.worker-assignments.*`
- **Middleware:** `auth + permission:hr_assignments.{view|update}`

## 4. Vistas

Carpeta: `resources/views/human_resources/worker-assignments` · layout: `layouts.app`

| Vista | Render | Comportamiento |
|---|---|---|
| `index.blade.php` | Blade | Bandeja de personal: encabezado con el contador de cada pestaña y pestañas como subnavegación (?tab=). Este spec entrega "Sin asignación" (tabla con Asignar…) e "Historial" (tabla con Reasignar… y Anular… por fila, en modales). Las demás pestañas las agregan HR-021, HR-022, HR-026, HR-027, HR-028 y HR-030. |

**Búsqueda / filtros:** Historial: búsqueda por nombre o apodo; filtros Proyecto, Obra, cuadrilla, estatus (vigente, cerrada, anulada) y rango de fechas. Sin asignación: búsqueda y filtro por cargo y cuadrilla

## 5. Estatus y transiciones

| Valor | Etiqueta | Puede pasar a |
|---|---|---|
| `active` | Vigente | closed, voided |
| `closed` | Cerrada | active (solo al anular la que la reemplazó), voided |
| `voided` | Anulada | — |

## 6. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-016 y HR-017. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- Una persona tiene a lo más una asignación vigente (status active, end_date null). Toda creación pasa por un solo servicio `WorkerAssignmentService` que cierra la anterior y crea la nueva en una transacción (prototipo: `reassign`, `newAssignment`, `closePrevious`).
- Padrón de una Obra en una fecha: asignaciones no anuladas con start_date ≤ fecha y (end_date null o ≥ fecha), de personas que no están fusionadas; ordenado por nombre. Lo comparten todos los supervisores de captura de la Obra (prototipo: `roster`).
- Fecha mínima de una asignación nueva: el inicio del periodo de nómina en curso (viernes) y nunca antes del día siguiente al último día ya capturado en otra Obra. Una fecha anterior se rechaza con "La fecha no puede ser anterior al dd/mm (semana activa y días ya capturados en otra Obra)" (prototipo: `minStartDate`).
- Al crear una asignación, la anterior se cierra con end_date = inicio nuevo − 1 día (si eso queda antes de su inicio, end_date = su inicio) y closed_reason; la nueva guarda replaced_assignment_id. Asignar a la misma Obra donde ya está se rechaza: "Ya está asignado a esa Obra".
- Una persona en pre-registro que recibe una asignación de RH o de una solicitud aprobada pasa a activa (prototipo: `activatePre`).
- Anular: la asignación queda como si no hubiera existido. En el mismo paso se anulan sus días capturados y sus horas extra en esa Obra (cuando existan HR-023 y HR-025); si la persona no tiene otra vigente, se restaura la asignación que reemplazó (end_date y closed_reason en null). El modal avisa "También se anulan sus N días capturados" antes de confirmar (prototipo: `voidAssignment`, D6-18).
- Oficina: "Agregar a Oficina" asigna a la Obra de Oficina desde hoy con source office; "Quitar de Oficina" cierra la asignación de Oficina hoy (prototipo: `addOfficeMember`, `removeOfficeMember`).
- `Worker::currentProjectWork()` y el alcance `assigned_workers` de Worker leen la asignación vigente (no la cuadrilla). `workers.project_work_id` se actualiza en cada alta, cierre o anulación como copia de la Obra vigente, para que las vistas y exportaciones actuales sigan igual.
- Lo que un usuario de obra ve de "su gente" = personas con asignación vigente en sus Obras (`assignedProjectWorkIds`).
- El filtro por Obra del listado de Trabajadores (`WorkerController::index`, parámetro `project_work_id`) deja de buscar por la cuadrilla vigente (`worker_groups.project_work_id`) y filtra por la asignación vigente en esa Obra, igual que el alcance. La búsqueda por nombre de cuadrilla no cambia.
- Cada alta, cierre, reasignación y anulación registra NotificationService con antes ("Proyecto / Obra" o "Sin asignación") y después ("Proyecto / Obra desde dd/mm") y el motivo.

## 7. Validaciones

| Campo | Regla |
|---|---|
| `worker_id` | required\|exists:workers,id; status pre_registered o active |
| `project_work_id` | required\|exists:project_works,id |
| `start_date` | required\|date; ≥ fecha mínima (regla de negocio) |
| `void_reason` | required al anular\|string\|max:500 |

## 8. Excepciones a los docs

Estas reglas de este spec **sustituyen** a las de docs/ solo para este cambio:

- Además del módulo nuevo, este spec cambia `WorkerController::index` (filtro por Obra) y `Worker` (`currentProjectWork()` y alcance `assigned_workers`), según las reglas.
- La creación no es con modal "Nuevo": se crea desde "Asignar…" (Sin asignación), "Reasignar…" (Historial), Oficina (perfil) y, en specs posteriores, desde Solicitud de personal y Alta en obra. No hay vistas show ni edit: los datos de una asignación no se editan, se cierra o se anula.
- La ruta resource se limita a index; las acciones son rutas POST propias: `assign`, `reassign`, `void`, `office.add`, `office.remove`.

## 9. Preguntas abiertas

- [x] Backfill: ¿desde qué fecha arrancan las asignaciones de la gente que ya está en obra (inicio del periodo en curso, fecha de alta, otra)? → **No hay backfill: el RH anterior no se usa (decisión del equipo 2026-12-01). Todos los trabajadores arrancan en "Sin asignación" y RH los asigna, como el arranque "Prueba desde ceros" del prototipo (300 trabajadores sin asignar, seed-zero.js).**
- [x] ¿RH ayudante también puede anular asignaciones, o solo RH jefe? (en el prototipo ambos) → **Ambos: en el prototipo los botones "Reasignar…" y "Anular…" del Historial (assignment.js:478) están en la vista de RH (`renderHR`, assignment.js:653), que abren RH jefe y RH ayudante (router.js NAV). HR-016 da `hr_assignments` V E a los dos.**

## 10. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

**Además, fuera de alcance en este spec:**

- Las pestañas de la Bandeja que pertenecen a otros specs.
- Mover cuadrillas completas de Obra (se hace seleccionando la cuadrilla en Solicitud de personal, HR-021).

## 11. Orden de implementación

1. Migraciones (en orden de FKs)
2. Modelos: fillable, casts, relaciones
3. Controller(s) y rutas en routes/web.php
4. Vistas Blade y entrada en el menú de navegación

## 12. Criterios de aceptación

- [ ] `php artisan migrate` corre sin errores; las migraciones se crean en orden de dependencia de FKs.
- [ ] `WorkerAssignment` declara `$fillable`, `$casts` y las relaciones belongsTo(Worker), belongsTo(ProjectWork), belongsTo(WorkerGroup), belongsTo(User).
- [ ] `Route::resource('human_resources.worker-assignments', WorkerAssignmentController::class)` bajo middleware `auth + permission:hr_assignments.{view|update}`; `create()` redirige a `human_resources.worker-assignments.index`.
- [ ] Existe `resources/views/human_resources/worker-assignments/index.blade.php` que extiende `layouts.app`.
- [ ] El módulo tiene su entrada en el menú de navegación (parcial de `resources/views/layouts/`) apuntando a `human_resources.worker-assignments.index`.
- [ ] El index pagina con `paginate(25)`; búsqueda/filtros: Historial: búsqueda por nombre o apodo; filtros Proyecto, Obra, cuadrilla, estatus (vigente, cerrada, anulada) y rango de fechas. Sin asignación: búsqueda y filtro por cargo y cuadrilla.
- [ ] Los errores de validación se muestran en el formulario y el modal de creación se reabre si hay errores.
- [ ] Eliminar pide confirmación previa.
- [ ] store/update/destroy de WorkerAssignment registran NotificationService con `type` = nombre del modelo (también desde componentes Livewire).
- [ ] Los mensajes flash usan las llaves success / error / info.
- [ ] El estatus solo cambia por las transiciones declaradas en la tabla de estatus; una transición no permitida regresa con flash `error`.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-019]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
