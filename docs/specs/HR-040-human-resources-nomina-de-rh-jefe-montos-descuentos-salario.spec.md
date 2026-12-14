---
spec_id: HR-040
type: ext-action
title: Nómina de RH jefe: montos, descuentos, salario final y cierre del Proyecto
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
  - docs/livewire-conventions.md
open_questions: 0
---

# HR-040 · Recursos Humanos — Nómina de RH jefe: montos, descuentos, salario final y cierre del Proyecto

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** C2 · Nueva acción

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`
- `docs/livewire-conventions.md`

## 1. Propósito

Que RH jefe, después de la revisión del Revisor, ponga los montos (valor de la hora extra, valor de los días de descanso, vacaciones y libranza), reembolsos y extras, descuentos (material, préstamo, pensión, Infonavit, caja de ahorro, otros) y el salario final, pueda pegar bloques desde Excel y cierre el Proyecto. Cerrar congela las filas y escribe los abonos de préstamo y los movimientos de la caja de ahorro. Solo RH jefe ve esta pantalla.

**Flujo de interacción**

1. RH jefe abre Nómina de RH jefe: periodo, Proyecto, Obra, cuadrilla, búsqueda; columnas que puede ocultar.
2. Celdas editables (✎); una celda vacía significa automático. Selecciona un bloque copiado de Excel y lo pega a partir de una celda: llena las celdas y deja una sola entrada en la bitácora.
3. Clic en un día para cambiar la incidencia con motivo: aparece en "Cambios después de la revisión".
4. Redondea un salario final; si la diferencia pasa de $50 pide motivo.
5. "Cerrar Proyecto". También "Regresar al Revisor" (motivo) y "Reabrir" un Proyecto cerrado no autorizado.

## 2. Módulo afectado

- **Módulo:** Recursos Humanos
- **Controllers:** `AttendanceDayReleaseController`, `WorkerOvertimeController`, `LateOvertimeRequestController`, `RestRequestController`, `PayrollSettingController`, `WorkerAssignmentController`, `AttendanceCorrectionController`, `WorkerReleaseRequestController`, `StaffRequestController`, `WorkerController`, `WorkerFileController`, `WorkerDc3Controller`, `WorkerTerminationController`, `WorkerGroupController`, `WorkerVacationController`, `PositionCategoryController`, `PayrollPeriodController`
- **Modelos:** `AttendanceDayRelease` (`attendance_day_releases`), `WorkerOvertime` (`worker_overtimes`), `LateOvertimeRequest` (`late_overtime_requests`), `RestRequest` (`rest_requests`), `PayrollSetting` (`payroll_settings`), `WorkerAssignment` (`worker_assignments`), `AttendanceCorrection` (`attendance_corrections`), `WorkerReleaseRequest` (`worker_release_requests`), `StaffRequest` (`staff_requests`), `Worker` (`workers`), `WorkerFile` (`worker_files`), `WorkerDc3` (`worker_dc3s`), `WorkerTermination` (`worker_terminations`), `WorkerGroup` (`worker_groups`), `WorkerVacation` (`worker_vacations`), `PositionCategory` (`position_categories`), `PayrollPeriod` (`payroll_periods`), `StaffRequestLine` (`staff_request_lines`), `AttendanceUnlock` (`attendance_unlocks`), `WorkerSupport` (`worker_supports`), `AttendanceBulkCapture` (`attendance_bulk_captures`), `OvertimeDayRelease` (`overtime_day_releases`), `Incentive` (`incentives`)
- **Usa Livewire:** sí

**Comportamiento actual**

Después de HR-039 el Proyecto llega a "Revisado: con RH jefe" sin pantalla para montos ni cierre. La nómina por línea anterior ya no existe (HR-049).

**Archivos que se tocan**

- app/Http/Controllers/PayrollProjectController.php (de HR-039)
- app/Livewire/HumanResources/PayrollHr.php (nuevo)
- resources/views/human_resources/payroll-projects/hr.blade.php
- app/Services/PayrollProjectCalculator.php (de HR-039)
- routes/web.php

**Debe permanecer igual**

- La pantalla del Revisor (HR-039) y lo que muestra sin montos.
- El cálculo de HR-039: esta pantalla solo escribe en PayrollEntry y PayrollWorkerDeduction.

**Riesgos**

- Pegar desde Excel con columnas desalineadas puede llenar celdas equivocadas: el pegado solo escribe en columnas editables y respeta el orden visible.

## 3. Acción

- **Controller:** `PayrollProjectController`
- **Método:** `close()`
- **Ruta:** `POST /human_resources/payroll-projects/{payrollProject}/close` → `human_resources.payroll-projects.close`
- **Respuesta:** redirect con flash
- **Quién puede ejecutarla:** RH jefe (`hr_payroll.update`); Dirección y admin la ven en solo lectura
- **Disparador en la UI:** Botón "Cerrar Proyecto" en la vista Nómina de RH jefe (GET /human_resources/payroll-projects/hr, ruta human_resources.payroll-projects.hr)
- **Notificación:** sí — data: "Proyecto cerrado por RH: {Proyecto} · {periodo} · total $X"

**Entrada esperada**

Sin campos: cierra si el Proyecto está revisado y ninguna fila está incompleta. Las ediciones de celdas, el pegado y "Regresar al Revisor" / "Reabrir" son métodos del componente Livewire de la vista `hr` y rutas POST `back-to-reviewer` y `reopen` (con `reason` required|string|max:500).

## 4. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-016, HR-033, HR-037, HR-038 y HR-039. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- Columnas: Trabajador, Sueldo, un día por columna (con festivo ★ y días de la semana anterior marcados), Días pagados, Importe días, HE aprobadas, Valor HE ✎, Importe HE, Incentivo, Importe incentivo, Reembolso / extra ✎, Descripción ✎, Desc. material ✎, Desc. préstamo ✎, Desc. pensión ✎, Desc. Infonavit ✎, Caja de ahorro ✎, Otros desc. ✎, Concepto ✎, Ajustes, Salario propuesto, Salario final ✎, Diferencia. Las columnas de descuentos solo son editables en la fila del Proyecto principal (HR-039).
- Celda vacía = automático: préstamo (abono que toca, HR-037), pensión e Infonavit (descuentos fijos, HR-038) y caja de ahorro. Escribir un valor lo fija para ese periodo; borrarlo regresa a automático. Una Libranza muestra "% por definir" mientras no tenga porcentaje (D6-27).
- Pegar desde Excel: texto separado por tabuladores y saltos de línea; se aplica desde la celda elegida hacia la derecha y abajo sobre las columnas editables visibles; los números aceptan $ y comas. Un solo registro de bitácora "Pegado desde Excel: N celdas".
- Cambiar una incidencia desde la nómina usa la corrección directa de HR-033 (motivo obligatorio) y queda en "Cambios después de la revisión".
- Salario final con diferencia de más de $50 contra el propuesto exige motivo (final_reason). Si el propuesto cambia después de escribir el final, la fila avisa "El propuesto cambió: revisa el salario final" (final_base distinto).
- Cerrar Proyecto (prototipo: `closeProject`, D6-27): requiere status reviewed y ninguna fila incompleta (la razón se muestra en el botón deshabilitado). En una transacción: guarda frozen_row de cada persona y frozen_total; por cada fila con abono de préstamo escribe installments del préstamo más antiguo al más nuevo hasta su saldo (HR-037); escribe la aportación y, si toca, la devolución de caja de ahorro (HR-038); status closed, closed_*; limpia returned_*. Bitácora con el total.
- Regresar al Revisor (reviewed → open, motivo): borra el snapshot de revisión; el Revisor ve el aviso "RH regresó {Proyecto} a revisión: {motivo}".
- Reabrir (closed → reviewed, motivo, solo si el periodo no está autorizado): escribe reversas de los abonos y movimientos de caja de ese Proyecto y periodo (nada se borra) y quita las filas congeladas (prototipo: `reopenProject`).
- Avisos a RH jefe: "{Proyecto} ({periodo}): incidencias revisadas, falta poner montos y cerrar." y "Dirección devolvió {Proyecto} ({periodo}): {comentario}".
- Dirección y admin ven la pantalla sin celdas editables ni botones.

## 5. Validaciones

| Campo | Regla |
|---|---|
| `montos editables` | nullable\|numeric (descuentos y valores ≥ 0; salario final puede ser cualquier número) |
| `final_reason` | required si \|final − propuesto\| > 50\|string\|max:500 |
| `reimbursement_concept / other_concept` | required si su monto es distinto de 0\|string\|max:255 |
| `reason (regresar / reabrir)` | required\|string\|max:500 |

## 6. Excepciones a los docs

_Ninguna. Aplican todos los docs listados en la sección 0._

## 7. Preguntas abiertas

- [x] ¿El umbral de $50 para pedir motivo del salario final es el definitivo? → **Sí: es el del prototipo (`DIFF_REASON_THRESHOLD` = 5000 centavos, rules.js:43; D6-27).**
- [x] ¿Se conserva el "monto fiscal" y el "complemento" de la nómina actual (payroll_lines.fiscal_amount) en esta pantalla? → **No: la pantalla del prototipo no los tiene; lo fiscal sale en el CSV "Prenómina fiscal" de la autorización (approval.js `exportFiscal`, HR-043).**

## 8. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

## 9. Orden de implementación

1. Ruta
2. Método en el controller
3. Disparador en la vista

## 10. Criterios de aceptación

- [ ] Existe la ruta `POST /human_resources/payroll-projects/{payrollProject}/close` con nombre `human_resources.payroll-projects.close` dentro del grupo de rutas existente.
- [ ] `PayrollProjectController::close()` existe con return type `RedirectResponse`; los métodos existentes no cambian.
- [ ] La entrada se valida con `$request->validate()`: Sin campos: cierra si el Proyecto está revisado y ninguna fila está incompleta. Las ediciones de celdas, el pegado y "Regresar al Revisor" / "Reabrir" son métodos del componente Livewire de la vista `hr` y rutas POST `back-to-reviewer` y `reopen` (con `reason` required|string|max:500).
- [ ] Solo pueden ejecutarla: RH jefe (`hr_payroll.update`); Dirección y admin la ven en solo lectura.
- [ ] Registra NotificationService con data: "Proyecto cerrado por RH: {Proyecto} · {periodo} · total $X".
- [ ] La acción se dispara desde: Botón "Cerrar Proyecto" en la vista Nómina de RH jefe (GET /human_resources/payroll-projects/hr, ruta human_resources.payroll-projects.hr).
- [ ] Permanece igual: La pantalla del Revisor (HR-039) y lo que muestra sin montos.
- [ ] Permanece igual: El cálculo de HR-039: esta pantalla solo escribe en PayrollEntry y PayrollWorkerDeduction.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-040]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
