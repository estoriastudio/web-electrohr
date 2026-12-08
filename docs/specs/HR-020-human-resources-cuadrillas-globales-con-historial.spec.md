---
spec_id: HR-020
type: ext-fields
title: Cuadrillas globales con historial
module: Recursos Humanos
module_key: human_resources
status: implementado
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

# HR-020 · Recursos Humanos — Cuadrillas globales con historial

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** C1 · Cambio de campos

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`

## 1. Propósito

Que la cuadrilla sea el grupo de gente que suele moverse junto, sin estar amarrada a una Obra. En el prototipo la Obra de cada persona la da su asignación (HR-019) y la cuadrilla solo sirve para filtrar, seleccionar en bloque y como historial. Hoy cada cuadrilla pertenece a una Obra y "Reubicar" mueve la cuadrilla completa.

## 2. Módulo afectado

- **Módulo:** Recursos Humanos
- **Controllers:** `WorkerController`, `WorkerFileController`, `WorkerDc3Controller`, `WorkerTerminationController`, `WorkerGroupController`, `WorkerAttendanceController`, `IncentiveController`, `WorkerVacationController`, `PositionCategoryController`, `PayrollPeriodController`, `PayrollLineController`, `PayrollCostReportController`, `PayrollFieldReportController`, `PieceworkWeeklyEntryController`
- **Modelos:** `Worker` (`workers`), `WorkerFile` (`worker_files`), `WorkerDc3` (`worker_dc3s`), `WorkerTermination` (`worker_terminations`), `WorkerGroup` (`worker_groups`), `WorkerAttendance` (`worker_attendances`), `Incentive` (`incentives`), `WorkerVacation` (`worker_vacations`), `PositionCategory` (`position_categories`), `PayrollPeriod` (`payroll_periods`), `PayrollLine` (`payroll_lines`), `PieceworkWeeklyEntry` (`piecework_weekly_entries`), `PayrollLineExtraPayment` (`payroll_line_extra_payments`), `PieceworkDailyAmount` (`piecework_daily_amounts`)
- **Usa Livewire:** no

**Comportamiento actual**

`worker_groups.project_work_id` es obligatorio (restrictOnDelete). La membresía vive en `worker_group_members` con `joined_at` y `left_at`. Desde HR-019, `Worker::currentProjectWork()` y el alcance `assigned_workers` leen la asignación vigente; `WorkerGroup` y `WorkerAttendance` todavía filtran su alcance por `worker_groups.project_work_id`. "Reubicar cuadrilla" ya no existe (HR-049). El Gerente crea y edita cuadrillas solo en sus obras.

**Archivos que se tocan**

- database/migrations/xxxx_make_project_work_nullable_on_worker_groups.php
- app/Models/WorkerGroup.php
- app/Models/WorkerAttendance.php (alcance)
- database/data/access_matrix.php (celda GER de hr_worker_groups)
- app/Models/Worker.php (currentProjectWork)
- app/Http/Controllers/WorkerGroupController.php
- app/Services/WorkerGroupMembershipService.php
- resources/views/human_resources/worker-groups/

**Debe permanecer igual**

- El historial de `worker_group_members` (joined_at, left_at) y la cuadrilla guardada en cada asistencia.
- Agregar y quitar integrantes desde el detalle de la cuadrilla.

**Riesgos**

- `Worker::currentProjectWork()` lo usan vistas y filtros de RH: al dejar de depender de la cuadrilla, debe leer la asignación vigente (HR-019). Se implementa después de HR-019: el método y el alcance `assigned_workers` ya leen la asignación vigente.
- Un Gerente que hoy edita cuadrillas pierde ese botón: avisar a los gerentes al liberar.

## 3. Cambios de campos

Tabla: `worker_groups`

| Acción | Columna | Tipo | Null | Ocultar en | Notas |
|---|---|---|---|---|---|
| Modificar | `project_work_id` | foreignId | sí | — | Pasa a nullable (nullOnDelete). Las cuadrillas existentes conservan el valor como dato histórico; las nuevas se crean sin Obra. |
| Ocultar | `project_work_id` | — | — | Todas las vistas | Deja de mostrarse y de pedirse en el formulario, el listado y los filtros de cuadrillas. |

## 4. Registros existentes

- **Estrategia:** columnas nullable, sin rellenar

## 5. Impacto

- [x] Validación store/update
- [x] Formularios crear/editar
- [x] Columnas del listado
- [x] Filtros del listado
- [x] Vista de detalle
- [ ] Plantilla de importación/exportación

## 6. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-016, HR-019, HR-023 y HR-024. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- Orden: se implementa después de HR-023 y HR-024, porque los alcances nuevos usan la Obra que HR-023 guarda en cada asistencia y la captura por Obra de HR-024.
- Alcances: `WorkerGroup::applyAccessScope('assigned_works')` deja de filtrar por `worker_groups.project_work_id` y regresa las cuadrillas con al menos un integrante vigente (left_at null) cuya asignación vigente (HR-019) está en las Obras del usuario. `WorkerAttendance::applyAccessScope('assigned_works')` filtra por `worker_attendances.project_work_id` (HR-023) en lugar de la Obra de la cuadrilla.
- La captura por cuadrilla y "Reubicar cuadrilla" ya no existen: los retiró HR-049.
- Una persona pertenece a lo más a una cuadrilla activa (`left_at` null). Agregarla a otra cierra la anterior con `left_at` = hoy (prototipo: crewId con historial).
- Existe la cuadrilla especial "OPERADORES" para los operadores de maquinaria; en Solicitud de personal se filtra por ella para pedir solo los operadores necesarios (prototipo ZERO_STEPS 1).
- Mover gente de Obra se hace con Reasignar o Solicitud de personal (HR-019, HR-021), persona por persona o seleccionando la cuadrilla ("Reubicar cuadrilla" lo retiró HR-049).
- Las cuadrillas las crea y edita RH (RH jefe y RH ayudante). Gerente y Supervisor solo las consultan y las usan como filtro y selección en bloque: la celda GER de `hr_worker_groups` pasa de V C E a V. Decisión del equipo del 2026-12-01: el prototipo no lo resuelve, porque ahí las cuadrillas son catálogo del ERP y solo se usan para filtrar y seleccionar en bloque (store.js: "crews are global groups"; ninguna vista las crea ni edita). Es la excepción que HR-016 anota a "ningún rol pierde un permiso".
- Sin migración de datos: el RH anterior no se usa (decisión del equipo 2026-12-01). Si al publicar hay cuadrillas activas con el mismo nombre, RH las renombra a mano; la validación de nombre único aplica al crear o editar.
- El nombre de la cuadrilla es único entre cuadrillas activas.

## 7. Validaciones

| Campo | Regla |
|---|---|
| `name` | required\|string\|max:255\|unique:worker_groups,name (entre activas) |

## 8. Excepciones a los docs

_Ninguna. Aplican todos los docs listados en la sección 0._

## 9. Preguntas abiertas

- [x] Las cuadrillas actuales de distintas Obras pueden repetir nombre. ¿Se renombran a mano antes de la migración o se agrega la Obra al nombre ("Los Lobos · LT Champayán")? → **No aplica: el RH anterior no se usa (decisión del equipo 2026-12-01), así que no se migra. Las que choquen las renombra RH a mano; en el prototipo los nombres ya son únicos (seed-zero.js CREWS).**
- [x] ¿El Gerente conserva crear y editar cuadrillas (hoy lo tiene en sus obras) o queda solo para RH? → **Queda solo para RH jefe y RH ayudante; el Gerente y el Supervisor consultan. Decisión del equipo (2026-12-01): el prototipo no lo cubre, porque ahí las cuadrillas son catálogo del ERP y nadie las administra en el módulo.**

## 10. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

**Además, fuera de alcance en este spec:**

- Asignar personas a Obras (HR-019).

## 11. Orden de implementación

1. Migración nueva
2. Modelo: fillable y casts
3. Validación en store/update
4. Vistas afectadas

## 12. Criterios de aceptación

- [ ] Se agrega una migración nueva sobre `worker_groups`; no se edita ninguna migración existente.
- [ ] La migración modifica `project_work_id` con `->change()` y su `down()` regresa la definición anterior.
- [ ] `project_work_id` deja de mostrarse en todas las vistas; la columna y sus datos se conservan.
- [ ] Las columnas nuevas son nullable; los registros existentes quedan en NULL sin error.
- [ ] El modelo actualiza `$fillable` y `$casts` con las columnas nuevas.
- [ ] store/update validan las columnas nuevas (nullable declarado explícitamente).
- [ ] Los formularios de crear y editar incluyen los campos nuevos.
- [ ] El listado muestra las columnas nuevas.
- [ ] El listado permite filtrar por los campos nuevos.
- [ ] El detalle muestra los campos nuevos.
- [ ] Permanece igual: El historial de `worker_group_members` (joined_at, left_at) y la cuadrilla guardada en cada asistencia.
- [ ] Permanece igual: Agregar y quitar integrantes desde el detalle de la cuadrilla.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-020]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
