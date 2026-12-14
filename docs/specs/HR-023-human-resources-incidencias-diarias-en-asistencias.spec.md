---
spec_id: HR-023
type: ext-fields
title: Incidencias diarias en asistencias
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

# HR-023 · Recursos Humanos — Incidencias diarias en asistencias

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** C1 · Cambio de campos

> ✓ Estado: **Implementado** (2026-12-01). Este spec describe código que ya existe: no lo vuelvas a implementar. Los cambios nuevos van en un spec de extensión (C1–C4).

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`

## 1. Propósito

Que cada día de cada persona guarde una incidencia (Asistencia, Falta, Descanso, Descanso trabajado, Vacaciones, Vacaciones trabajadas, Libranza A, B o C), en qué Obra se registró, quién la capturó y de dónde vino (campo, RH, sin conexión, corrección). Después del retiro de HR-049 la tabla ya no tiene asistió sí/no ni horas extra. Este spec cambia la tabla; las pantallas llegan en HR-024 y siguientes.

## 2. Módulo afectado

- **Módulo:** Recursos Humanos
- **Controllers:** `WorkerController`, `WorkerFileController`, `WorkerDc3Controller`, `WorkerTerminationController`, `WorkerGroupController`, `WorkerAttendanceController`, `IncentiveController`, `WorkerVacationController`, `PositionCategoryController`, `PayrollPeriodController`, `PayrollLineController`, `PayrollCostReportController`, `PayrollFieldReportController`, `PieceworkWeeklyEntryController`
- **Modelos:** `Worker` (`workers`), `WorkerFile` (`worker_files`), `WorkerDc3` (`worker_dc3s`), `WorkerTermination` (`worker_terminations`), `WorkerGroup` (`worker_groups`), `WorkerAttendance` (`worker_attendances`), `Incentive` (`incentives`), `WorkerVacation` (`worker_vacations`), `PositionCategory` (`position_categories`), `PayrollPeriod` (`payroll_periods`), `PayrollLine` (`payroll_lines`), `PieceworkWeeklyEntry` (`piecework_weekly_entries`), `PayrollLineExtraPayment` (`payroll_line_extra_payments`), `PieceworkDailyAmount` (`piecework_daily_amounts`)
- **Usa Livewire:** no

**Comportamiento actual**

Después de HR-049, `worker_attendances` tiene worker_id, worker_group_id (obligatorio), date, week_number, year, role y notes; único (worker_id, date). No hay pantalla de captura: HR-049 retiró la anterior y HR-024 trae la nueva.

**Archivos que se tocan**

- database/migrations/xxxx_add_incidents_to_worker_attendances.php
- app/Models/WorkerAttendance.php

**Debe permanecer igual**

- Único (worker_id, date): un trabajador y una fecha = un registro.

**Riesgos**

- _(ninguno)_

## 3. Cambios de campos

Tabla: `worker_attendances`

| Acción | Columna | Tipo | Null | Ocultar en | Notas |
|---|---|---|---|---|---|
| Agregar | `incident` | string | sí | — | attendance \| absence \| rest \| rest_worked \| vacation \| vacation_worked \| day_off_a \| day_off_b \| day_off_c. Nullable en la tabla porque no hay migración de datos (el RH anterior no se usa, decisión del equipo 2026-12-01); toda captura nueva lo lleva. |
| Agregar | `project_work_id` | foreignId | sí | — | Obra donde se registró el día. Obligatoria en toda captura. |
| Modificar | `worker_group_id` | foreignId | sí | — | Pasa a nullable (nullOnDelete): cuadrilla de la persona ese día, solo historial. |
| Agregar | `captured_by_user_id` | foreignId | sí | — |  |
| Agregar | `captured_at` | timestamp | sí | — |  |
| Agregar | `source` | string | no | — | field \| hr \| offline \| correction \| retro. Default field. |
| Agregar | `changed_by_user_id` | foreignId | sí | — | Último cambio después de la primera captura. |
| Agregar | `changed_at` | timestamp | sí | — |  |
| Agregar | `change_reason` | text | sí | — | Motivo del último cambio (obligatorio en correcciones y capturas fuera de plazo). |
| Agregar | `voided_at` | timestamp | sí | — | Registro anulado (asignación anulada, fusión). No cuenta en padrón, nómina ni costos. |
| Agregar | `voided_by_user_id` | foreignId | sí | — |  |
| Agregar | `void_reason` | text | sí | — |  |

## 4. Registros existentes

- **Estrategia:** columnas nullable, sin rellenar

## 5. Impacto

- [x] Validación store/update
- [ ] Formularios crear/editar
- [ ] Columnas del listado
- [ ] Filtros del listado
- [ ] Vista de detalle
- [ ] Plantilla de importación/exportación

## 6. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-016, HR-049, HR-017 y HR-019. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- Catálogo `WorkerAttendance::INCIDENTS` (prototipo: INCIDENTS): etiqueta, abreviatura, si paga el día (todas pagan salvo Falta), si cuenta como trabajado (Asistencia, Descanso trabajado, Vacaciones trabajadas) y si RH jefe puede cambiar el valor del día (Descanso, Vacaciones, Libranza A/B/C). Abreviaturas: A, F, D, DT, V, VT, LA, LB, LC.
- Un registro anulado conserva su fila con voided_*; capturar de nuevo ese día reutiliza la misma fila (limpia voided_* y guarda el cambio con motivo) para respetar el único (worker_id, date).
- Todo cambio de incidencia después de la primera captura llena changed_by_user_id, changed_at y change_reason, y registra NotificationService con "dd/mm {Obra}: {antes}" → "{Obra}: {después}" y el motivo (prototipo: `setIncident`, historial del registro).
- Si la incidencia nueva no cuenta como trabajada, se borra el apoyo de ese día (HR-024).

## 7. Validaciones

| Campo | Regla |
|---|---|
| `incident` | required\|in:(catálogo) |
| `project_work_id` | required\|exists:project_works,id |

## 8. Excepciones a los docs

_Ninguna. Aplican todos los docs listados en la sección 0._

## 9. Preguntas abiertas

- [x] ¿El comprobante de falta (absence_reason y documento) se sigue pidiendo en la captura nueva? El prototipo no lo tiene. → **No se pide: en el prototipo la captura (diaria, en bloque y general) solo guarda la incidencia (attendance.js `captureTable`, rules.js `setIncident`). HR-049 retira las columnas y la descarga del comprobante.**
- [x] ¿Qué hacer con `role` y `notes` de la tabla (no existen en el prototipo)? Este spec los deja como están. → **Se conservan sin cambios y la captura nueva no los llena: el registro del prototipo no tiene esos datos (rules.js `setIncident`).**

## 10. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

**Además, fuera de alcance en este spec:**

- La pantalla de captura diaria (HR-024).

## 11. Orden de implementación

1. Migración nueva
2. Modelo: fillable y casts
3. Validación en store/update
4. Vistas afectadas

## 12. Criterios de aceptación

- [ ] Se agrega una migración nueva sobre `worker_attendances`; no se edita ninguna migración existente.
- [ ] La migración modifica `worker_group_id` con `->change()` y su `down()` regresa la definición anterior.
- [ ] Las columnas nuevas son nullable; los registros existentes quedan en NULL sin error.
- [ ] El modelo actualiza `$fillable` y `$casts` con las columnas nuevas.
- [ ] store/update validan las columnas nuevas (nullable declarado explícitamente).
- [ ] Permanece igual: Único (worker_id, date): un trabajador y una fecha = un registro.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-023]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
