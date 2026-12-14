---
spec_id: HR-031
type: ext-fields
title: DC3 con vigencia y Mis trabajadores para Obra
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

# HR-031 · Recursos Humanos — DC3 con vigencia y Mis trabajadores para Obra

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** C1 · Cambio de campos

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`

## 1. Propósito

Que el Supervisor y el Gerente tengan a la mano lo que les piden en obra: la lista de su gente con NSS y CURP, un perfil reducido (sin sueldo, cuenta, forma de pago, préstamos, descuentos ni recibos), la documentación del expediente y las constancias DC3 con su vigencia, y un PDF con las DC3 de todo su personal. Hoy una DC3 solo tiene etiqueta y archivo.

## 2. Módulo afectado

- **Módulo:** Recursos Humanos
- **Controllers:** `WorkerController`, `WorkerFileController`, `WorkerDc3Controller`, `WorkerTerminationController`, `WorkerGroupController`, `WorkerAttendanceController`, `IncentiveController`, `WorkerVacationController`, `PositionCategoryController`, `PayrollPeriodController`, `PayrollLineController`, `PayrollCostReportController`, `PayrollFieldReportController`, `PieceworkWeeklyEntryController`
- **Modelos:** `Worker` (`workers`), `WorkerFile` (`worker_files`), `WorkerDc3` (`worker_dc3s`), `WorkerTermination` (`worker_terminations`), `WorkerGroup` (`worker_groups`), `WorkerAttendance` (`worker_attendances`), `Incentive` (`incentives`), `WorkerVacation` (`worker_vacations`), `PositionCategory` (`position_categories`), `PayrollPeriod` (`payroll_periods`), `PayrollLine` (`payroll_lines`), `PieceworkWeeklyEntry` (`piecework_weekly_entries`), `PayrollLineExtraPayment` (`payroll_line_extra_payments`), `PieceworkDailyAmount` (`piecework_daily_amounts`)
- **Usa Livewire:** no

**Comportamiento actual**

`worker_dc3s`: worker_id, label, file_path. Gerente y Supervisor ven trabajadores de sus obras en el listado de Trabajadores y descargan expediente y DC3; no ven sueldo ni recibos (Fase 2).

**Archivos que se tocan**

- database/migrations/xxxx_add_validity_to_worker_dc3s.php
- app/Models/WorkerDc3.php
- app/Http/Controllers/WorkerDc3Controller.php
- app/Http/Controllers/WorkerController.php (Mis trabajadores y PDF de DC3)
- resources/views/human_resources/workers/

**Debe permanecer igual**

- Subir, descargar y borrar DC3 como hoy.
- Gerente y Supervisor siguen sin ver montos (HR-016).

**Riesgos**

- _(ninguno)_

## 3. Cambios de campos

Tabla: `worker_dc3s`

| Acción | Columna | Tipo | Null | Ocultar en | Notas |
|---|---|---|---|---|---|
| Agregar | `course` | string | sí | — | Nombre del curso (ej. "Trabajos en altura"). |
| Agregar | `area` | string | sí | — | Norma o área (ej. NOM-009-STPS). |
| Agregar | `issued_at` | date | sí | — |  |
| Agregar | `valid_until` | date | sí | — | Vencida si es anterior a hoy. |
| Agregar | `hours` | unsignedInteger | sí | — |  |
| Agregar | `provider` | string | sí | — | Agente capacitador. |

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

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-016, HR-019, HR-022, HR-027 y HR-028. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- "Mis trabajadores" (Supervisor y Gerente): personas con asignación vigente en sus Obras, con NSS, CURP, cargo, cuadrilla y Obra; resumen por Obra si tiene varias. Selección (personas o "Seleccionar cuadrilla") con acciones "Solicitar vacaciones (N)…" (HR-028), "Proponer descanso…" (HR-027) y "Ya no está en mi Obra…" (HR-022).
- Perfil reducido para quien no tiene `hr_amounts.view`: resumen laboral, datos personales y contacto de emergencia, historial de cuadrillas y Obras, expediente ("N de 11 documentos disponibles"), DC3, vacaciones (días tomados en el año) y descansos. No muestra sueldo, cuenta, forma de pago, préstamos, descuentos, caja de ahorro ni recibos (D6-08).
- DC3 vigente o vencida: si valid_until < hoy se muestra "vencida el dd/mm/aaaa" en rojo; si no, "vigente hasta dd/mm/aaaa" (prototipo: `dc3Valid`, workers.js:31 y 335; demo D6-08). No hay estado "por vencer".
- "DC3 de mi personal (PDF)": un solo PDF con una o más páginas por cada DC3 de las personas filtradas en la lista, como el prototipo, que pone una página por constancia (workers.js:143, `dc3Page`). Los archivos PDF se agregan con FPDI (setasign/fpdi) y los JPG o PNG como una página con la imagen (FPDF, ya instalado). Si una DC3 no tiene archivo o no se puede leer, se omite y se lista en una página final.
- Expediente: los 11 tipos de documento del prototipo (INE, Acta de nacimiento, Comprobante de domicilio, Comprobante NSS, Licencia, Constancia fiscal, Certificado médico, Currículum, INE contacto de emergencia; opcionales Título y Cédula profesional) ya existen en WorkerFile; el perfil muestra cuáles faltan.
- "DC3 de mi personal (CSV)": junto al PDF, una exportación de las personas filtradas con una fila por DC3 y las columnas Obra, NSS, Trabajador, Puesto, Curso, Área temática, Horas, Fecha, Vigencia, Vigente (Sí/No) y Agente capacitador (prototipo workers.js:144-147).
- "Descargar documentación (PDF)" en el perfil (también en el reducido): un solo PDF con todos los documentos entregados del expediente, uno o más por documento, uniendo PDF e imágenes igual que el PDF de DC3. Los documentos pendientes no se incluyen (prototipo workers.js:286 y 376; demo D6-08).

## 7. Validaciones

| Campo | Regla |
|---|---|
| `course` | required en altas nuevas\|string\|max:255 |
| `valid_until` | nullable\|date\|after_or_equal:issued_at |
| `hours` | nullable\|integer\|min:1 |

## 8. Excepciones a los docs

_Ninguna. Aplican todos los docs listados en la sección 0._

## 9. Preguntas abiertas

- [x] ¿Con cuántos días de anticipación se avisa que una DC3 está por vencer? (este spec propone 30) → **No hay aviso de "por vencer": el prototipo solo distingue vigente y vencida (`dc3Valid`: validUntil ≥ hoy; D6-08 "vencida el 31/08/2026").**

## 10. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

## 11. Orden de implementación

1. Migración nueva
2. Modelo: fillable y casts
3. Validación en store/update
4. Vistas afectadas

## 12. Criterios de aceptación

- [ ] Se agrega una migración nueva sobre `worker_dc3s`; no se edita ninguna migración existente.
- [ ] Las columnas nuevas son nullable; los registros existentes quedan en NULL sin error.
- [ ] El modelo actualiza `$fillable` y `$casts` con las columnas nuevas.
- [ ] store/update validan las columnas nuevas (nullable declarado explícitamente).
- [ ] Los formularios de crear y editar incluyen los campos nuevos.
- [ ] El listado muestra las columnas nuevas.
- [ ] El detalle muestra los campos nuevos.
- [ ] Permanece igual: Subir, descargar y borrar DC3 como hoy.
- [ ] Permanece igual: Gerente y Supervisor siguen sin ver montos (HR-016).
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-031]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
