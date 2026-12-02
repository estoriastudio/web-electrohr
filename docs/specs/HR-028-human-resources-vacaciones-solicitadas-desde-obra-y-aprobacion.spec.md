---
spec_id: HR-028
type: ext-fields
title: Vacaciones solicitadas desde Obra y aprobación en bloque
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

# HR-028 · Recursos Humanos — Vacaciones solicitadas desde Obra y aprobación en bloque

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** C1 · Cambio de campos

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`

## 1. Propósito

Que el Supervisor o el Gerente solicite vacaciones para su gente (también por cuadrilla) y RH las apruebe en bloque, viendo los días tomados en el año. Las aprobadas se precargan y bloquean en la captura. Hoy las vacaciones las registra RH y su estatus es en curso, aprobada, tomada o cancelada.

## 2. Módulo afectado

- **Módulo:** Recursos Humanos
- **Controllers:** `WorkerController`, `WorkerFileController`, `WorkerDc3Controller`, `WorkerTerminationController`, `WorkerGroupController`, `WorkerAttendanceController`, `IncentiveController`, `WorkerVacationController`, `PositionCategoryController`, `PayrollPeriodController`, `PayrollLineController`, `PayrollCostReportController`, `PayrollFieldReportController`, `PieceworkWeeklyEntryController`
- **Modelos:** `Worker` (`workers`), `WorkerFile` (`worker_files`), `WorkerDc3` (`worker_dc3s`), `WorkerTermination` (`worker_terminations`), `WorkerGroup` (`worker_groups`), `WorkerAttendance` (`worker_attendances`), `Incentive` (`incentives`), `WorkerVacation` (`worker_vacations`), `PositionCategory` (`position_categories`), `PayrollPeriod` (`payroll_periods`), `PayrollLine` (`payroll_lines`), `PieceworkWeeklyEntry` (`piecework_weekly_entries`), `PayrollLineExtraPayment` (`payroll_line_extra_payments`), `PieceworkDailyAmount` (`piecework_daily_amounts`)
- **Usa Livewire:** no

**Comportamiento actual**

`worker_vacations`: worker_id, start_date, end_date, total_days, request_date, status (in_progress, approved, taken, cancelled), notes. RH crea (status in_progress), aprueba con `hr_vacations.authorize` y cancela. Gerente y Supervisor ven las de sus obras.

**Archivos que se tocan**

- database/migrations/xxxx_add_request_flow_to_worker_vacations.php
- app/Models/WorkerVacation.php
- app/Http/Controllers/WorkerVacationController.php
- resources/views/human_resources/worker-vacations/
- resources/views/human_resources/worker-assignments/ (pestaña Vacaciones de la Bandeja)

**Debe permanecer igual**

- RH sigue registrando y aprobando vacaciones desde el módulo y el perfil.
- Gerente y Supervisor solo ven las de sus obras.

**Riesgos**

- El dashboard de vacaciones cuenta por estatus (`taken`): se cambia al cálculo.

## 3. Cambios de campos

Tabla: `worker_vacations`

| Acción | Columna | Tipo | Null | Ocultar en | Notas |
|---|---|---|---|---|---|
| Modificar | `status` | string | no | — | Valores nuevos: requested \| approved \| rejected \| cancelled (default requested). "Tomada" deja de ser estatus: se calcula (aprobada y ya alcanzada). |
| Agregar | `requested_by_user_id` | foreignId | sí | — |  |
| Agregar | `resolved_by_user_id` | foreignId | sí | — | Null cuando la cancela o recorta el sistema por una baja (HR-032). |
| Agregar | `resolved_at` | timestamp | sí | — |  |
| Agregar | `resolution` | text | sí | — | Motivo del rechazo o de la cancelación. |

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

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-016, HR-019, HR-023, HR-024 y HR-027. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- Reglas al solicitar o aprobar (prototipo: `vacationProblem`): fechas obligatorias y fin ≥ inicio; "Solo se registran vacaciones de hoy en adelante; los días pasados se corrigen con una solicitud de corrección."; no se traslapa con otras solicitadas o aprobadas; ningún día capturado; ningún día con descanso aprobado.
- Supervisor y Gerente solicitan para personas de sus Obras, una o varias, o "Seleccionar cuadrilla" → "Solicitar vacaciones (N)…". El diálogo muestra los días tomados en el año de cada persona; las que fallan se informan con su motivo y las demás se envían (prototipo: `requestVacations`, D6-07).
- Bandeja de personal → pestaña "Vacaciones": filtro por Proyecto y Obra, columna "Tomados en {año}" (tomados, programados, pendientes, prototipo: `vacationDaysInYear`). Una solicitud con problema (traslape, fecha de inicio pasada: "La fecha de inicio ya pasó; se rechaza o se vuelve a solicitar.") muestra el aviso en rojo y no tiene "Aprobar"; en bloque se salta y el resumen dice por qué (prototipo: `vacationIssue`, `resolveVacations`, D6-14).
- Rechazar pide motivo. Cancelar solo aplica a vacaciones aprobadas que aún no empiezan.
- Toda solicitud nueva (desde Obra o registrada por RH) guarda `request_date` = hoy, columna obligatoria de la tabla (en el prototipo `requestedAt`, rules.js `registerVacation`).
- Los días de vacaciones aprobadas aparecen precargados como Vacaciones en la captura y solo admiten Vacaciones o Vacaciones trabajadas (HR-024).
- Avisos: a RH "N solicitud(es) de vacaciones por aprobar en la bandeja."; al solicitante, agrupadas: "Periodos de vacaciones aprobados (N): …" / "rechazados (N): … Motivo: …".
- Bandeja personal (decisión de HR-024): al aprobar o rechazar una solicitud de vacaciones, RH envía el resultado a la bandeja personal de quien la pidió con `NotificationService::sendToRecipients`, con el mismo texto del aviso. En una resolución en bloque se manda un solo mensaje por solicitante con el resumen agrupado por resultado, como agrupa los avisos el prototipo (`notifications`, rules.js:2528-2540).

## 7. Validaciones

| Campo | Regla |
|---|---|
| `start_date` | required\|date\|after_or_equal:today |
| `end_date` | required\|date\|after_or_equal:start_date |
| `resolution` | required al rechazar o cancelar\|string\|max:500 |

## 8. Excepciones a los docs

_Ninguna. Aplican todos los docs listados en la sección 0._

## 9. Preguntas abiertas

- [x] ¿Se valida el saldo de días de vacaciones por antigüedad (LFT) al solicitar? El prototipo solo muestra los días tomados. → **No se valida saldo: en el prototipo las reglas de vacaciones (`vacationProblem`) no tienen saldo y el diálogo y la bandeja solo muestran los días tomados, programados y pendientes del año (`vacationDaysInYear`, D6-07 y D6-14).**

## 10. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

## 11. Orden de implementación

1. Migración nueva
2. Modelo: fillable y casts
3. Validación en store/update
4. Vistas afectadas

## 12. Criterios de aceptación

- [ ] Se agrega una migración nueva sobre `worker_vacations`; no se edita ninguna migración existente.
- [ ] La migración modifica `status` con `->change()` y su `down()` regresa la definición anterior.
- [ ] Las columnas nuevas son nullable; los registros existentes quedan en NULL sin error.
- [ ] El modelo actualiza `$fillable` y `$casts` con las columnas nuevas.
- [ ] store/update validan las columnas nuevas (nullable declarado explícitamente).
- [ ] Los formularios de crear y editar incluyen los campos nuevos.
- [ ] El listado muestra las columnas nuevas.
- [ ] El listado permite filtrar por los campos nuevos.
- [ ] El detalle muestra los campos nuevos.
- [ ] Permanece igual: RH sigue registrando y aprobando vacaciones desde el módulo y el perfil.
- [ ] Permanece igual: Gerente y Supervisor solo ven las de sus obras.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-028]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
