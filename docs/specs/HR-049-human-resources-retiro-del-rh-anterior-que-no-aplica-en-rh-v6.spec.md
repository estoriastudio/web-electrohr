---
spec_id: HR-049
type: ext-rule
title: Retiro del RH anterior que no aplica en RH v6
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
open_questions: 0
---

# HR-049 · Recursos Humanos — Retiro del RH anterior que no aplica en RH v6

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** C3 · Cambio de regla

> ✓ Estado: **Implementado** (2026-12-01). Este spec describe código que ya existe: no lo vuelvas a implementar. Los cambios nuevos van en un spec de extensión (C1–C4).

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`

## 1. Propósito

Dejar el módulo de Recursos Humanos limpio antes de construir RH v6. El sistema de RH actual no se usa (decisión del equipo 2026-12-01), así que no se migra ni se conserva como histórico: se retira todo lo que el prototipo RH v6 no tiene o que RH v6 reemplaza (nómina por línea, reportes de costos y de campo, incentivos con categorías, captura de asistencia por cuadrilla y destajo). Se conserva lo que RH v6 sigue usando: trabajadores, expediente, DC3, cuadrillas, bajas, vacaciones, categorías de puesto, la importación de trabajadores y los periodos de nómina.

**Flujo de interacción**

1. Se publica este spec después de HR-016 y antes de HR-017.
2. Desaparecen del menú de Recursos Humanos: Asistencias (la anterior), Nómina (periodos y líneas), Destajo e Incentivos; los reportes de costos y de campo.
3. Las pantallas nuevas llegan con los specs del lote 1 (Asistencias en HR-024, Bandeja de personal en HR-019) y del lote 2 (nómina en HR-039 y HR-040).

## 2. Módulo afectado

- **Módulo:** Recursos Humanos
- **Controllers:** `WorkerController`, `WorkerFileController`, `WorkerDc3Controller`, `WorkerTerminationController`, `WorkerGroupController`, `WorkerAttendanceController`, `IncentiveController`, `WorkerVacationController`, `PositionCategoryController`, `PayrollPeriodController`, `PayrollLineController`, `PayrollCostReportController`, `PayrollFieldReportController`, `PieceworkWeeklyEntryController`
- **Modelos:** `Worker` (`workers`), `WorkerFile` (`worker_files`), `WorkerDc3` (`worker_dc3s`), `WorkerTermination` (`worker_terminations`), `WorkerGroup` (`worker_groups`), `WorkerAttendance` (`worker_attendances`), `Incentive` (`incentives`), `WorkerVacation` (`worker_vacations`), `PositionCategory` (`position_categories`), `PayrollPeriod` (`payroll_periods`), `PayrollLine` (`payroll_lines`), `PieceworkWeeklyEntry` (`piecework_weekly_entries`), `PayrollLineExtraPayment` (`payroll_line_extra_payments`), `PieceworkDailyAmount` (`piecework_daily_amounts`)
- **Usa Livewire:** no

**Comportamiento actual**

El módulo tiene una nómina por línea (`payroll_lines` con comida, faltas a semanal × 4 ÷ 30, domingo, préstamo, Infonavit, caja de ahorro, extras y monto fiscal) que se genera por periodo con `PayrollGenerationService` y se recalcula con `PayrollCalculationService`; incentivos con categorías incentive, overtime, day_off_exchange y emergency aplicados a la línea (`WorkerIncentiveService`, `payroll_line_extra_payments`); asistencia capturada por cuadrilla (`attended`, `overtime_hours`, comprobante de falta); reportes de costo por obra, por cuadrilla y de campo; destajo semanal (`piecework_weekly_entries`, `piecework_daily_amounts`, `PieceworkCalculationService`); y reubicar cuadrillas. Nada de esto se usa en operación.

**Archivos que se tocan**

- app/Http/Controllers/PayrollLineController.php, PayrollCostReportController.php, PayrollFieldReportController.php, PieceworkWeeklyEntryController.php, IncentiveController.php (se eliminan)
- app/Http/Controllers/WorkerAttendanceController.php y app/Exports/WorkerAttendanceExport.php (se eliminan; HR-024 crea la captura nueva)
- app/Http/Controllers/PayrollPeriodController.php (se quitan store, update, destroy y close)
- app/Http/Controllers/WorkerGroupController.php (se quita relocate) y WorkerController.php (se quita downloadPayrollReceipt)
- app/Services/PayrollGenerationService.php, PayrollCalculationService.php, WorkerIncentiveService.php, PayrollCostReportService.php, PieceworkCalculationService.php, WorkerGroupRelocationService.php (se eliminan)
- app/Models/PayrollLine.php, PayrollLineExtraPayment.php, PieceworkWeeklyEntry.php, PieceworkDailyAmount.php (se eliminan) y las relaciones que apuntan a ellos en Worker, WorkerGroup, WorkerAttendance, ProjectWork, PositionCategory, Incentive y PayrollPeriod
- database/migrations/xxxx_retire_legacy_hr.php (nueva)
- routes/web.php, resources/views/layouts/partials/_navbar.blade.php y resources/views/human_resources/ (payroll-lines, payroll-periods salvo lo que queda, piecework, incentives, worker-attendances, worker-groups/attendance, reportes)
- config/payroll.php
- database/data/access_matrix.php (vista hr_piecework) y docs/roles-permissions-matrix.md
- app/Http/Controllers/DirectionInboxController.php (solo si usa algo de lo retirado)
- tests/Unit/WorkerIncentiveServiceTest.php (se elimina) y tests/Feature/HumanResourcesAccessTest.php, AuthorizationFlowsTest.php (se quitan los casos de lo retirado)

**Debe permanecer igual**

- Trabajadores (alta, edición, perfil, exportación e importación de trabajadores `import-payroll`, que sirve para cargar el personal), expediente, DC3, bajas (incluida su importación), vacaciones, cuadrillas (sin reubicar) y categorías de puesto.
- La tabla `payroll_periods` y las acciones authorize y mark-paid (las reemplaza HR-043), y lo que la Bandeja de Dirección lee de ella.
- La tabla `incentives` con category incentive y rate_type A, B, C, D (la usa HR-024 para la letra semanal).
- La tabla `worker_attendances` sin las columnas que se quitan (HR-023 la completa).
- `config('payroll.incentive_rates.incentive')` (porcentajes A 33 %, B 18 %, C 11 %, D 5 %).

**Riesgos**

- Una vista o reporte de otro módulo que use una relación retirada (`Worker::payrollLines()`, `ProjectWork::payrollLines()`, `pieceworkWeeklyEntries()`): buscar todos los usos antes de borrar.
- La Bandeja de Dirección lista "nóminas sin pagar o cerradas": debe seguir funcionando con `payroll_periods` aunque no haya líneas.

## 3. Regla

**Actual**

Conviven dos formas de llevar asistencia y nómina: la anterior (por cuadrilla y por línea) y la que construyen HR-017 a HR-048.

**Nueva**

Solo existe la de RH v6. Se eliminan código, rutas, vistas, menú, permisos de la matriz y tablas de lo listado en Reglas de negocio. No se migra ningún dato.

**Dónde se aplica:** service existente

**Casos afectados**

- El menú de Recursos Humanos ya no muestra Asistencias (anterior), Nómina, Destajo, Incentivos ni los reportes de costos y de campo; las rutas retiradas responden 404.
- La Bandeja de Dirección abre sin errores.
- `php artisan migrate` y `migrate:rollback` de la migración de retiro corren sin errores.
- Trabajadores, expediente, DC3, bajas, vacaciones, cuadrillas e importación de trabajadores funcionan igual que antes.

**Datos históricos**

No se conservan datos de lo que se retira: el sistema no se usa. Antes de correr las migraciones en producción se confirma que esas tablas no tienen información real; si tienen registros de prueba, se descartan con la tabla.

## 4. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario, lotes y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y el spec HR-016.
- Nómina anterior: se eliminan `PayrollLineController`, `PayrollCalculationService`, `PayrollGenerationService`, los modelos `PayrollLine` y `PayrollLineExtraPayment` y sus tablas; las rutas `payroll-lines.*`, `payroll-periods.store`, `payroll-periods.update`, `payroll-periods.destroy`, `payroll-periods.generate-lines`, `payroll-periods.close`, `payroll-lines.rebuild` y `workers.payroll-receipt.download`. Quedan `payroll-periods.index`, `payroll-periods.authorize` y `payroll-periods.mark-paid` hasta que HR-039 y HR-043 las reemplacen.
- Reportes: se eliminan `PayrollCostReportController`, `PayrollCostReportService`, `PayrollFieldReportController`, sus rutas (`payroll.cost-by-project`, `payroll.cost-by-worker-group`, `payroll.field-report`) y vistas. Costos vuelve en HR-045.
- Incentivos: se eliminan `IncentiveController`, su CRUD, sus rutas y su entrada en el menú, `WorkerIncentiveService` y la tabla `payroll_line_extra_payments`. En `incentives` se borran los registros con category distinta de incentive y las columnas `overtime_hours` y `overtime_hourly_rate`. La letra semanal la captura HR-024. `config/payroll.php` conserva solo `incentive_rates.incentive`.
- Asistencia anterior: se eliminan `WorkerAttendanceController` y `WorkerAttendanceExport` (CRUD, exportación, descarga de comprobante, captura y su incentivo por cuadrilla: `groupAttendance`, `markGroupAttendance`, `storeGroupIncentive`), sus rutas y vistas. En `worker_attendances` se borran las columnas `attended`, `overtime_hours`, `absence_reason`, `absence_document_path` y `payroll_line_id`. La captura nueva llega con HR-023 y HR-024.
- Cuadrillas: se elimina "Reubicar cuadrilla" (`worker-groups.relocate`, `WorkerGroupRelocationService`).
- Destajo (decisión del equipo 2026-12-01; no existe en el prototipo y la matriz ya lo marcaba fuera): se eliminan `PieceworkWeeklyEntryController`, `PieceworkCalculationService`, los modelos `PieceworkWeeklyEntry` y `PieceworkDailyAmount`, sus tablas, rutas, vista y entrada en el menú, y la vista `hr_piecework` de la matriz. `workers.payment_type` queda solo con salaried (los registros piecework pasan a salaried) y el formulario de Trabajadores deja de ofrecer destajo.
- Permisos sueltos: la misma migración borra de la tabla de Spatie los permisos `hr_piecework.*` (y sus asignaciones a roles, que se van en cascada) y limpia la caché con `PermissionRegistrar::forgetCachedPermissions()`, como hace `access:retire-legacy-roles`. Así no quedan permisos de una vista que ya no está en la matriz.
- config/payroll.php: se quitan `meal_amount_per_day`, `absence_monthly_factor`, `absence_month_divisor`, `sunday_bonus_amount`, `sunday_daily_rate_divisor` y las tasas de incentivo distintas de `incentive`. El domingo lo configura HR-018.
- El orden de la migración respeta las FK: primero `payroll_line_extra_payments` y `worker_attendances.payroll_line_id`, después `payroll_lines`, `piecework_daily_amounts` y `piecework_weekly_entries`. `down()` vuelve a crear tablas y columnas vacías.
- docs/roles-permissions-matrix.md registra el retiro con fecha y lo que queda de cada vista `hr_*`.

## 5. Validaciones

_Convenciones de docs/controller-structure-and-notifications.md §4._

## 6. Excepciones a los docs

_Ninguna. Aplican todos los docs listados en la sección 0._

## 7. Preguntas abiertas

_Ninguna._

## 8. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

**Además, fuera de alcance en este spec:**

- Respaldar o exportar los datos de lo que se retira (el sistema no se usa).
- Construir las pantallas nuevas (las traen HR-017 a HR-048).

## 9. Orden de implementación

1. Lógica de la regla en el punto de aplicación
2. Tratamiento de datos históricos
3. Ajustes en vistas/mensajes

## 10. Criterios de aceptación

- [ ] La regla nueva se aplica en un service existente: Solo existe la de RH v6. Se eliminan código, rutas, vistas, menú, permisos de la matriz y tablas de lo listado en Reglas de negocio. No se migra ningún dato.
- [ ] Caso: El menú de Recursos Humanos ya no muestra Asistencias (anterior), Nómina, Destajo, Incentivos ni los reportes de costos y de campo; las rutas retiradas responden 404.
- [ ] Caso: La Bandeja de Dirección abre sin errores.
- [ ] Caso: `php artisan migrate` y `migrate:rollback` de la migración de retiro corren sin errores.
- [ ] Caso: Trabajadores, expediente, DC3, bajas, vacaciones, cuadrillas e importación de trabajadores funcionan igual que antes.
- [ ] Datos históricos: No se conservan datos de lo que se retira: el sistema no se usa. Antes de correr las migraciones en producción se confirma que esas tablas no tienen información real; si tienen registros de prueba, se descartan con la tabla.
- [ ] Permanece igual: Trabajadores (alta, edición, perfil, exportación e importación de trabajadores `import-payroll`, que sirve para cargar el personal), expediente, DC3, bajas (incluida su importación), vacaciones, cuadrillas (sin reubicar) y categorías de puesto.
- [ ] Permanece igual: La tabla `payroll_periods` y las acciones authorize y mark-paid (las reemplaza HR-043), y lo que la Bandeja de Dirección lee de ella.
- [ ] Permanece igual: La tabla `incentives` con category incentive y rate_type A, B, C, D (la usa HR-024 para la letra semanal).
- [ ] Permanece igual: La tabla `worker_attendances` sin las columnas que se quitan (HR-023 la completa).
- [ ] Permanece igual: `config('payroll.incentive_rates.incentive')` (porcentajes A 33 %, B 18 %, C 11 %, D 5 %).
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-049]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
