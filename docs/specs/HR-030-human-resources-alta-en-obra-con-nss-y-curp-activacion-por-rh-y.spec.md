---
spec_id: HR-030
type: ext-fields
title: Alta en obra con NSS y CURP, activación por RH y fusión de duplicados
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

# HR-030 · Recursos Humanos — Alta en obra con NSS y CURP, activación por RH y fusión de duplicados

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** C1 · Cambio de campos

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`

## 1. Propósito

Que el Supervisor dé de alta en su Obra a una persona nueva el mismo día que llega, con NSS y CURP obligatorios, y que RH complete su carga formal en 7 días. Mientras tanto la persona queda en pre-registro con una asignación provisional y se captura normal. Un NSS o CURP ya registrado se bloquea (se pide en Solicitud de personal) y, si aun así aparece un duplicado, RH fusiona los registros.

## 2. Módulo afectado

- **Módulo:** Recursos Humanos
- **Controllers:** `WorkerController`, `WorkerFileController`, `WorkerDc3Controller`, `WorkerTerminationController`, `WorkerGroupController`, `WorkerAttendanceController`, `IncentiveController`, `WorkerVacationController`, `PositionCategoryController`, `PayrollPeriodController`, `PayrollLineController`, `PayrollCostReportController`, `PayrollFieldReportController`, `PieceworkWeeklyEntryController`
- **Modelos:** `Worker` (`workers`), `WorkerFile` (`worker_files`), `WorkerDc3` (`worker_dc3s`), `WorkerTermination` (`worker_terminations`), `WorkerGroup` (`worker_groups`), `WorkerAttendance` (`worker_attendances`), `Incentive` (`incentives`), `WorkerVacation` (`worker_vacations`), `PositionCategory` (`position_categories`), `PayrollPeriod` (`payroll_periods`), `PayrollLine` (`payroll_lines`), `PieceworkWeeklyEntry` (`piecework_weekly_entries`), `PayrollLineExtraPayment` (`payroll_line_extra_payments`), `PieceworkDailyAmount` (`piecework_daily_amounts`)
- **Usa Livewire:** no

**Comportamiento actual**

Los trabajadores los crea RH (`workers.create`, `import-payroll`). `status`: pre_registered (expediente incompleto), active, terminated. NSS es único en la tabla. "Activar" pasa de pre-registro a activo. No hay alta desde obra, ni sueldo acordado, ni fusión.

**Archivos que se tocan**

- database/migrations/xxxx_add_field_registration_to_workers.php
- app/Models/Worker.php
- app/Http/Controllers/WorkerController.php (o un FieldRegistrationController nuevo para el alta en obra)
- app/Services/WorkerMergeService.php (nuevo)
- resources/views/human_resources/workers/
- resources/views/human_resources/worker-assignments/ (pestaña Altas en obra)
- resources/views/human_resources/daily-attendance/ (botón y modal Alta en obra)

**Debe permanecer igual**

- Alta, edición e importación de trabajadores por RH como hoy.
- NSS único en la tabla.
- Activar desde el perfil cuando el expediente está completo.

**Riesgos**

- Fusionar mueve registros de muchas tablas: se hace en una transacción y se prueba con un duplicado que tenga captura, HE, vacaciones y préstamo.

## 3. Cambios de campos

Tabla: `workers`

| Acción | Columna | Tipo | Null | Ocultar en | Notas |
|---|---|---|---|---|---|
| Agregar | `field_registered_by_user_id` | foreignId | sí | — | Supervisor o Gerente que dio el alta en obra. |
| Agregar | `field_registered_at` | timestamp | sí | — | Inicio del plazo de 7 días para completar. |
| Agregar | `field_project_work_id` | foreignId | sí | — | Obra del alta. |
| Agregar | `field_start_date` | date | sí | — | Primer día trabajado. |
| Agregar | `agreed_weekly_salary` | decimal(10,2) | sí | — | Sueldo acordado en obra; RH pone el oficial al activar (weekly_salary). |
| Agregar | `file_incomplete` | boolean | no | — | Default false. Activo con expediente incompleto ("Dar de alta sin expediente completo"). |
| Agregar | `merged_into_worker_id` | foreignId | sí | — | Registro existente al que se fusionó este duplicado. |
| Modificar | `status` | string | no | — | Agrega el valor merged (fusionado). Los fusionados no aparecen en listados, padrones ni nómina. |

## 4. Registros existentes

- **Estrategia:** valor default

## 5. Impacto

- [x] Validación store/update
- [x] Formularios crear/editar
- [x] Columnas del listado
- [x] Filtros del listado
- [x] Vista de detalle
- [ ] Plantilla de importación/exportación

## 6. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-016, HR-019, HR-024 y HR-029. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- Alta en obra (Supervisor o Gerente, botón "Alta en obra…" en Asistencias): nombre, apellidos, apodo, cargo, cuadrilla (opcional), Obra (de las suyas), fecha en que empezó, sueldo acordado, NSS y CURP. Todos obligatorios salvo la cuadrilla, y la fecha va del inicio del periodo en curso a hoy: "La fecha de inicio debe estar dentro de la semana activa." (prototipo: diálogo de alta, attendance.js:734-767; `createAlta`, D6-06).
- Validación del alta (prototipo: `altaProblem`): "El NSS es obligatorio."; "El NSS debe tener 11 dígitos." (se ignoran guiones y espacios); "La CURP es obligatoria."; "La CURP debe tener 18 letras y números."; si un trabajador no fusionado ya tiene ese NSS o CURP: "Ya existe {nombre} ({NSS}) con ese NSS o CURP: solicítalo en Solicitud de personal."
- Con datos válidos se crea el trabajador en pre_registered con field_*, agreed_weekly_salary y weekly_salary = acordado, y una asignación provisional (is_provisional, source field_registration, HR-019) en esa Obra desde la fecha de inicio. Si la fecha de inicio es anterior a hoy, se crea sola una corrección retroactiva (HR-029) de Asistencia por los días hasta ayer.
- Plazo: 7 días desde field_registered_at. Bandeja de personal → pestaña "Altas en obra": persona, Obra, quién, días restantes (en rojo si venció). Acciones "Completar y activar…" y "Rechazar alta…" (prototipo: `altaDaysLeft`, `pendingAltas`).
- Completar y activar (RH, prototipo: `completeAlta`, D6-16): NSS y CURP ya vienen del alta y son obligatorios. Quien tiene `hr_amounts.view` (RH jefe) también captura la cuenta (`employee_code`, "No. de cuenta bancaria") y el sueldo oficial; RH ayudante activa sin esos campos y el diálogo dice "La forma de pago y el sueldo los revisa RH jefe." (prototipo: `completeAltaDialog`, assignment.js:603-621). Si el NSS pertenece a otro trabajador, ofrece fusionar en lugar de guardar. Al activar: status active, la asignación deja de ser provisional y, si la activa RH jefe y la persona no tiene cuenta, se abre "Forma de pago" (HR-036, cuando exista) para elegir efectivo u otra persona.
- Rechazar alta: con motivo anula sus asignaciones (y sus días, HR-019), status terminated sin registro de baja (el prototipo la deja INACTIVE, que muestra como "Baja", assignment.js STATUS_LABEL) y rechaza sus correcciones pendientes; o "Es duplicado de…" fusiona (prototipo: `rejectAlta`).
- Fusionar (prototipo: `mergeWorkers`): mueve al registro existente asistencias, horas extra, incentivos, apoyos, correcciones, descansos, salidas, HE fuera de plazo, vacaciones y, cuando existan, préstamos, ajustes, descuentos fijos, caja de ahorro, deducciones de nómina y forma de pago (si el existente no tiene); anula las asignaciones del duplicado; status merged y merged_into_worker_id. Un solo registro de NotificationService "Fusión de duplicado".
- "Dar de alta sin expediente completo" (RH, en el perfil de alguien en pre-registro): pasa a active con file_incomplete = true y la etiqueta "Expediente incompleto" (prototipo: `activateWithoutFile`, D6-23).
- Avisos: al Supervisor, con 2 días o menos: "Alta en obra de {nombre}: quedan N día(s) para completar sus datos." / "venció hace N día(s)"; a RH: "N alta(s) en obra con más de 7 días sin completar."

## 7. Validaciones

| Campo | Regla |
|---|---|
| `nss` | required\|11 dígitos\|único entre no fusionados |
| `curp` | required\|regex:/^[A-Z0-9]{18}$/\|único entre no fusionados |
| `agreed_weekly_salary` | required\|numeric\|min:0 |
| `field_start_date` | required\|date\|after_or_equal:inicio del periodo en curso\|before_or_equal:today |
| `first_name, last_name, nickname, position_category_id` | required (alta en obra) |
| `field_project_work_id` | required; Obra del usuario |

## 8. Excepciones a los docs

_Ninguna. Aplican todos los docs listados en la sección 0._

## 9. Preguntas abiertas

- [x] Un pre-registro de hoy (expediente incompleto) y un alta en obra comparten el estatus pre_registered. ¿Está bien, o el alta en obra necesita su propio estatus? → **Comparten el estatus. En el prototipo el alta en obra queda en PRE, el mismo de los demás pre-registros, y se distingue por su origen (`origin.type = ALTA`, `pendingAltas`); aquí se distingue por `field_registered_at`.**
- [x] Si el sueldo oficial es distinto al acordado, ¿los días ya pagados con el acordado se ajustan en el siguiente periodo (prototipo) o se respetan? → **Se ajustan: en el prototipo `completeAlta` reemplaza el historial de sueldo desde la fecha de inicio y llama a `autoAdjust` con todos sus días capturados (rules.js:620-631). El ajuste lo genera HR-042.**

## 10. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

**Además, fuera de alcance en este spec:**

- Captura del expediente y documentos (ya existe en WorkerFile).

## 11. Orden de implementación

1. Migración nueva
2. Modelo: fillable y casts
3. Validación en store/update
4. Vistas afectadas

## 12. Criterios de aceptación

- [ ] Se agrega una migración nueva sobre `workers`; no se edita ninguna migración existente.
- [ ] La migración modifica `status` con `->change()` y su `down()` regresa la definición anterior.
- [ ] Las columnas nuevas tienen default; los registros existentes toman ese valor.
- [ ] El modelo actualiza `$fillable` y `$casts` con las columnas nuevas.
- [ ] store/update validan las columnas nuevas (nullable declarado explícitamente).
- [ ] Los formularios de crear y editar incluyen los campos nuevos.
- [ ] El listado muestra las columnas nuevas.
- [ ] El listado permite filtrar por los campos nuevos.
- [ ] El detalle muestra los campos nuevos.
- [ ] Permanece igual: Alta, edición e importación de trabajadores por RH como hoy.
- [ ] Permanece igual: NSS único en la tabla.
- [ ] Permanece igual: Activar desde el perfil cuando el expediente está completo.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-030]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
