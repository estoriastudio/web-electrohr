---
spec_id: HR-039
type: new-module
variant: workflow
title: Nómina por Proyecto: cálculo y revisión de incidencias del Revisor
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

# HR-039 · Recursos Humanos — Nómina por Proyecto: cálculo y revisión de incidencias del Revisor

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** Módulo nuevo (CRUD + Workflow)

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`
- `docs/livewire-conventions.md`

## 1. Propósito

Calcular la nómina semanal por Proyecto a partir de la captura diaria y separarla en dos etapas. Primero el Revisor de nómina revisa, sin ver montos, la incidencia de cada día, las horas extra de cada día, las horas aprobadas y la letra del incentivo, Obra por Obra, y pulsa "Revisar Proyecto". Después RH jefe pone montos y cierra (HR-040) y Dirección autoriza (HR-043). Este spec crea los modelos y el servicio de cálculo que usan las tres etapas y la pantalla del Revisor.

**Flujo de interacción**

1. Viernes desde las 10:00 (cuando cierran las HE del jueves), el Revisor abre Revisión de incidencias: periodo (viernes a jueves), Proyecto, Obra, cuadrilla y búsqueda.
2. Ve por persona cada día del periodo (incidencia, HE del día, marca de corrección pendiente o día sin captura), HE registradas, HE fuera de plazo, HE aprobadas (editable) e incentivo propuesto (editable). Ningún importe.
3. Marca cada Obra como "Revisada". Con todas las Obras con gente revisadas, "Revisar Proyecto" lo manda a RH jefe.
4. Exporta CSV de lo que ve (sin montos).

## 2. Modelos

### PayrollProject — tabla `payroll_projects`

auditable: sí · soft_deletes: no

| Columna | Tipo | Null | Notas |
|---|---|---|---|
| `payroll_period_id` | foreignId | no | Único junto con project_id. |
| `project_id` | foreignId | no | Proyecto (incluye el Proyecto Oficina). |
| `status` | string | no | open \| reviewed \| closed. Default open. |
| `sites_reviewed` | json | sí | {project_work_id: {by, at}} de las Obras marcadas por el Revisor. |
| `review_snapshot` | json | sí | Por persona: incidencia de cada día, HE por día y letra al revisar. Base de "Cambios después de la revisión". |
| `reviewed_by_user_id` | foreignId | sí |  |
| `reviewed_at` | timestamp | sí |  |
| `closed_by_user_id` | foreignId | sí | RH jefe que cerró (HR-040). |
| `closed_at` | timestamp | sí |  |
| `frozen_total` | decimal(10,2) | sí | Total al cerrar. |
| `returned_comment` | text | sí | Comentario de Dirección al devolver (HR-043). |
| `returned_by_user_id` | foreignId | sí |  |
| `returned_at` | timestamp | sí |  |

Relaciones:
- `belongsTo` → PayrollPeriod (`payroll_period_id`)
- `belongsTo` → Project (`project_id`)
- `hasMany` → PayrollEntry

### PayrollEntry — tabla `payroll_entries` · detalle de PayrollProject (sin pantalla propia)

auditable: no · soft_deletes: no

| Columna | Tipo | Null | Notas |
|---|---|---|---|
| `payroll_project_id` | foreignId | no | Único junto con worker_id. |
| `worker_id` | foreignId | no |  |
| `overtime_approved_hours` | decimal(10,2) | sí | Null = automático (registradas − fuera de plazo). Las de fuera de plazo siempre se suman. |
| `incentive_letter` | string | sí | Letra elegida por el Revisor (A, B, C, D, NA). Null = la propuesta en obra. |
| `overtime_rate` | decimal(10,2) | sí | Valor de la hora (RH jefe). Null = sugerido. |
| `day_amounts` | json | sí | {fecha: importe} de días con valor editable (Descanso, Vacaciones, Libranza) que RH jefe cambió. |
| `final_amount` | decimal(10,2) | sí | Salario final escrito por RH jefe. Null = el propuesto. |
| `final_base` | decimal(10,2) | sí | Propuesto cuando se escribió el final (para avisar si cambió después). |
| `final_reason` | text | sí | Obligatorio si la diferencia pasa de $50. |
| `frozen_row` | json | sí | Fila completa calculada al cerrar. |
| `adjusted_amount` | decimal(10,2) | no | Default 0. Ajustes automáticos ya generados por cambios después del cierre (HR-042). |

Relaciones:
- `belongsTo` → PayrollProject (`payroll_project_id`)
- `belongsTo` → Worker (`worker_id`)

### PayrollWorkerDeduction — tabla `payroll_worker_deductions` · detalle de PayrollProject (sin pantalla propia)

auditable: no · soft_deletes: no

| Columna | Tipo | Null | Notas |
|---|---|---|---|
| `payroll_period_id` | foreignId | no | Único junto con worker_id. Se captura una vez por persona y periodo (en su Proyecto principal). |
| `worker_id` | foreignId | no |  |
| `reimbursement` | decimal(10,2) | no | Default 0. Reembolso o extra. |
| `reimbursement_concept` | string | sí | Obligatorio si hay reembolso. |
| `material` | decimal(10,2) | no | Default 0. Descuento por material. |
| `loan` | decimal(10,2) | sí | Null = automático (HR-037). |
| `alimony` | decimal(10,2) | sí | Null = automático (HR-038). |
| `infonavit` | decimal(10,2) | sí | Null = automático (HR-038). |
| `savings` | decimal(10,2) | sí | Null = automático (HR-038). |
| `other` | decimal(10,2) | no | Default 0. |
| `other_concept` | string | sí | Obligatorio si hay otro descuento. |

Relaciones:
- `belongsTo` → PayrollPeriod (`payroll_period_id`)
- `belongsTo` → Worker (`worker_id`)

### WorkerSalary — tabla `worker_salaries`

auditable: no · soft_deletes: no

| Columna | Tipo | Null | Notas |
|---|---|---|---|
| `worker_id` | foreignId | no | FK a workers; único junto con `effective_period_start`. |
| `effective_period_start` | date | no | Viernes a partir del cual aplica el sueldo. |
| `weekly_salary` | decimal(10,2) | no | Sueldo semanal en pesos. |

Relación: `belongsTo` → Worker (`worker_id`).

Todas las claves foráneas nuevas de los cuatro modelos usan `RESTRICT`. Se retira el archivo vacío duplicado `2026_12_02_214741_create_payroll_entries_table.php`; se conservan las migraciones originales no vacías y se completan sus tablas en una migración nueva.

## 3. Rutas

- **Prefijo:** `/human_resources/payroll-projects`
- **Nombres de ruta:** `human_resources.payroll-projects.*`
- **Middleware:** `auth + permission:hr_payroll_review.{view|update|authorize} (Revisor) · hr_payroll.view (RH, DIR)`

## 4. Vistas

Carpeta: `resources/views/human_resources/payroll-projects` · layout: `layouts.app`

| Vista | Render | Comportamiento |
|---|---|---|
| `index.blade.php` | Blade + Livewire | Revisión de incidencias (Revisor): filtros; por Obra, estado "Revisada por X" o casilla para marcarla; tabla por persona con un día por columna (incidencia abreviada, HE del día, festivos marcados, días de otro Proyecto en gris, "Sin captura" en rojo, corrección pendiente marcada), HE registradas, fuera de plazo y aprobadas (editable) e incentivo (editable; N/A forzado si tiene HE aprobadas); botón "Revisar Proyecto" deshabilitado con su razón. Sin columnas de importes, tampoco en el CSV. |
| `show.blade.php` | Blade | Resumen de un Proyecto en un periodo: estatus, quién revisó y cuándo, Obras revisadas y, desde la revisión, "Cambios después de la revisión". |

**Búsqueda / filtros:** Periodo, Proyecto, Obra, cuadrilla y nombre

## 5. Estatus y transiciones

| Valor | Etiqueta | Puede pasar a |
|---|---|---|
| `open` | En revisión | reviewed (Revisor: periodo terminado y todas las Obras con gente revisadas) |
| `reviewed` | Revisado: con RH jefe | closed (RH jefe, HR-040) · open (RH jefe lo regresa al Revisor con motivo) |
| `closed` | Cerrado por RH | reviewed (RH jefe reabre, o Dirección lo devuelve con comentario; HR-043) |

## 6. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-016, HR-018, HR-019, HR-023, HR-024, HR-025, HR-026, HR-027, HR-028, HR-036, HR-037 y HR-038. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- Periodo = viernes a jueves (como hoy en PayrollPeriod). La fila de payroll_periods y las de payroll_projects se crean solas la primera vez que se consultan (ya no se crean a mano; HR-049 retiró la creación manual). La pantalla "Revisión de incidencias" sustituye a `payroll-periods.index`: se retiran esa ruta, `PayrollPeriodController::index` y la vista `human_resources/payroll-periods/index.blade.php`, y su entrada del menú apunta a `human_resources.payroll-projects.index`. Las acciones que quedan (`authorize`, `mark-paid`) redirigen ahí hasta que HR-043 las lleve a su pantalla de autorización.
- Festivos: lista de referencia `holidays` (fecha → nombre) en config/payroll.php, con los días de descanso obligatorio del año, igual que la lista fija del prototipo (seed-common.js HOLIDAYS). En la revisión del Revisor y en la Nómina de RH jefe el encabezado de ese día muestra ★ con el nombre. No cambia el valor del día ni bloquea nada; si aplica un pago extra, RH jefe lo pone (prototipo: "the pay is set by RH jefe").
- Personas de un Proyecto en un periodo: con algún registro no anulado en Obras del Proyecto en los días del periodo, o con asignación al Proyecto que toca el periodo (prototipo: `projectWorkers`). Las fusionadas no cuentan. HR-042 conecta los importes de ajuste y las filas que solo existen por un ajuste; HR-039 no crea la tabla de ajustes.
- Proyecto principal de una persona en un periodo: el del último día pagado con incidencia; si no hay, el de su asignación al final del periodo. Descuentos, reembolsos, ajustes, préstamo y caja se aplican solo ahí (prototipo: `principalProject`).
- Valor de un día (prototipo: `dayValue`): diario = sueldo semanal ÷ 7 (sueldo vigente el primer día del periodo; un cambio de sueldo aplica desde el periodo siguiente). Falta = 0. Asistencia en domingo = semanal ÷ divisor + bono (HR-018, default ÷ 6 + $50). Libranza A/B/C = diario × su porcentaje (si está "por definir", 100 % con la nota "% por definir"). Los demás pagan el diario. Descanso, Vacaciones y Libranza pueden tener otro importe que escribe RH jefe (day_amounts).
- Días de la fila: un día con registro en otro Proyecto se muestra con el nombre de la Obra y vale 0 aquí; un día asignado sin captura es "Sin captura" (vale 0 y cuenta como faltante); días de vacaciones aprobadas, descanso aprobado o descanso rechazado cuentan aunque nadie los haya capturado (HR-024).
- Historial de sueldo: al arrancar se registra el valor actual de `workers.weekly_salary` con vigencia desde el viernes del periodo de arranque. No se crean valores para semanas anteriores ni se usa el sueldo actual como sustituto histórico. Las altas registran su primer sueldo desde el periodo de registro. Los cambios posteriores, incluidos los del perfil, importación y activación de altas en Obra, guardan el monto para el viernes siguiente; si se cambia varias veces antes de esa vigencia, prevalece el último valor. `workers.weekly_salary` conserva su uso como último valor capturado; nómina usa la última vigencia que no supere el inicio del periodo.
- Horas extra (prototipo: `computeRow`): registradas = HE del Proyecto en días pagados, incluidas las tardías aprobadas. El Revisor solo edita las ordinarias, con tope de registradas menos tardías. Aprobadas = overtime_approved_hours (o registradas − fuera de plazo) + fuera de plazo, sumadas una sola vez; valor sugerido de la hora = semanal ÷ 7 ÷ 8 × 2 (RH jefe puede cambiarlo); importe = aprobadas × valor.
- Incentivo (V6.3): letra propuesta en obra si su Obra es de este Proyecto; el Revisor puede cambiarla; si hay HE aprobadas la letra queda N/A. Importe = diario × días efectivamente trabajados (Asistencia, Descanso trabajado, Vacaciones trabajadas) × % de la letra (A 33, B 18, C 11, D 5, N/A 0).
- La captura guarda la Obra que propuso el incentivo en `incentives.project_work_id` (FK nullable a `project_works`, `RESTRICT`). Para propuestas previas sin Obra, se atribuye solo cuando la incidencia y la asignación del día coinciden en una Obra sin apoyo; en otro caso, la letra queda a criterio del Revisor.
- Salario propuesto = días + HE + incentivo + ajustes + reembolso + devolución de caja − material − pensión − Infonavit − otros − abono de préstamo − aportación a caja. Préstamo y caja automáticos nunca dejan el pago en negativo (el abono se reduce y se anota "el resto se recorre"). Salario final = el que escribe RH jefe o el propuesto; diferencia = final − propuesto.
- Fila incompleta (impide cerrar): "Descuento sin concepto", "Reembolso o extra sin descripción", "Falta motivo de la diferencia del salario final" (diferencia de más de $50). Un salario final negativo se anota.
- Revisar Proyecto (prototipo: `projectStatus`, `reviewProject`, D6-26): solo cuando el periodo terminó (a partir de la hora límite de HE del día siguiente al último día pagado: "El periodo aún no cierra: las HE del dd/mm se reciben hasta el dd/mm a las 10:00.") y todas las Obras del Proyecto con gente están revisadas ("Hay Obras pendientes de revisión."). Guarda review_snapshot, reviewed_* y status reviewed.
- Cambios después de la revisión (prototipo: `changesAfterReview`): compara el snapshot con lo vigente: incidencia por día (con quién la cambió y su motivo), HE por día (las de fuera de plazo dicen "HE fuera de plazo aprobada por RH") e incentivo. Lo ven RH jefe y Dirección (D6-27, D6-33).
- El cálculo vive en un servicio (`PayrollProjectCalculator`) que regresa la fila completa por persona; si el Proyecto está cerrado regresa frozen_row, salvo que se pida "en vivo" (para ajustes, HR-042). Se calcula con consultas agrupadas por periodo (sin N+1): con 300 personas la pantalla responde en menos de medio segundo (D6-37).
- Avisos al Revisor: "{periodo}: N Proyecto(s) por revisar (…)" y "RH regresó {Proyecto} ({periodo}) a revisión: {motivo}".

## 7. Validaciones

| Campo | Regla |
|---|---|
| `overtime_approved_hours` | nullable\|numeric\|min:0\|max:(registradas − fuera de plazo) |
| `incentive_letter` | nullable\|in:A,B,C,D,NA |

## 8. Excepciones a los docs

Estas reglas de este spec **sustituyen** a las de docs/ solo para este cambio:

- No hay create ni destroy: los periodos y Proyectos se crean solos al consultarse. El Revisor edita en el componente Livewire del index; las transiciones son rutas POST (`review`, `site-reviewed`).
- PayrollWorkerDeduction es de la persona en el periodo (no del Proyecto): lo edita RH jefe en HR-040 desde la fila de su Proyecto principal.

## 9. Preguntas abiertas

- [x] La nómina actual (payroll_lines y PayrollGenerationService) descuenta faltas con semanal × 4 ÷ 30 por día y paga comida por día; el prototipo paga cada día a semanal ÷ 7 y no tiene comida. ¿Se adopta la regla del prototipo y se retira la actual? → **Sí: la nómina nueva usa la regla del prototipo (`dayValue`, `computeRow`) y no paga comida (decisión del equipo 2026-12-01); si alguien la recibe, RH jefe la captura como "Reembolso / extra" con descripción. La nómina anterior (payroll_lines, PayrollGenerationService) ya la retiró HR-049.**
- [x] ¿Qué pasa con payroll_lines y sus recibos ya emitidos: se conservan como histórico de solo lectura? → **No hay histórico: el RH anterior no se usa (decisión del equipo 2026-12-01) y HR-049 retira payroll_lines con sus recibos. La comparación de 4 semanas de la autorización (HR-043) usa solo periodos de este flujo.**
- [x] ¿El destajo (piecework) entra en esta nómina por Proyecto o sigue aparte? → **No entra: el prototipo no tiene destajo y HR-049 lo retira (decisión del equipo 2026-12-01).**
- [x] Días festivos: el prototipo solo los marca en el calendario (★) y RH jefe decide el pago. ¿Se necesita un catálogo de festivos en el sistema? → **Solo como referencia: una lista `holidays` (fecha → nombre) en config/payroll.php, como la lista fija del prototipo (seed-common.js HOLIDAYS). Se muestra ★ con el nombre en el encabezado del día; no cambia el pago, que RH jefe pone si aplica.**

## 10. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

**Además, fuera de alcance en este spec:**

- Pantalla de RH jefe, cierre y reapertura (HR-040).
- Autorización y dispersión (HR-043).
- Timbrado o nómina fiscal (NOI, CONTPAQi).

## 11. Orden de implementación

1. Migraciones (en orden de FKs)
2. Modelos: fillable, casts, relaciones
3. Controller(s) y rutas en routes/web.php
4. Componentes Livewire
5. Vistas Blade y entrada en el menú de navegación

## 12. Criterios de aceptación

- [ ] `php artisan migrate` corre sin errores; las migraciones se crean en orden de dependencia de FKs.
- [ ] `PayrollProject` declara `$fillable`, `$casts` y las relaciones belongsTo(PayrollPeriod), belongsTo(Project), hasMany(PayrollEntry).
- [ ] `PayrollEntry` declara `$fillable`, `$casts` y las relaciones belongsTo(PayrollProject), belongsTo(Worker).
- [ ] `PayrollWorkerDeduction` declara `$fillable`, `$casts` y las relaciones belongsTo(PayrollPeriod), belongsTo(Worker).
- [ ] `WorkerSalary` conserva el sueldo vigente por viernes. Verificar altas, cambios desde el viernes siguiente, prevalencia del último cambio con igual vigencia y ausencia de sueldos anteriores al arranque.
- [ ] Las rutas `human_resources.payroll-projects.*` respetan `auth + permission:hr_payroll_review.{view|update|authorize}` (Revisor) y `hr_payroll.view` (consulta RH, DIR); no exponen creación ni borrado manual.
- [ ] `PayrollEntry` se crea y edita desde la pantalla de `PayrollProject`; no tiene controller ni rutas propios.
- [ ] `PayrollWorkerDeduction` queda disponible para HR-040; HR-039 no expone acciones para editar montos.
- [ ] Existe `resources/views/human_resources/payroll-projects/index.blade.php` que extiende `layouts.app` y monta un componente Livewire según docs/livewire-conventions.md.
- [ ] Existe `resources/views/human_resources/payroll-projects/show.blade.php` que extiende `layouts.app`.
- [ ] El módulo tiene su entrada en el menú de navegación (parcial de `resources/views/layouts/`) apuntando a `human_resources.payroll-projects.index`.
- [ ] El index pagina con `paginate(25)`; búsqueda/filtros: Periodo, Proyecto, Obra, cuadrilla y nombre.
- [ ] Los errores de validación se muestran en la revisión y las HE tardías aprobadas se incluyen una sola vez.
- [ ] Las transiciones de revisión registran NotificationService con `type` = `PayrollProject`.
- [ ] Los mensajes flash usan las llaves success / error / info.
- [ ] El estatus solo cambia por las transiciones declaradas en la tabla de estatus; una transición no permitida regresa con flash `error`.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-039]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
