---
spec_id: HR-037
type: new-module
variant: workflow
title: Préstamos a trabajadores con abonos automáticos
module: Recursos Humanos
module_key: human_resources
status: borrador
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

# HR-037 · Recursos Humanos — Préstamos a trabajadores con abonos automáticos

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** Módulo nuevo (CRUD + Workflow)

> ⚠ Estado: **Borrador**. No implementar hasta que el estado sea "aprobado".

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`

## 1. Propósito

Que RH jefe otorgue préstamos y el sistema los cobre solo. El dinero se dispersa en la nómina de la semana en que se otorga (al trabajador o a quien él indique) y los abonos se descuentan cada periodo en su Proyecto principal a partir del siguiente, sin dejar el pago en negativo. El saldo siempre se calcula de los movimientos: nada se edita, se corrige con reversas.

**Flujo de interacción**

1. RH jefe → Préstamos y caja de ahorro → "Préstamos" → "+ Nuevo préstamo" (o desde el perfil): trabajador, concepto, importe, abono por periodo o número de periodos, a quién se dispersa (él mismo, otro trabajador, una cuenta registrada) y desde qué periodo abona.
2. La lista muestra importe, abono, saldo, estatus y a quién se dispersó; "Movimientos" abre su historial (entrega, abonos, reversas).
3. Al cerrar cada Proyecto (HR-040) se escribe el abono. Un préstamo sin abonos y cuya dispersión no se autorizó se puede cancelar.

## 2. Modelos

### WorkerLoan — tabla `worker_loans`

auditable: sí · soft_deletes: no

| Columna | Tipo | Null | Notas |
|---|---|---|---|
| `worker_id` | foreignId | no |  |
| `concept` | string | no | Default "Préstamo personal". |
| `amount` | decimal(10,2) | no |  |
| `installment` | decimal(10,2) | no | Abono por periodo. |
| `periods` | unsignedInteger | no | Número de abonos previsto. |
| `payee_type` | string | no | self \| worker \| payee. A quién se dispersa el dinero. |
| `payee_worker_id` | foreignId | sí | FK a workers. |
| `payee_id` | foreignId | sí | FK a payees (HR-036). |
| `source` | string | no | module \| legacy. legacy = anterior al módulo, sin dispersión en este sistema. |
| `granted_period_start` | date | sí | Viernes del periodo en cuya dispersión va el dinero. Null en legacy. |
| `first_installment_period_start` | date | no | Viernes del primer periodo que abona; posterior al de entrega. |
| `status` | string | no | active \| cancelled. Default active. "Liquidado" se calcula (saldo 0). |
| `created_by_user_id` | foreignId | no |  |
| `cancelled_by_user_id` | foreignId | sí |  |
| `cancelled_at` | timestamp | sí |  |
| `cancel_reason` | text | sí |  |

Relaciones:
- `belongsTo` → Worker (`worker_id`)
- `belongsTo` → Payee (`payee_id`)
- `hasMany` → WorkerLoanMovement

### WorkerLoanMovement — tabla `worker_loan_movements` · detalle de WorkerLoan (sin pantalla propia)

auditable: no · soft_deletes: no

| Columna | Tipo | Null | Notas |
|---|---|---|---|
| `worker_loan_id` | foreignId | no | cascadeOnDelete no: restrictOnDelete. |
| `type` | string | no | disbursement \| installment \| reversal. |
| `period_start` | date | no | Viernes del periodo. |
| `project_id` | foreignId | sí | Proyecto cuyo cierre escribió el abono. FK a projects. |
| `amount` | decimal(10,2) | no | Siempre positivo. |
| `reverses_movement_id` | foreignId | sí | Abono que revierte (type reversal). FK a worker_loan_movements. |
| `reason` | text | sí |  |
| `user_id` | foreignId | no |  |

Relaciones:
- `belongsTo` → WorkerLoan (`worker_loan_id`)
- `belongsTo` → Project (`project_id`)
- `belongsTo` → User (`user_id`)

## 3. Rutas

- **Prefijo:** `/human_resources/worker-loans`
- **Nombres de ruta:** `human_resources.worker-loans.*`
- **Middleware:** `auth + permission:hr_loans.{view|create|update}`

## 4. Vistas

Carpeta: `resources/views/human_resources/worker-loans` · layout: `layouts.app`

| Vista | Render | Comportamiento |
|---|---|---|
| `index.blade.php` | Blade | Pestaña "Préstamos" de la ventana Préstamos y caja de ahorro (HR-036): tabla con trabajador, concepto, importe, abono, periodos, saldo, estatus, a quién se dispersó y origen (Módulo / Anterior al módulo); modal "+ Nuevo préstamo" que calcula el abono o los periodos al escribir el otro. |
| `show.blade.php` | Blade | Movimientos del préstamo: entrega, abonos (periodo y Proyecto) y reversas, con el saldo después de cada uno; botón "Cancelar préstamo…" cuando aplica. |

**Búsqueda / filtros:** Nombre, concepto y estatus (Activo, Liquidado, Cancelado)

## 5. Estatus y transiciones

| Valor | Etiqueta | Puede pasar a |
|---|---|---|
| `active` | Activo (o Liquidado si el saldo es 0) | cancelled (sin abonos y sin dispersión autorizada) |
| `cancelled` | Cancelado | — |

## 6. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-016, HR-036, HR-039 y HR-040. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- Todo lo de esta pantalla es dato con montos: solo lo ven quienes tienen `hr_amounts.view` (HR-016) y se registra en la bitácora con su `type`, que HR-047 oculta a los demás.
- Otorgar (prototipo: `createLoan`, D6-24): trabajador obligatorio; importe > 0; abono o número de periodos (el otro se calcula: abono = importe ÷ periodos redondeado hacia arriba al peso; periodos = importe ÷ abono hacia arriba; el abono no pasa del importe). Si la nómina de la semana en curso ya se autorizó: "La nómina de esta semana ya se autorizó; registra el préstamo la próxima semana.". El primer abono es del periodo siguiente o uno posterior ("Los abonos empiezan a partir del periodo siguiente al que se entrega el dinero."). Se escribe el movimiento disbursement del periodo en curso.
- Saldo = importe − abonos no revertidos (antes de un periodo: solo abonos de periodos anteriores). Liquidado si el saldo es 0 (prototipo: `loanBalance`, `loanStatus`).
- Abono que toca en un periodo: por cada préstamo activo cuyo primer abono ya llegó, del más antiguo al más nuevo, el menor entre el abono y su saldo antes del periodo (prototipo: `loanDue`). Se descuenta solo en el Proyecto principal de la persona y nunca deja el pago en negativo; lo que falta se recorre (HR-039).
- Al cerrar un Proyecto (HR-040) el descuento aplicado se reparte del préstamo más antiguo al más nuevo hasta su saldo y se escribe un installment por préstamo. Reabrir o devolver ese Proyecto escribe reversal de cada abono (no se borra nada).
- A quién se dispersa (prototipo: `loanPayee`): self → según la forma de pago del trabajador; worker → según la forma de pago de ese trabajador; payee → titular y cuenta registrada. Los préstamos del periodo aparecen en la autorización (HR-043) y en el archivo del banco como línea "Préstamo {id}".
- Cancelar (prototipo: `cancelLoan`): solo sin abonos aplicados ("Ya tiene abonos aplicados: se liquida con abonos o con un ajuste.") y sin dispersión autorizada ("Su dispersión ya se autorizó: se liquida con abonos o con un ajuste."). Pide motivo.
- Préstamos anteriores al módulo (decisión del equipo 2026-12-01; en el prototipo se cargan al inicio con source ERP, "Anterior al módulo", sin dispersión, seed-zero.js:162-168): RH jefe los captura en "+ Nuevo préstamo" marcando "Anterior al módulo". El importe es el saldo actual, con su abono por periodo; source legacy, sin movimiento de entrega (no se dispersa) y abonan desde el periodo en curso. En la lista dicen "Anterior al módulo" (D6-24).
- El perfil del trabajador muestra la sección Préstamos con saldo y "+ Nuevo préstamo" (RH jefe, solo personas activas).

## 7. Validaciones

| Campo | Regla |
|---|---|
| `worker_id` | required\|exists:workers,id; activo |
| `amount` | required\|numeric\|min:0.01 |
| `installment` | required_without:periods\|nullable\|numeric\|min:0.01 |
| `periods` | required_without:installment\|nullable\|integer\|min:1 |
| `payee_type` | required\|in:self,worker,payee |
| `cancel_reason` | required al cancelar\|string\|max:500 |

## 8. Excepciones a los docs

Estas reglas de este spec **sustituyen** a las de docs/ solo para este cambio:

- WorkerLoanMovement no tiene pantalla ni rutas propias: lo escriben el alta del préstamo, el cierre de nómina (HR-040) y la reapertura. No hay vista edit: un préstamo no se edita, se cancela o se ajusta (HR-042).

## 9. Preguntas abiertas

- [x] ¿Cómo se cargan los préstamos vigentes de hoy (importe, abonos hechos, abono semanal)? ¿Hay un Excel de RH para importarlos? → **RH jefe los captura uno por uno como "Anterior al módulo" con su saldo actual y su abono (decisión del equipo 2026-12-01, regla de préstamos anteriores). Sin importación.**
- [x] ¿Hay tope de préstamo o de abono (por ejemplo, % del sueldo semanal)? → **No: el prototipo no tiene tope (`createLoan` solo pide importe > 0 y abono o periodos). El único límite es que el abono automático no deja el pago en negativo (`computeRow`).**

## 10. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

## 11. Orden de implementación

1. Migraciones (en orden de FKs)
2. Modelos: fillable, casts, relaciones
3. Controller(s) y rutas en routes/web.php
4. Vistas Blade y entrada en el menú de navegación

## 12. Criterios de aceptación

- [ ] `php artisan migrate` corre sin errores; las migraciones se crean en orden de dependencia de FKs.
- [ ] `WorkerLoan` declara `$fillable`, `$casts` y las relaciones belongsTo(Worker), belongsTo(Payee), hasMany(WorkerLoanMovement).
- [ ] `WorkerLoanMovement` declara `$fillable`, `$casts` y las relaciones belongsTo(WorkerLoan), belongsTo(Project), belongsTo(User).
- [ ] `Route::resource('human_resources.worker-loans', WorkerLoanController::class)` bajo middleware `auth + permission:hr_loans.{view|create|update}`; `create()` redirige a `human_resources.worker-loans.index`.
- [ ] `WorkerLoanMovement` se crea y edita desde la pantalla de `WorkerLoan`; no tiene controller ni rutas propios.
- [ ] Existe `resources/views/human_resources/worker-loans/index.blade.php` que extiende `layouts.app`.
- [ ] Existe `resources/views/human_resources/worker-loans/show.blade.php` que extiende `layouts.app`.
- [ ] El módulo tiene su entrada en el menú de navegación (parcial de `resources/views/layouts/`) apuntando a `human_resources.worker-loans.index`.
- [ ] El index pagina con `paginate(25)`; búsqueda/filtros: Nombre, concepto y estatus (Activo, Liquidado, Cancelado).
- [ ] Los errores de validación se muestran en el formulario y el modal de creación se reabre si hay errores.
- [ ] Eliminar pide confirmación previa.
- [ ] store/update/destroy de WorkerLoan registran NotificationService con `type` = nombre del modelo (también desde componentes Livewire).
- [ ] Los mensajes flash usan las llaves success / error / info.
- [ ] El estatus solo cambia por las transiciones declaradas en la tabla de estatus; una transición no permitida regresa con flash `error`.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-037]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
