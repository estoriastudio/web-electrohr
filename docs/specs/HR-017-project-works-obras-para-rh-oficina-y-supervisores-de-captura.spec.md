---
spec_id: HR-017
type: ext-fields
title: Obras para RH: Oficina y supervisores de captura
module: Obras
module_key: project_works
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

# HR-017 · Obras — Obras para RH: Oficina y supervisores de captura

**Módulo:** Obras (`project_works`) · **Tipo:** C1 · Cambio de campos

> ✓ Estado: **Implementado** (2026-12-01). Este spec describe código que ya existe: no lo vuelvas a implementar. Los cambios nuevos van en un spec de extensión (C1–C4).

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`

## 1. Propósito

Que RH sepa qué Obras capturan asistencia y quién las captura. En el prototipo una Obra puede tener varios Supervisores que comparten el mismo padrón (Proyecto Microsoft tiene cuatro) y existe una unidad especial, Oficina, para el personal que no está en obra (almacenistas, veladores). Hoy una Obra tiene un solo `supervisor_user_id` y un `resident_user_id`, y no hay Oficina.

**Flujo de interacción**

1. Contratos (o admin) edita una Obra y marca a uno o varios usuarios como "Supervisores de captura".
2. Esos usuarios ven la Obra en Asistencias, Solicitud de personal y Mis trabajadores.
3. La migración crea el Proyecto "Oficina" con la Obra "Oficina central" (is_office). La Oficina queda fuera de los listados de Obras de RH para captura por Obra; la capturan RH jefe y RH ayudante.

## 2. Módulo afectado

- **Módulo:** Obras
- **Controllers:** `ProjectWorkController`
- **Modelos:** `ProjectWork` (`project_works`)
- **Usa Livewire:** no

**Comportamiento actual**

project_works tiene `supervisor_user_id` y `resident_user_id` (un usuario cada uno). `User::assignedProjectWorkIds()` da las obras donde el usuario es supervisor o residente, más las de los proyectos que gerencia.

**Archivos que se tocan**

- database/migrations/xxxx_add_is_office_and_capture_supervisors_to_project_works.php
- app/Models/ProjectWork.php
- app/Models/User.php (assignedProjectWorkIds)
- app/Http/Controllers/ProjectWorkController.php
- resources/views/projects/ (formulario y detalle de Obra)

**Debe permanecer igual**

- `supervisor_user_id` y `resident_user_id` siguen existiendo y se ven igual en Proyectos y Mis Proyectos.
- El alcance `assigned_works` de los demás módulos (Almacén, Compras, Obra) da las mismas obras que hoy, más las del pivote.

**Riesgos**

- `assignedProjectWorkIds()` lo usan varios módulos: agregar el pivote amplía lo que ven esos usuarios en Almacén y Compras si se les agrega como supervisores de captura.

## 3. Cambios de campos

Tabla: `project_works`

| Acción | Columna | Tipo | Null | Ocultar en | Notas |
|---|---|---|---|---|---|
| Agregar | `is_office` | boolean | no | — | Default false. Solo la Obra "Oficina central" que crea la migración lo tiene en true; no se muestra ni se edita en el formulario de Obra. |

## 4. Registros existentes

- **Estrategia:** relleno dentro de la migración
- **Regla de backfill:** Crear la tabla pivote `project_work_supervisors` y llenarla con `supervisor_user_id` y `resident_user_id` de cada Obra (sin duplicar). `is_office` queda en false para todas. Crear, si no existe, el Proyecto "Oficina" (client_name "Interno", status active, sin gerente) con la Obra "Oficina central" (is_office true, status active). Idempotente.

## 5. Impacto

- [x] Validación store/update
- [x] Formularios crear/editar
- [ ] Columnas del listado
- [ ] Filtros del listado
- [x] Vista de detalle
- [ ] Plantilla de importación/exportación

## 6. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- Pivote sin columnas extra `project_work_supervisors` (`project_work_id`, `user_id`, únicos juntos): `ProjectWork::captureSupervisors()` es `belongsToMany(User::class, 'project_work_supervisors')` y `User::captureProjectWorks()` la inversa.
- Borrado: las dos llaves del pivote son `foreignId(...)->constrained()->cascadeOnDelete()`. Borrar una Obra (`ProjectWorkController::destroy`) o un usuario (`UserController`, borrado definitivo) quita solo sus filas del pivote y no bloquea el borrado; no toca otras Obras, usuarios ni las columnas `supervisor_user_id` y `resident_user_id`. (Sin respaldo en el prototipo, que no borra Obras ni usuarios: es la regla de integridad para que los borrados actuales sigan funcionando.)
- Supervisores de captura (campo "Supervisores de captura" del formulario de Obra, selección múltiple): solo usuarios con rol Gerente de Proyecto o Supervisor (`User::projectStaff()`, igual que `ensureEngineerResponsibles` para supervisor y residente; en el prototipo los supervisores de cada Obra son usuarios con perfil Supervisor, seed-zero.js SITES y USERS); otro usuario se rechaza con "Selecciona usuarios con rol Gerente de Proyecto o Supervisor.". Lo mantiene quien edita Obras (`projects.update`: Contratos, Dirección, admin).
- Sincronía con supervisor y residente: el formulario de Obra muestra la selección múltiple con el pivote actual, y al guardar el pivote queda = usuarios seleccionados ∪ {`supervisor_user_id`, `resident_user_id`} (los que estén llenos). Si se cambia el supervisor o el residente, el nuevo entra solo al pivote; el anterior sale si no está marcado en la selección. El pivote es la única fuente de quién captura; las dos columnas siguen siendo los responsables que se muestran en Proyectos.
- Los supervisores de captura de una Obra comparten el mismo padrón: cualquiera de ellos captura, libera y solicita para esa Obra (prototipo: `sitesOfUser`, `roster`).
- El Gerente del Proyecto (`projects.manager_user_id`) ve todas las Obras de sus proyectos sin estar en el pivote (prototipo: `sitesOfUser` para MANAGER).
- `User::assignedProjectWorkIds()` suma las obras del pivote a las que ya regresa.
- La Oficina (is_office = true) no usa el pivote: la capturan RH jefe y RH ayudante por su alcance completo de `hr_attendances` (HR-016). En el prototipo la Oficina es "personal de oficina, capturado por RH" (attendance.js:42) y se captura y libera desde la Captura general de RH con el botón "Liberar Oficina central" (attendance.js:556-631), que tienen RH jefe y RH ayudante; así así ningún usuario de RH gana alcance `assigned_works` en otros módulos. No se le capturan horas extra ni incentivo (siempre N/A) y su descanso semanal incluye el sábado (prototipo seed-demo6: `s.office && wd === 6`).
- El Proyecto "Oficina" y su Obra aparecen en el módulo de Proyectos como cualquier otro; solo las pantallas de RH los tratan aparte (prototipo: `workProjects()` y `workSites()` excluyen la Oficina; la nómina y los costos sí la incluyen).

## 7. Validaciones

| Campo | Regla |
|---|---|
| `capture_supervisor_ids` | nullable\|array; cada uno exists:users,id y con rol Gerente de Proyecto o Supervisor |

## 8. Excepciones a los docs

Estas reglas de este spec **sustituyen** a las de docs/ solo para este cambio:

- Además de la columna, la migración crea la tabla pivote `project_work_supervisors` (sin modelo propio, solo `belongsToMany`) e inserta el Proyecto y la Obra de Oficina.
- Este spec también modifica `app/Models/User.php`: agrega la relación `captureProjectWorks()` y amplía `assignedProjectWorkIds()` para sumar las Obras del pivote. No cambia la tabla `users` ni ningún otro método de `User`.

## 9. Preguntas abiertas

- [x] ¿El residente de obra (`resident_user_id`) también captura asistencia, o solo el supervisor? (el backfill hoy los incluye a los dos) → **Sí, los dos. Sin respaldo en el prototipo: no tiene residentes (cada Obra solo tiene `supervisorIds`, seed-zero.js SITES). Se incluye al residente porque hoy ya tiene la Obra a su cargo (`assigned_works`) y en el prototipo todos los supervisores de una Obra comparten el padrón (`roster`).**
- [x] ¿La Oficina se registra como una Obra dentro de un Proyecto "Oficina", o RH prefiere que no aparezca en el módulo de Proyectos? → **Proyecto "Oficina" con la Obra "Oficina central", creados por la migración. En el prototipo la Oficina es un Proyecto más (`OFICINA`, office: true) que RH excluye de las Obras de captura pero que sí entra en nómina y costos.**
- [x] ¿Quién mantiene los supervisores de captura: Contratos (como hoy las Obras) o RH? → **Quien edita Obras (Contratos, Dirección, admin). En el prototipo Proyectos, Obras y supervisores son catálogo maestro que RH solo lee.**

## 10. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

## 11. Orden de implementación

1. Migración nueva
2. Modelo: fillable y casts
3. Validación en store/update
4. Vistas afectadas

## 12. Criterios de aceptación

- [ ] Se agrega una migración nueva sobre `project_works`; no se edita ninguna migración existente.
- [ ] La migración rellena los registros existentes de forma idempotente.
- [ ] Backfill: Crear la tabla pivote `project_work_supervisors` y llenarla con `supervisor_user_id` y `resident_user_id` de cada Obra (sin duplicar). `is_office` queda en false para todas. Crear, si no existe, el Proyecto "Oficina" (client_name "Interno", status active, sin gerente) con la Obra "Oficina central" (is_office true, status active). Idempotente.
- [ ] El modelo actualiza `$fillable` y `$casts` con las columnas nuevas.
- [ ] store/update validan las columnas nuevas (nullable declarado explícitamente).
- [ ] Los formularios de crear y editar incluyen los campos nuevos.
- [ ] El detalle muestra los campos nuevos.
- [ ] Permanece igual: `supervisor_user_id` y `resident_user_id` siguen existiendo y se ven igual en Proyectos y Mis Proyectos.
- [ ] Permanece igual: El alcance `assigned_works` de los demás módulos (Almacén, Compras, Obra) da las mismas obras que hoy, más las del pivote.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-017]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
