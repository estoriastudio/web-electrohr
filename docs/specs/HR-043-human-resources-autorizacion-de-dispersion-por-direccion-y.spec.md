---
spec_id: HR-043
type: ext-fields
title: Autorización de dispersión por Dirección y Excel para el banco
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

# HR-043 · Recursos Humanos — Autorización de dispersión por Dirección y Excel para el banco

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** C1 · Cambio de campos

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`

## 1. Propósito

Que Dirección autorice la dispersión de la semana viendo lo que importa (totales por Proyecto y por Gerente, comparación con las 4 semanas anteriores, cambios de RH después de la revisión y préstamos que se dispersan), devuelva un Proyecto a RH jefe con comentario si algo no cuadra, y al autorizar descargue el Excel para el banco con Nombre, Importe y Cuenta (y una hoja aparte para efectivo). Lo autorizado queda congelado: el Excel se puede volver a descargar igual aunque después cambie la forma de pago de alguien.

## 2. Módulo afectado

- **Módulo:** Recursos Humanos
- **Controllers:** `AttendanceDayReleaseController`, `WorkerOvertimeController`, `LateOvertimeRequestController`, `RestRequestController`, `PayrollSettingController`, `WorkerAssignmentController`, `AttendanceCorrectionController`, `WorkerReleaseRequestController`, `StaffRequestController`, `WorkerController`, `WorkerFileController`, `WorkerDc3Controller`, `WorkerTerminationController`, `WorkerGroupController`, `WorkerVacationController`, `PositionCategoryController`, `PayrollPeriodController`
- **Modelos:** `AttendanceDayRelease` (`attendance_day_releases`), `WorkerOvertime` (`worker_overtimes`), `LateOvertimeRequest` (`late_overtime_requests`), `RestRequest` (`rest_requests`), `PayrollSetting` (`payroll_settings`), `WorkerAssignment` (`worker_assignments`), `AttendanceCorrection` (`attendance_corrections`), `WorkerReleaseRequest` (`worker_release_requests`), `StaffRequest` (`staff_requests`), `Worker` (`workers`), `WorkerFile` (`worker_files`), `WorkerDc3` (`worker_dc3s`), `WorkerTermination` (`worker_terminations`), `WorkerGroup` (`worker_groups`), `WorkerVacation` (`worker_vacations`), `PositionCategory` (`position_categories`), `PayrollPeriod` (`payroll_periods`), `StaffRequestLine` (`staff_request_lines`), `AttendanceUnlock` (`attendance_unlocks`), `WorkerSupport` (`worker_supports`), `AttendanceBulkCapture` (`attendance_bulk_captures`), `OvertimeDayRelease` (`overtime_day_releases`), `Incentive` (`incentives`)
- **Usa Livewire:** no

**Comportamiento actual**

payroll_periods tiene status open, closed, authorized y paid; Dirección autoriza con `hr_payroll.authorize` (Fase 4, guarda authorized_by y authorized_at) y RH marca pagada. Después de HR-049 ya no hay botón "Cerrar periodo" y, con HR-039 y HR-040, los periodos se crean solos y se cierran por Proyecto. La Bandeja de Dirección lista nóminas cerradas por autorizar. No hay Excel de dispersión ni detalle de cambios.

**Archivos que se tocan**

- database/migrations/xxxx_add_dispersion_to_payroll_periods.php
- app/Models/PayrollPeriod.php
- app/Http/Controllers/PayrollPeriodController.php (authorizePayroll, vista de autorización, exportaciones)
- app/Exports/PayrollDispersionExport.php (nuevo, maatwebsite/excel)
- resources/views/human_resources/payroll-periods/authorization.blade.php
- app/Http/Controllers/DirectionInboxController.php (enlace)
- app/Http/Controllers/WorkerController.php (recibos)

**Debe permanecer igual**

- Los estatus del periodo y "Marcar como pagada" (RH) después de autorizar.
- Dirección y admin autorizan con `hr_payroll.authorize`.
- La Bandeja de Dirección sigue listando las nóminas por autorizar.

**Riesgos**

- Autorizar con una persona sin forma de pago: su línea va a "problemas", no se pierde; el resumen lo muestra antes de confirmar.

## 3. Cambios de campos

Tabla: `payroll_periods`

| Acción | Columna | Tipo | Null | Ocultar en | Notas |
|---|---|---|---|---|---|
| Agregar | `authorized_amount` | decimal(10,2) | sí | — | Suma de los Proyectos cerrados al autorizar. |
| Agregar | `loans_amount` | decimal(10,2) | sí | — | Préstamos que se dispersan en el periodo. |
| Agregar | `dispersion` | json | sí | — | Líneas congeladas al autorizar: bank [{worker_id, name, account, amount, concept}], cash [...], problems [... con motivo]. |
| Agregar | `dispersion_checksum` | string | sí | — | Suma de verificación de las líneas (cantidad + importes + cuentas). |

## 4. Registros existentes

- **Estrategia:** columnas nullable, sin rellenar

## 5. Impacto

- [ ] Validación store/update
- [ ] Formularios crear/editar
- [x] Columnas del listado
- [ ] Filtros del listado
- [x] Vista de detalle
- [x] Plantilla de importación/exportación

## 6. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-016, HR-036, HR-037, HR-039, HR-040, HR-041 y HR-042. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- Pantalla "Autorización de dispersión" (Dirección y admin; RH jefe en solo lectura): abre en el periodo más antiguo sin autorizar (D6-33). Muestra por Proyecto estatus ("En revisión del Revisor", "Revisado: con RH jefe", "Cerrado por RH" con quién y cuándo, "Devuelto a RH jefe" con el comentario), personas, Obras revisadas, propuesto, diferencia y total; totales por Gerente; comparación con las 4 semanas anteriores (variación en % y en rojo si es 10 % o más; solo con periodos de este flujo: un periodo sin datos se muestra "—", como el prototipo cuando no hay histórico, approval.js:18-31); "Cambios después de la revisión" (HR-039); "Préstamos que se dispersan este periodo" (persona, a quién, cuenta, importe); aviso de pago anticipado (HR-041).
- Devolver Proyecto (Dirección, comentario obligatorio): reabre el Proyecto como en HR-040 (reversas incluidas) y guarda returned_*. RH jefe lo cierra de nuevo.
- Estatus del periodo con el flujo nuevo (prototipo `periodSummary`: se autoriza cuando todos los Proyectos con gente están cerrados por RH): `payroll_periods.status` pasa solo a closed cuando todos sus Proyectos con gente quedan cerrados (HR-040) y regresa a open si uno se reabre o Dirección lo devuelve. El botón manual "Cerrar periodo" ya no existe (lo retiró HR-049). Así la Bandeja de Dirección sigue listando las nóminas cerradas por autorizar.
- "Autorizar dispersión" se habilita solo si todos los Proyectos con gente están cerrados por RH y todas sus Obras revisadas; si no, el botón está deshabilitado con su razón (ej. "Proyecto Microsoft devuelto a RH jefe") (prototipo: `periodSummary`).
- Al autorizar (prototipo: `authorizePeriod`, `dispersionRows`, V6.12): por persona con salario final positivo (sumado entre Proyectos) una línea según su forma de pago (HR-036): efectivo → hoja Efectivo; sin forma de pago o sin cuenta → problemas con su motivo; las demás → banco. Un salario final negativo va a problemas. Por cada préstamo del periodo, una línea "Préstamo {id}" con el mismo criterio. Se guardan dispersion, dispersion_checksum, authorized_amount, loans_amount, status authorized y authorized_*.
- Excel de dispersión (maatwebsite/excel): hoja "Dispersión" con Nombre (titular de la cuenta), Importe y Cuenta completa; hoja "Efectivo" con Nombre, Importe y Concepto si hay efectivo. Se genera siempre desde dispersion congelada. Banco + efectivo + problemas = autorizado + préstamos (D6-33).
- Exportaciones CSV: "Resumen de autorización" (Periodo, Proyecto, Gerente, Estatus, Trabajadores, Obras revisadas, Salario propuesto, Diferencia, Total; totales y quién autorizó) y "Prenómina fiscal" (una línea por persona: periodo, NSS, CURP, nombre, cargo, sueldo base, percepción días, HE, incentivo, reembolsos, devolución de caja, ajustes y su concepto, deducción préstamo, material, pensión, Infonavit, caja de ahorro, otras y su concepto, propuesto, diferencia, final, Proyectos).
- Recibos de nómina: en el perfil (con `hr_amounts.view`), un recibo PDF por periodo autorizado con lo que la persona cobró en todos sus Proyectos (D6-23). (El recibo anterior de payroll_lines lo retiró HR-049.)
- Aviso a Dirección: "El periodo {periodo} está listo para autorizar la dispersión." Un punto de verificación de integridad (HR-048) se puede correr antes de autorizar.

## 7. Validaciones

| Campo | Regla |
|---|---|
| `returned_comment` | required al devolver\|string\|max:1000 |

## 8. Excepciones a los docs

_Ninguna. Aplican todos los docs listados en la sección 0._

## 9. Preguntas abiertas

- [x] ¿El banco necesita un layout específico (columnas, orden, formato de CLABE) además de Nombre, Importe y Cuenta? → **No: el layout es el del prototipo, hoja "Dispersión" con Nombre, Importe y Cuenta y hoja "Efectivo" con Nombre, Importe y Concepto (V6.12, approval.js:67-74; demo D6-33).**
- [x] ¿La prenómina fiscal se entrega a un sistema (NOI, CONTPAQi)? El prototipo deja un layout neutro. → **Se entrega el layout neutro del prototipo, documentado columna por columna (approval.js `exportFiscal`: "pending confirmation with the fiscal payroll system"). Adaptarlo a NOI o CONTPAQi sería un spec aparte.**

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
- [ ] El listado muestra las columnas nuevas.
- [ ] El detalle muestra los campos nuevos.
- [ ] La plantilla de importación/exportación incluye los campos nuevos.
- [ ] Permanece igual: Los estatus del periodo y "Marcar como pagada" (RH) después de autorizar.
- [ ] Permanece igual: Dirección y admin autorizan con `hr_payroll.authorize`.
- [ ] Permanece igual: La Bandeja de Dirección sigue listando las nóminas por autorizar.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-043]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
