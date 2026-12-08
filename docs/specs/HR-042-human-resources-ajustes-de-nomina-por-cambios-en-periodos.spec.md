---
spec_id: HR-042
type: ext-subresource
title: Ajustes de nómina por cambios en periodos cerrados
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

# HR-042 · Recursos Humanos — Ajustes de nómina por cambios en periodos cerrados

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** C4 · Sub-recurso

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`

## 1. Propósito

Que un cambio a un periodo que RH ya cerró no reabra ese periodo: la diferencia viaja como ajuste al siguiente periodo abierto de la persona. Los ajustes automáticos se generan solos cuando se aprueba una corrección, una HE fuera de plazo, una corrección directa de RH, se anula una asignación o el sueldo oficial de un alta difiere del acordado. RH jefe también registra ajustes a mano.

**Flujo de interacción**

1. Se aprueba un cambio sobre un día de un Proyecto cerrado.
2. El sistema calcula la fila en vivo, la compara con la congelada y crea un ajuste por la diferencia en el siguiente periodo abierto.
3. En la nómina de ese periodo aparece en la columna "Ajustes" y en el detalle de la fila (origen y concepto). El periodo original no cambia.
4. RH jefe puede "Registrar ajuste" (importe ±, periodo de origen, concepto y motivo).

## 2. Módulo afectado

- **Módulo:** Recursos Humanos
- **Controllers:** `AttendanceDayReleaseController`, `WorkerOvertimeController`, `LateOvertimeRequestController`, `RestRequestController`, `PayrollSettingController`, `WorkerAssignmentController`, `AttendanceCorrectionController`, `WorkerReleaseRequestController`, `StaffRequestController`, `WorkerController`, `WorkerFileController`, `WorkerDc3Controller`, `WorkerTerminationController`, `WorkerGroupController`, `WorkerVacationController`, `PositionCategoryController`, `PayrollPeriodController`
- **Modelos:** `AttendanceDayRelease` (`attendance_day_releases`), `WorkerOvertime` (`worker_overtimes`), `LateOvertimeRequest` (`late_overtime_requests`), `RestRequest` (`rest_requests`), `PayrollSetting` (`payroll_settings`), `WorkerAssignment` (`worker_assignments`), `AttendanceCorrection` (`attendance_corrections`), `WorkerReleaseRequest` (`worker_release_requests`), `StaffRequest` (`staff_requests`), `Worker` (`workers`), `WorkerFile` (`worker_files`), `WorkerDc3` (`worker_dc3s`), `WorkerTermination` (`worker_terminations`), `WorkerGroup` (`worker_groups`), `WorkerVacation` (`worker_vacations`), `PositionCategory` (`position_categories`), `PayrollPeriod` (`payroll_periods`), `StaffRequestLine` (`staff_request_lines`), `AttendanceUnlock` (`attendance_unlocks`), `WorkerSupport` (`worker_supports`), `AttendanceBulkCapture` (`attendance_bulk_captures`), `OvertimeDayRelease` (`overtime_day_releases`), `Incentive` (`incentives`)
- **Usa Livewire:** no

**Comportamiento actual**

Después de HR-040, un Proyecto cerrado congela sus filas (frozen_row) y solo se cambia reabriéndolo; no hay forma de llevar a otro periodo un cambio sobre días ya cerrados. (La validación `ensureOpen` de la nómina anterior la retiró HR-049.)

**Archivos que se tocan**

- app/Services/PayrollAdjustmentService.php (nuevo)
- app/Services/PayrollProjectCalculator.php (suma ajustes)
- servicios de HR-019, HR-026, HR-029, HR-030 y HR-033 (llaman a autoAdjust)

**Debe permanecer igual**

- Lo congelado de un Proyecto cerrado no cambia (D6-29: el periodo 04–10/09 no cambia).

**Riesgos**

- Un cambio que toca varios días de distintos periodos genera un ajuste por periodo pagador y Proyecto: se prueba con una retroactiva de dos semanas.

## 3. Sub-recurso

- **Modelo padre:** `PayrollPeriod`
- **Rutas:** anidadas shallow
- **Ubicación:** sección/tabla en show del padre
- **Render:** Blade
- **Operaciones:** create

### PayrollAdjustment — tabla `payroll_adjustments`

auditable: sí · soft_deletes: no

| Columna | Tipo | Null | Notas |
|---|---|---|---|
| `payroll_period_id` | foreignId | no | Periodo donde se aplica (destino). |
| `worker_id` | foreignId | no |  |
| `origin_payroll_period_id` | foreignId | no | Periodo que cambió. FK a payroll_periods. |
| `origin_payroll_project_id` | foreignId | sí | FK a payroll_projects. Obligatoria para ajustes automáticos y sus compensaciones. |
| `amount` | decimal(10,2) | no | Positivo o negativo. |
| `concept` | string | no | Ej. "Cambio posterior al cierre (Proyecto 1805)". |
| `reason` | text | no |  |
| `source` | string | no | automatic \| manual. |
| `created_by_user_id` | foreignId | no |  |

Relaciones:
- `belongsTo` → PayrollPeriod (`payroll_period_id`)
- `belongsTo` → Worker (`worker_id`)
- `belongsTo` → User (`created_by_user_id`)
- `belongsTo` → PayrollPeriod (`origin_payroll_period_id`)
- `belongsTo` → PayrollProject (`origin_payroll_project_id`)

Todas las llaves foráneas usan `RESTRICT`.

### PayrollAdjustmentCompensation — tabla `payroll_adjustment_compensations`

| Columna | Tipo | Null | Notas |
|---|---|---|---|
| `original_adjustment_id` | foreignId | no | Única; FK `RESTRICT` a payroll_adjustments. |
| `applied_adjustment_id` | foreignId | sí | Única; FK `RESTRICT` a payroll_adjustments. NULL mientras está pendiente. |
| `reason` | text | no | Motivo de reapertura. |
| `created_by_user_id` | foreignId | no | Autor de la reapertura; FK `RESTRICT` a users. |

## 4. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-019, HR-026, HR-029, HR-030, HR-033, HR-039, HR-040 y HR-041. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- Periodo destino (prototipo: `adjustmentTargetPeriod`): el periodo más antiguo posterior al de origen que no está autorizado y en el que el Proyecto principal de la persona no está cerrado. Si no hay: "No hay un periodo abierto posterior donde aplicar el ajuste." (el ajuste automático se omite y se registra en la bitácora).
- Ajuste automático (prototipo: `autoAdjust`, C7.3): por cada periodo que paga alguno de los días cambiados (con pago anticipado, el que lo paga) y cada Proyecto cerrado de ese periodo: diferencia = percepciones en vivo − percepciones congeladas − adjusted_amount ya generado. Si no es 0 crea el ajuste (source automatic, concepto "Cambio posterior al cierre ({Proyecto})") y suma a adjusted_amount de su PayrollEntry.
- Lo llaman: aprobar corrección o retroactiva (HR-029), aprobar HE fuera de plazo (HR-026), corrección directa y HE de RH (HR-033), anular asignación (HR-019) y activar un alta con sueldo oficial distinto (HR-030).
- Ajuste manual (RH jefe): importe distinto de 0, periodo de origen anterior, concepto y motivo.
- Los ajustes del periodo se suman al salario propuesto en el Proyecto principal (HR-039) y se listan en la fila con su origen.
- Aviso a RH jefe: "N ajuste(s) automático(s) por cambios en periodos ya cerrados." (últimos 7 días).
- Los ajustes no se editan ni se borran; uno equivocado se compensa con otro.
- Si la persona no tiene Proyecto principal en el destino, se usa el Proyecto de origen mientras esté abierto en ese destino; si no se identifica un Proyecto elegible, se omite el automático y se registra en bitácora.
- Al reabrir un Proyecto se compensa cada ajuste automático que había generado con un nuevo movimiento de signo contrario, sin editarlo ni borrarlo. Se usa el destino original si sigue abierto; si cerró, el primer destino posterior elegible. Si no hay destino, la reapertura continúa y la compensación queda pendiente en un registro separado. RH jefe ve el aviso; la compensación no suma a nómina hasta asignarse una sola vez al preparar un periodo elegible.

## 5. Validaciones

| Campo | Regla |
|---|---|
| `amount` | required\|numeric\|not_in:0 |
| `origin_payroll_period_id` | required\|exists:payroll_periods,id; anterior al destino |
| `concept` | required\|string\|max:255 |
| `reason` | required\|string\|max:500 |

## 6. Excepciones a los docs

Estas reglas de este spec **sustituyen** a las de docs/ solo para este cambio:

- PayrollPeriod no tiene vista show: la sección de ajustes se muestra en la Nómina de RH jefe (HR-040, columna Ajustes y detalle de la fila) y en la Autorización (HR-043). La única ruta es POST /human_resources/payroll-periods/{payrollPeriod}/adjustments (ajuste manual); los automáticos los crea el servicio.

## 7. Preguntas abiertas

- [x] ¿Un cambio sobre un periodo ya autorizado por Dirección también genera ajuste automático (el prototipo sí), o debe pasar antes por Dirección? → **Genera ajuste automático sin pasar por Dirección: en el prototipo `autoAdjust` ajusta todo Proyecto cerrado aunque el periodo esté autorizado (rules.js:2183-2203), y el ajuste lo ve Dirección en el periodo destino antes de autorizarlo.**

## 8. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

## 9. Orden de implementación

1. Migración del hijo
2. Modelo hijo y relación en el padre
3. Controller y rutas anidadas
4. Integración en la vista del padre

## 10. Criterios de aceptación

- [ ] La migración de `payroll_adjustments` tiene `foreignId` hacia `payroll_period` con `constrained()`.
- [ ] `PayrollPeriod` declara `hasMany(PayrollAdjustment)` y `PayrollAdjustment` declara `belongsTo(PayrollPeriod)`.
- [ ] Existe solo el POST anidado para registrar ajustes manuales, según la sección 6.
- [ ] Los ajustes se muestran en Nómina de RH jefe y en la autorización de Dirección, sin crear un show de periodos.
- [ ] Operaciones disponibles sobre el hijo: create.
- [ ] Las mutaciones del hijo registran NotificationService con `type` = PayrollAdjustment.
- [ ] Permanece igual: Lo congelado de un Proyecto cerrado no cambia (D6-29: el periodo 04–10/09 no cambia).
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-042]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
