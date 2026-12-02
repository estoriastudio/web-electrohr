---
spec_id: HR-016
type: ext-rule
title: Roles de RH v6: RH ayudante, Revisor de nómina y quién ve montos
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

# HR-016 · Recursos Humanos — Roles de RH v6: RH ayudante, Revisor de nómina y quién ve montos

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** C3 · Cambio de regla

> ✓ Estado: **Implementado** (2026-12-01). Este spec describe código que ya existe: no lo vuelvas a implementar. Los cambios nuevos van en un spec de extensión (C1–C4).

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`

## 1. Propósito

Preparar los permisos para el flujo de RH v6 (de la solicitud de personal a la autorización de la dispersión). Se agregan dos perfiles, RH ayudante y Revisor de nómina, se dan de alta en la matriz las vistas nuevas que crean los specs HR-017 a HR-048 y se fija una sola regla para los montos: solo RH jefe, Dirección y admin ven sueldos, importes de nómina, préstamos, caja de ahorro, cuentas y forma de pago. RH ayudante opera toda la bandeja y la captura sin ver montos ni la letra del incentivo; el Revisor revisa incidencias sin ver montos.

**Flujo de interacción**

1. admin asigna a cada usuario su rol (RH jefe = rol existente `Recursos Humanos`; `RH Ayudante` y `Revisor de Nómina` son nuevos).
2. El menú de Recursos Humanos muestra a cada rol solo sus ventanas (tabla en Reglas de negocio).
3. En cualquier vista de RH, los campos de montos se ocultan a quien no tiene `hr_amounts.view`; la letra del incentivo, a quien no tiene `hr_incentives.view` ni `hr_payroll_review.view`.

## 2. Módulo afectado

- **Módulo:** Recursos Humanos
- **Controllers:** `WorkerController`, `WorkerFileController`, `WorkerDc3Controller`, `WorkerTerminationController`, `WorkerGroupController`, `WorkerAttendanceController`, `IncentiveController`, `WorkerVacationController`, `PositionCategoryController`, `PayrollPeriodController`, `PayrollLineController`, `PayrollCostReportController`, `PayrollFieldReportController`, `PieceworkWeeklyEntryController`
- **Modelos:** `Worker` (`workers`), `WorkerFile` (`worker_files`), `WorkerDc3` (`worker_dc3s`), `WorkerTermination` (`worker_terminations`), `WorkerGroup` (`worker_groups`), `WorkerAttendance` (`worker_attendances`), `Incentive` (`incentives`), `WorkerVacation` (`worker_vacations`), `PositionCategory` (`position_categories`), `PayrollPeriod` (`payroll_periods`), `PayrollLine` (`payroll_lines`), `PieceworkWeeklyEntry` (`piecework_weekly_entries`), `PayrollLineExtraPayment` (`payroll_line_extra_payments`), `PieceworkDailyAmount` (`piecework_daily_amounts`)
- **Usa Livewire:** no

**Comportamiento actual**

Fase 2 de la matriz (docs/roles-permissions-matrix.md, "Fase 2: Recursos Humanos"): RH (`Recursos Humanos`) opera todo; Gerente y Supervisor ven solo sus obras y no ven sueldo, historial de nómina ni recibos; Dirección consulta todo sin editar y autoriza la nómina (`hr_payroll.authorize`, Fase 4). No existen RH ayudante ni Revisor. El ocultamiento de sueldo se resuelve con `AccessMatrix::hidesField()` celda por celda.

**Archivos que se tocan**

- database/data/access_matrix.php
- database/seeders/AccessMatrixSeeder.php (solo si necesita conocer los roles nuevos)
- app/Services/AccessMatrix.php (hidesField)
- resources/views/layouts/ (parcial del menú de Recursos Humanos)
- resources/views/human_resources/workers/show.blade.php, index.blade.php y edit.blade.php (montos e incentivos con @can)
- app/Http/Controllers/WorkerController.php (show y update según `hr_amounts.view`)
- app/Exports/WorkerExport.php (columnas de montos)
- routes/web.php (borrar trabajadores y cuadrillas con `.cancel`)
- docs/roles-permissions-matrix.md (sección nueva "RH v6")

**Debe permanecer igual**

- Las rutas y permisos `hr_*` existentes y lo que hoy puede hacer cada rol en las vistas actuales: este spec solo agrega celdas y acciones; ningún rol pierde un permiso que ya tiene (excepciones: la celda GER de `hr_worker_groups`, que retira HR-020, y lo que retira HR-049, como la vista `hr_piecework`).
- Gerente y Supervisor siguen sin ver sueldos ni recibos.
- Dirección sigue autorizando la nómina con `hr_payroll.authorize`; admin también autoriza (decisión 2026-11-10).
- El alcance `assigned_works` y `HasAccessScope`.

**Riesgos**

- Un rol nuevo sin celdas en vistas existentes pierde acceso a algo que se esperaba: revisar la tabla completa con RH antes de aprobar.
- Una vista de RH que siga preguntando por `hidesField(..., 'salary')` después de quitar las celdas `hidden` mostraría el sueldo a todos: se buscan todos los usos antes de quitarlas.

## 3. Regla

**Actual**

Los permisos `hr_*` cubren trabajadores, cuadrillas, asistencias, vacaciones, bajas, categorías, nómina, destajo e incentivos. Ocultar el sueldo se declara por celda en la matriz.

**Nueva**

Se agregan los roles `RH Ayudante` y `Revisor de Nómina` y las vistas nuevas de la tabla de Reglas. Ver montos se concentra en el permiso `hr_amounts.view` (RH jefe, Dirección, admin) y la letra del incentivo en `hr_incentives.view` o `hr_payroll_review.view` (todos salvo RH ayudante). Las vistas de RH preguntan por esos dos permisos en lugar de repetir campos ocultos por celda.

**Dónde se aplica:** service existente

**Casos afectados**

- RH ayudante abre el perfil de un trabajador con préstamo: no ve sueldo, cuenta, forma de pago, préstamos, descuentos, recibos ni incentivos (demo D6-22).
- RH ayudante no ve en el menú Nómina de RH jefe, Préstamos, Costos, Autorización, Por persona, Integridad ni Configuración de nómina (D6-22).
- El Revisor solo ve Revisión de incidencias y Bitácora; en ninguna aparece un importe (D6-26, D6-36).
- Supervisor y Gerente ven en su perfil reducido NSS, CURP, documentos y DC3, sin sueldo ni cuenta (D6-08).
- Dirección ve montos en todas las vistas de RH y no tiene botones de edición, salvo autorizar y devolver la dispersión.
- RH jefe captura la Oficina el jueves y define el incentivo N/A de su personal; en la captura general también define la letra el día de incentivo (prototipo attendance.js: columna de incentivo con `seeIncentives`).
- RH ayudante edita los datos de un trabajador: el formulario no muestra el sueldo semanal ni el No. de cuenta bancaria y, al guardar, ninguno cambia.
- RH ayudante registra una baja desde el perfil y desde Salidas de Obra → Registrar baja… (D6-12).
- RH ayudante crea una cuadrilla y agrega integrantes.
- RH ayudante exporta trabajadores: el Excel no trae las columnas Sueldo semanal ni No. de cuenta bancaria; RH jefe las recibe completas.
- RH ayudante no ve el botón de borrar trabajador ni cuadrilla y la ruta responde 403; RH jefe sí puede borrar.
- El Revisor no ve en el menú Asistencias ni Incentivos, pero ve y cambia la letra en Revisión de incidencias.

**Datos históricos**

Sin cambios sobre datos. Los usuarios actuales con `Recursos Humanos` quedan como RH jefe. admin decide quién pasa a RH ayudante o Revisor.

## 4. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- Perfiles del prototipo → roles del ERP: Supervisor → `Supervisor` (SUP); Gerente de proyecto → `Gerente de Proyecto` (GER); RH jefe → `Recursos Humanos` (RH); RH ayudante → `RH Ayudante` (RH-A, nuevo); Revisor de nómina → `Revisor de Nómina` (REV, nuevo); Dirección / Admin → `Dirección` (DIR) y `admin`.
- Vistas nuevas de la matriz y acciones por rol (V ver, C crear, E editar, A autorizar/resolver). Alcance `assigned_works` para SUP y GER en todas las que aplican: `hr_staff_requests` (Solicitud de personal, HR-021) SUP/GER V C · RH, RH-A V A · DIR V; `hr_assignments` (Asignaciones y Bandeja de personal, HR-019) RH, RH-A V E · DIR V; `hr_release_requests` (Salidas de Obra, HR-022) SUP/GER V C · RH, RH-A V A; `hr_rest_requests` (Descansos, HR-027) SUP/GER V C · RH, RH-A V A; `hr_overtime` (Horas extra, HR-025 y HR-026) SUP/GER V C · RH, RH-A V C E A; `hr_corrections` (Correcciones, HR-029) SUP/GER V C · RH, RH-A V A; `hr_controls` (Incongruencias y controles, HR-034) RH, RH-A V E; `hr_payroll_review` (Revisión de incidencias, HR-039) REV V E A; `hr_loans` (Préstamos, caja de ahorro, beneficiarios y forma de pago, HR-036 a HR-038) RH V C E · DIR V; `hr_payroll_settings` (Configuración de nómina, HR-018) RH V E; `hr_reports` (Por persona, Costos, Integridad, HR-044, HR-045, HR-048) RH, DIR V; `hr_movements_report` (Altas y bajas, HR-046) RH, RH-A, DIR V; `hr_audit_log` (Bitácora de RH, HR-047) RH, RH-A, REV, DIR V.
- Vistas existentes que cambian de celdas: `hr_attendances` pasa RH de V E A a V C E A (RH jefe captura la Oficina, de la que es supervisor de captura, y usa la captura general de HR-033; en el prototipo RH jefe y RH ayudante tienen la misma captura) y agrega RH-A V C E (captura general); `hr_vacations` agrega SUP/GER C (solicitar, HR-028) y RH-A V C E A; `hr_workers` agrega RH-A V E sin montos (regla siguiente); `hr_terminations` agrega RH-A V C (registra bajas desde el perfil y desde Salidas de Obra, prototipo workers.js "Registrar baja" y demo D6-12); `hr_worker_groups` agrega RH-A V C E (RH jefe y RH ayudante crean y editan cuadrillas: decisión del equipo del 2026-12-01, porque en el prototipo las cuadrillas son catálogo del ERP y nadie las administra en el módulo; HR-020); la celda GER de `hr_worker_groups` la cambia HR-020 (de V C E a V), no este spec; `hr_payroll` queda RH V C E (montos y cierre, HR-040) y DIR V A; `hr_incentives` queda SUP/GER V C (proponen la letra el jueves), RH V C E sin cambio (define la letra en la captura de Oficina y en la captura general el día de incentivo), y DIR V; RH-A y REV sin celdas (el Revisor ve y confirma la letra en Revisión de incidencias con `hr_payroll_review`, regla de la letra). REV no tiene celdas en ninguna vista existente de RH: su menú es solo Revisión de incidencias y Bitácora (prototipo router.js NAV).
- RH ayudante edita trabajadores sin montos (prototipo workers.js: perfil completo sin montos; assignment.js: "La forma de pago y el sueldo los revisa RH jefe"): el formulario de edición no muestra `weekly_salary` ni `employee_code` ("No. de cuenta bancaria", que es donde el ERP guarda la cuenta del trabajador) a quien no tiene `hr_amounts.view`, y en `WorkerController::update()` las reglas de los dos pasan a `exclude` para ese usuario, así que se conservan los valores guardados. `payment_type` (esquema de pago) no es un monto: RH ayudante lo ve y lo edita. Para quien sí tiene `hr_amounts.view` la validación sigue igual.
- Permiso `hr_amounts.view`: el seeder solo crea permisos de las vistas de la matriz, así que se declara la vista `hr_amounts` (label "RRHH: Montos (sueldos, nómina, préstamos, cuentas)", status new, sin pantalla ni rutas) con celdas RH V, DIR V y ADM con todas las acciones. Toda vista de RH que muestre sueldo semanal, importes de nómina, recibos, préstamos, caja de ahorro, descuentos fijos, cuenta bancaria, forma de pago o beneficiarios lo pregunta con `@can` en la vista y lo valida en el controller cuando la respuesta trae esos datos (exportaciones incluidas).
- Letra del incentivo (A, B, C, D, N/A): la ve quien tiene `hr_incentives.view` o `hr_payroll_review.view`; los demás (RH ayudante) no la ven en captura, perfil, revisión ni bitácora (prototipo `seeIncentives` = Supervisor, Gerente, RH jefe, Revisor y Dirección).
- Sueldo en el perfil y celdas `hidden`: `WorkerController::show()` (línea 174) deja de usar `AccessMatrix::hidesField($user, 'hr_workers', 'salary')` y pregunta `can('hr_amounts.view')`. Se quita `hidden => ['salary']` de las celdas GER y SUP de `hr_workers` y se buscan los demás usos de `hidesField` en vistas de RH para pasarlos al permiso. `hidesField` sigue existiendo para otros módulos.
- Exportar trabajadores (`WorkerController::export`, `WorkerExport`): sigue pidiendo alcance completo de `hr_workers`, así que RH ayudante exporta. Sin `hr_amounts.view` el Excel omite las columnas "No. de cuenta bancaria" y "Sueldo semanal"; con el permiso sale igual que hoy. (El prototipo no tiene esta exportación; se aplica la misma regla de montos.)
- Borrar trabajadores y cuadrillas: las rutas `workers.destroy` y `worker-groups.destroy` dejan de usar `.update` y piden `hr_workers.cancel` y `hr_worker_groups.cancel`. Se agrega X a las celdas RH (y ADM ya la tiene), así RH jefe conserva borrar; RH ayudante no la recibe y el botón de borrar no se le muestra (en el prototipo no se borran trabajadores ni cuadrillas). Es una excepción al criterio de la Fase 2 "borrar sin X usa editar" solo para estas dos vistas y se anota en docs/roles-permissions-matrix.md.
- Las entradas de bitácora con importes (tipos de NotificationService: WorkerLoan, SavingsMovement, StandingDeduction, WorkerPayoutMethod, Payee, PayrollEntry, PayrollAdjustment, PayrollPeriod con autorización) solo se listan a quien tiene `hr_amounts.view`; las de tipo Incentive, a quien ve la letra (regla anterior) (ver HR-047).
- Menú de Recursos Humanos por rol (orden del prototipo, router.js NAV): SUP y GER: Asistencias, Solicitud de personal, Mis trabajadores. RH: Bandeja de personal, Asistencias, Incongruencias, Controles semanales, Trabajadores, Nómina de RH jefe, Préstamos y caja de ahorro, Por persona, Costos, Autorización de dispersión (solo lectura, con `hr_payroll.view`), Altas y bajas, Integridad, Configuración de nómina, Bitácora. RH-A: Bandeja de personal, Asistencias, Incongruencias, Controles semanales, Trabajadores, Altas y bajas, Bitácora. REV: Revisión de incidencias, Bitácora. DIR: Autorización de dispersión, Por persona, Costos, Préstamos (consulta), Altas y bajas, Integridad, Bitácora.
- Cada vista nueva se registra en `database/data/access_matrix.php` dentro de este spec (con sus celdas), aunque su pantalla llegue en el spec que la crea; así el seeder deja listos los permisos y cada spec solo agrega rutas con `permission:`.
- La sección "RH v6" de docs/roles-permissions-matrix.md documenta la tabla anterior y el historial de cambios con fecha.

## 5. Validaciones

| Campo | Regla |
|---|---|
| `weekly_salary (WorkerController::update)` | required\|numeric\|min:0 con `hr_amounts.view`; exclude sin ese permiso (se conserva el valor guardado) |
| `employee_code (WorkerController::update)` | validación actual con `hr_amounts.view`; exclude sin ese permiso (se conserva el valor guardado) |

## 6. Excepciones a los docs

_Ninguna. Aplican todos los docs listados en la sección 0._

## 7. Preguntas abiertas

- [x] ¿Los nombres de rol `RH Ayudante` y `Revisor de Nómina` son los definitivos para el Excel de la matriz? ¿Qué usuarios reales los reciben? → **Sí: siguen las etiquetas del prototipo ("RH ayudante", "Revisor de nómina", store.js ROLE_LABELS) con el estilo de los roles actuales (`Gerente de Proyecto`, `Almacén Autoriza`). Los usuarios los asigna admin a mano (Fuera de alcance).**
- [x] ¿Gerente de proyecto también aprueba descansos, vacaciones o salidas de su gente, o solo los propone como el Supervisor? (en el prototipo solo propone) → **Solo propone, igual que el Supervisor. En el prototipo el Gerente no tiene Bandeja de personal (router.js NAV) y aprobar descansos, vacaciones, salidas y HE fuera de plazo es del permiso `hrInbox` (RH jefe y RH ayudante).**
- [x] ¿El Revisor de nómina es una persona de RH, de Contraloría o externa? Si es de RH, ¿se le da también RH ayudante? → **Es un perfil propio, sin roles de RH: en el prototipo el Revisor no es rol de RH (`HR_ROLES` = RH jefe y RH ayudante) y solo ve Revisión de incidencias y Bitácora. No se le da RH Ayudante, para que quien captura no sea quien revisa. El área de la persona no cambia sus permisos.**
- [x] ¿Dirección puede ver Préstamos y caja de ahorro solo en consulta (prototipo) o también registrar? → **Solo consulta: en el prototipo `viewLoans` = RH jefe y Dirección, `editLoans` = solo RH jefe (loans.js: "RH jefe registers; Dirección consults").**

## 8. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

**Además, fuera de alcance en este spec:**

- Crear las pantallas de las vistas nuevas (cada una llega en su spec).
- Migrar usuarios reales a los roles nuevos (lo hace admin a mano).

## 9. Orden de implementación

1. Lógica de la regla en el punto de aplicación
2. Tratamiento de datos históricos
3. Ajustes en vistas/mensajes

## 10. Criterios de aceptación

- [ ] La regla nueva se aplica en un service existente: Se agregan los roles `RH Ayudante` y `Revisor de Nómina` y las vistas nuevas de la tabla de Reglas. Ver montos se concentra en el permiso `hr_amounts.view` (RH jefe, Dirección, admin) y la letra del incentivo en `hr_incentives.view` o `hr_payroll_review.view` (todos salvo RH ayudante). Las vistas de RH preguntan por esos dos permisos en lugar de repetir campos ocultos por celda.
- [ ] Caso: RH ayudante abre el perfil de un trabajador con préstamo: no ve sueldo, cuenta, forma de pago, préstamos, descuentos, recibos ni incentivos (demo D6-22).
- [ ] Caso: RH ayudante no ve en el menú Nómina de RH jefe, Préstamos, Costos, Autorización, Por persona, Integridad ni Configuración de nómina (D6-22).
- [ ] Caso: El Revisor solo ve Revisión de incidencias y Bitácora; en ninguna aparece un importe (D6-26, D6-36).
- [ ] Caso: Supervisor y Gerente ven en su perfil reducido NSS, CURP, documentos y DC3, sin sueldo ni cuenta (D6-08).
- [ ] Caso: Dirección ve montos en todas las vistas de RH y no tiene botones de edición, salvo autorizar y devolver la dispersión.
- [ ] Caso: RH jefe captura la Oficina el jueves y define el incentivo N/A de su personal; en la captura general también define la letra el día de incentivo (prototipo attendance.js: columna de incentivo con `seeIncentives`).
- [ ] Caso: RH ayudante edita los datos de un trabajador: el formulario no muestra el sueldo semanal ni el No. de cuenta bancaria y, al guardar, ninguno cambia.
- [ ] Caso: RH ayudante registra una baja desde el perfil y desde Salidas de Obra → Registrar baja… (D6-12).
- [ ] Caso: RH ayudante crea una cuadrilla y agrega integrantes.
- [ ] Caso: RH ayudante exporta trabajadores: el Excel no trae las columnas Sueldo semanal ni No. de cuenta bancaria; RH jefe las recibe completas.
- [ ] Caso: RH ayudante no ve el botón de borrar trabajador ni cuadrilla y la ruta responde 403; RH jefe sí puede borrar.
- [ ] Caso: El Revisor no ve en el menú Asistencias ni Incentivos, pero ve y cambia la letra en Revisión de incidencias.
- [ ] Datos históricos: Sin cambios sobre datos. Los usuarios actuales con `Recursos Humanos` quedan como RH jefe. admin decide quién pasa a RH ayudante o Revisor.
- [ ] Permanece igual: Las rutas y permisos `hr_*` existentes y lo que hoy puede hacer cada rol en las vistas actuales: este spec solo agrega celdas y acciones; ningún rol pierde un permiso que ya tiene (excepciones: la celda GER de `hr_worker_groups`, que retira HR-020, y lo que retira HR-049, como la vista `hr_piecework`).
- [ ] Permanece igual: Gerente y Supervisor siguen sin ver sueldos ni recibos.
- [ ] Permanece igual: Dirección sigue autorizando la nómina con `hr_payroll.authorize`; admin también autoriza (decisión 2026-11-10).
- [ ] Permanece igual: El alcance `assigned_works` y `HasAccessScope`.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-016]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
