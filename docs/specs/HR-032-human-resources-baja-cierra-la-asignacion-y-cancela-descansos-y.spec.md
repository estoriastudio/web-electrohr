---
spec_id: HR-032
type: ext-rule
title: Baja: cierra la asignación y cancela descansos y vacaciones posteriores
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
open_questions: 0
---

# HR-032 · Recursos Humanos — Baja: cierra la asignación y cancela descansos y vacaciones posteriores

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** C3 · Cambio de regla

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`

## 1. Propósito

Que registrar una baja deje todo en orden: la asignación se cierra en la fecha de baja, los descansos y vacaciones posteriores se cancelan o recortan, y la caja de ahorro se devuelve en la nómina de ese periodo. Si la baja fue un error, cancelarla restaura la asignación.

## 2. Módulo afectado

- **Módulo:** Recursos Humanos
- **Controllers:** `WorkerController`, `WorkerFileController`, `WorkerDc3Controller`, `WorkerTerminationController`, `WorkerGroupController`, `WorkerAttendanceController`, `IncentiveController`, `WorkerVacationController`, `PositionCategoryController`, `PayrollPeriodController`, `PayrollLineController`, `PayrollCostReportController`, `PayrollFieldReportController`, `PieceworkWeeklyEntryController`
- **Modelos:** `Worker` (`workers`), `WorkerFile` (`worker_files`), `WorkerDc3` (`worker_dc3s`), `WorkerTermination` (`worker_terminations`), `WorkerGroup` (`worker_groups`), `WorkerAttendance` (`worker_attendances`), `Incentive` (`incentives`), `WorkerVacation` (`worker_vacations`), `PositionCategory` (`position_categories`), `PayrollPeriod` (`payroll_periods`), `PayrollLine` (`payroll_lines`), `PieceworkWeeklyEntry` (`piecework_weekly_entries`), `PayrollLineExtraPayment` (`payroll_line_extra_payments`), `PieceworkDailyAmount` (`piecework_daily_amounts`)
- **Usa Livewire:** no

**Comportamiento actual**

`WorkerTerminationService::terminate()` crea la baja (tipo, motivo, fecha, Obra, cargo, sueldo) y pone status terminated. No toca cuadrilla, asignación, descansos ni vacaciones. "Reactivar" regresa a active.

**Archivos que se tocan**

- app/Services/WorkerTerminationService.php
- app/Http/Controllers/WorkerTerminationController.php
- controller de Salidas de Obra de HR-022 (llamada a terminate())
- app/Http/Controllers/WorkerController.php (reactivate, importTerminations)

**Debe permanecer igual**

- Campos y pantallas de bajas.
- Importación de bajas.

**Riesgos**

- Una baja con fecha anterior a días capturados dejaría captura fuera de asignación: se bloquea.

## 3. Regla

**Actual**

La baja solo cambia el estatus del trabajador.

**Nueva**

La baja (alta manual, importación o desde una Salida de Obra) cierra la asignación vigente, cancela o recorta lo posterior a la fecha y marca la devolución de la caja de ahorro. "Reactivar" se separa en dos acciones: Cancelar baja (registrada por error), que restaura la asignación, y Recontratar, que no la restaura.

**Dónde se aplica:** service existente

**Casos afectados**

- Baja de un trabajador con descanso aprobado el 20/09, vacaciones del 01 al 02/10 y caja de ahorro, con fecha 17/09: el descanso queda "Cancelado por baja", las vacaciones "Cancelada" y su caja aparece como "Devolución por baja" en la nómina 11–17/09 (D6-25).
- Vacaciones del 15 al 19 y baja el 17: se recortan al 17.
- Baja con fecha 14/09 de alguien con captura hasta el 15/09: "Tiene días capturados hasta el 15/09; la baja no puede ser anterior."

**Datos históricos**

Las bajas existentes no se recalculan.

## 4. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-019, HR-027, HR-028 y HR-038. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- Un solo método: `WorkerTerminationService::terminate()` hace todo lo de este spec (cerrar la asignación, cancelar o recortar descansos y vacaciones, marcar la devolución de caja). El método `terminateAndCloseAssignment()` que agregó HR-022 se elimina y "Registrar baja…" de Salidas de Obra, la baja manual y la importación de bajas llaman a `terminate()`.
- La fecha de baja no puede ser anterior al último día capturado de la persona (prototipo: `registerTermination`).
- La asignación vigente se cierra con end_date = fecha de baja (o su inicio si la baja es anterior) y closed_reason "Baja ({motivo})". status terminated (prototipo: `processTermination`).
- Descansos pendientes o aprobados con días después de la baja: si quedan días ≤ baja en uno aprobado, se recortan approved_dates; si no, status cancelled con resolution "Cancelado por baja al dd/mm" (prototipo: `cancelAfterBaja`).
- Vacaciones solicitadas o aprobadas que terminan después de la baja: si empiezan después, cancelled; si no, end_date = fecha de baja y total_days recalculado.
- Dos acciones en el perfil de un trabajador dado de baja, en lugar de "Reactivar" (decisión del equipo 2026-12-01; el prototipo solo tiene la baja registrada por error y no tiene recontratación): "Cancelar baja (registrada por error)" y "Recontratar". Ambas piden motivo y `hr_terminations.create`.
- Cancelar baja (registrada por error): solo si la fecha de baja cae en el periodo de nómina en curso o en el anterior. Pasa a active y, si la última asignación se cerró por esa baja y no hay otra posterior, se restaura (end_date null). Lo cancelado no regresa: se vuelve a solicitar. Aviso a RH: "Baja cancelada: {nombre}. Revisa sus días sin captura." (prototipo: `processTerminationCancel`, rules.js:465-481). Fuera de ese plazo el botón no aparece y queda solo Recontratar.
- Recontratar: pasa a active sin asignación (aparece en "Sin asignación" e Incongruencias) y se asigna por Solicitud de personal o por "Asignar…" (HR-019, HR-021). No restaura la asignación anterior ni lo cancelado. La ruta actual `workers.reactivate` pasa a ser Recontratar; Cancelar baja es una ruta POST nueva `workers.cancel-termination`.
- Las salidas de Obra pendientes de la persona quedan "Ya se movió por otra vía" (HR-022).

## 5. Validaciones

_Convenciones de docs/controller-structure-and-notifications.md §4._

## 6. Excepciones a los docs

_Ninguna. Aplican todos los docs listados en la sección 0._

## 7. Preguntas abiertas

- [x] ¿"Reactivar" siempre significa que la baja fue un error (restaura la asignación), o también se usa para recontratar a alguien meses después? En ese caso debería ir por Solicitud de personal. → **Se separa en dos acciones (decisión del equipo 2026-12-01): Cancelar baja, que restaura como el prototipo solo si la baja es del periodo en curso o el anterior, y Recontratar, que deja a la persona sin asignación para asignarla por Solicitud de personal.**

## 8. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

## 9. Orden de implementación

1. Lógica de la regla en el punto de aplicación
2. Tratamiento de datos históricos
3. Ajustes en vistas/mensajes

## 10. Criterios de aceptación

- [ ] La regla nueva se aplica en un service existente: La baja (alta manual, importación o desde una Salida de Obra) cierra la asignación vigente, cancela o recorta lo posterior a la fecha y marca la devolución de la caja de ahorro. "Reactivar" se separa en dos acciones: Cancelar baja (registrada por error), que restaura la asignación, y Recontratar, que no la restaura.
- [ ] Caso: Baja de un trabajador con descanso aprobado el 20/09, vacaciones del 01 al 02/10 y caja de ahorro, con fecha 17/09: el descanso queda "Cancelado por baja", las vacaciones "Cancelada" y su caja aparece como "Devolución por baja" en la nómina 11–17/09 (D6-25).
- [ ] Caso: Vacaciones del 15 al 19 y baja el 17: se recortan al 17.
- [ ] Caso: Baja con fecha 14/09 de alguien con captura hasta el 15/09: "Tiene días capturados hasta el 15/09; la baja no puede ser anterior."
- [ ] Datos históricos: Las bajas existentes no se recalculan.
- [ ] Permanece igual: Campos y pantallas de bajas.
- [ ] Permanece igual: Importación de bajas.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-032]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
