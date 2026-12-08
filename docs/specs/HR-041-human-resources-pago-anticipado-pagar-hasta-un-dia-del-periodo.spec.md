---
spec_id: HR-041
type: ext-fields
title: Pago anticipado: pagar hasta un día del periodo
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

# HR-041 · Recursos Humanos — Pago anticipado: pagar hasta un día del periodo

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** C1 · Cambio de campos

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`

## 1. Propósito

Que en semanas con festivos o Semana Santa RH jefe pueda pagar antes: "pagar hasta el martes". Los días posteriores se pagan con la semana siguiente, el incentivo se pide el último día pagado y el periodo se revisa desde el día siguiente a las 10:00.

## 2. Módulo afectado

- **Módulo:** Recursos Humanos
- **Controllers:** `AttendanceDayReleaseController`, `WorkerOvertimeController`, `LateOvertimeRequestController`, `RestRequestController`, `PayrollSettingController`, `WorkerAssignmentController`, `AttendanceCorrectionController`, `WorkerReleaseRequestController`, `StaffRequestController`, `WorkerController`, `WorkerFileController`, `WorkerDc3Controller`, `WorkerTerminationController`, `WorkerGroupController`, `WorkerVacationController`, `PositionCategoryController`, `PayrollPeriodController`
- **Modelos:** `AttendanceDayRelease` (`attendance_day_releases`), `WorkerOvertime` (`worker_overtimes`), `LateOvertimeRequest` (`late_overtime_requests`), `RestRequest` (`rest_requests`), `PayrollSetting` (`payroll_settings`), `WorkerAssignment` (`worker_assignments`), `AttendanceCorrection` (`attendance_corrections`), `WorkerReleaseRequest` (`worker_release_requests`), `StaffRequest` (`staff_requests`), `Worker` (`workers`), `WorkerFile` (`worker_files`), `WorkerDc3` (`worker_dc3s`), `WorkerTermination` (`worker_terminations`), `WorkerGroup` (`worker_groups`), `WorkerVacation` (`worker_vacations`), `PositionCategory` (`position_categories`), `PayrollPeriod` (`payroll_periods`), `StaffRequestLine` (`staff_request_lines`), `AttendanceUnlock` (`attendance_unlocks`), `WorkerSupport` (`worker_supports`), `AttendanceBulkCapture` (`attendance_bulk_captures`), `OvertimeDayRelease` (`overtime_day_releases`), `Incentive` (`incentives`)
- **Usa Livewire:** no

**Comportamiento actual**

payroll_periods tiene start_date (viernes), end_date y cutoff_date (= end_date al crear), status y authorized_*. cutoff_date no cambia nada del cálculo.

**Archivos que se tocan**

- database/migrations/xxxx_add_early_cutoff_to_payroll_periods.php
- app/Models/PayrollPeriod.php
- app/Services/PayrollProjectCalculator.php (de HR-039)
- resources/views/human_resources/payroll-projects/hr.blade.php (botón y modal)

**Debe permanecer igual**

- cutoff_date sigue igual (no se usa para el pago anticipado).

**Riesgos**

- _(ninguno)_

## 3. Cambios de campos

Tabla: `payroll_periods`

| Acción | Columna | Tipo | Null | Ocultar en | Notas |
|---|---|---|---|---|---|
| Agregar | `early_cutoff_date` | date | sí | — | Último día pagado en esta nómina. Null = periodo completo. |
| Agregar | `early_cutoff_reason` | text | sí | — |  |
| Agregar | `early_cutoff_set_by_user_id` | foreignId | sí | — |  |
| Agregar | `early_cutoff_set_at` | timestamp | sí | — |  |

## 4. Registros existentes

- **Estrategia:** columnas nullable, sin rellenar

## 5. Impacto

- [x] Validación store/update
- [x] Formularios crear/editar
- [x] Columnas del listado
- [ ] Filtros del listado
- [x] Vista de detalle
- [ ] Plantilla de importación/exportación

## 6. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-024, HR-039 y HR-040. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- "Pago anticipado…" (RH jefe, Nómina de RH jefe): fecha "pagar hasta" dentro del periodo y motivo. Una fecha igual al jueves vuelve al periodo completo (prototipo: `setPayCutoff`, D6-30).
- No se puede si el periodo ya está autorizado ("El periodo ya está autorizado.") ni si algún Proyecto ya se revisó ("Algún Proyecto ya se revisó; regrésalo al Revisor antes de cambiar la fecha de pago.").
- Días que paga un periodo = los días de su semana hasta el corte + los días que la semana anterior dejó después de su corte (prototipo: `payDates`, `carriedDates`). En las pantallas, los días después del corte dicen "se paga la semana siguiente" y los traídos de la semana anterior "sem. ant.".
- El incentivo de esa semana se pide el último día pagado (HR-024) y el periodo se puede revisar desde el día siguiente al corte a la hora límite de HE (HR-039).
- Un cambio a un día ya pagado se ajusta en el periodo que lo pagó (HR-042).
- La autorización (HR-043) muestra el aviso "Pago anticipado: hasta el dd/mm ({motivo})".

## 7. Validaciones

| Campo | Regla |
|---|---|
| `early_cutoff_date` | nullable\|date\|between:start_date,end_date |
| `early_cutoff_reason` | required con fecha\|string\|max:500 |

## 8. Excepciones a los docs

_Ninguna. Aplican todos los docs listados en la sección 0._

## 9. Preguntas abiertas

_Ninguna._

## 10. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

## 11. Orden de implementación

1. Migración nueva
2. Modelo: fillable y casts
3. Validación en store/update
4. Vistas afectadas

## 12. Criterios de aceptación

- [ ] Se agrega una migración nueva sobre `payroll_periods`; no se edita ninguna migración existente.
- [ ] Las columnas nuevas son nullable; los registros existentes quedan en NULL sin error.
- [ ] El modelo actualiza `$fillable` y `$casts` con las columnas nuevas.
- [ ] store/update validan las columnas nuevas (nullable declarado explícitamente).
- [ ] Los formularios de crear y editar incluyen los campos nuevos.
- [ ] El listado muestra las columnas nuevas.
- [ ] El detalle muestra los campos nuevos.
- [ ] Permanece igual: cutoff_date sigue igual (no se usa para el pago anticipado).
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-041]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
