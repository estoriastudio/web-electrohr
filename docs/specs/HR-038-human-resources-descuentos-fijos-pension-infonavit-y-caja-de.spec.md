---
spec_id: HR-038
type: new-module
variant: crud
title: Descuentos fijos (pensión, Infonavit) y caja de ahorro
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

# HR-038 · Recursos Humanos — Descuentos fijos (pensión, Infonavit) y caja de ahorro

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** Módulo nuevo (CRUD)

> ⚠ Estado: **Borrador**. No implementar hasta que el estado sea "aprobado".

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`

## 1. Propósito

Que los descuentos que se repiten cada semana (pensión alimenticia, Infonavit y aportación a la caja de ahorro) se capturen una vez en el perfil y se apliquen solos en la nómina, y que la caja de ahorro lleve el acumulado de cada persona y se devuelva completa en la fecha anual o al darse de baja.

**Flujo de interacción**

1. RH jefe, en el perfil → "Descuentos fijos y caja de ahorro" → "Editar…": monto semanal de pensión, Infonavit y caja de ahorro, con motivo.
2. El cambio aplica desde el periodo en curso; el monto anterior queda en el historial.
3. Préstamos y caja de ahorro → pestaña "Caja de ahorro": acumulado por persona, aportación semanal y movimientos.
4. En la nómina del periodo que contiene la fecha anual (15/12) o la baja, la caja se devuelve completa y ese periodo no aporta.

## 2. Modelos

### StandingDeduction — tabla `standing_deductions`

auditable: sí · soft_deletes: no

| Columna | Tipo | Null | Notas |
|---|---|---|---|
| `worker_id` | foreignId | no |  |
| `type` | string | no | alimony \| infonavit \| savings (Pensión alimenticia · Infonavit · Caja de ahorro). |
| `weekly_amount` | decimal(10,2) | no |  |
| `from_period_start` | date | no | Viernes del primer periodo que aplica. |
| `until_period_start` | date | sí | Viernes del periodo en que dejó de aplicar (exclusivo). Null = vigente. |
| `reason` | text | sí |  |
| `created_by_user_id` | foreignId | no |  |

Relaciones:
- `belongsTo` → Worker (`worker_id`)
- `belongsTo` → User (`created_by_user_id`)

### SavingsMovement — tabla `savings_movements` · detalle de StandingDeduction (sin pantalla propia)

auditable: no · soft_deletes: no

| Columna | Tipo | Null | Notas |
|---|---|---|---|
| `worker_id` | foreignId | no |  |
| `period_start` | date | no |  |
| `project_id` | foreignId | sí | Proyecto cuyo cierre lo escribió. FK a projects. |
| `type` | string | no | opening \| contribution \| payout \| reversal. opening = saldo inicial capturado por RH jefe al arrancar (project_id null). |
| `amount` | decimal(10,2) | no | Siempre positivo. |
| `payout_reason` | string | sí | "Devolución anual" o "Devolución por baja". |
| `reverses_movement_id` | foreignId | sí | FK a savings_movements. |
| `user_id` | foreignId | no |  |

Relaciones:
- `belongsTo` → Worker (`worker_id`)
- `belongsTo` → Project (`project_id`)
- `belongsTo` → User (`user_id`)

## 3. Rutas

- **Prefijo:** `/human_resources/standing-deductions`
- **Nombres de ruta:** `human_resources.standing-deductions.*`
- **Middleware:** `auth + permission:hr_loans.{view|update}`

## 4. Vistas

Carpeta: `resources/views/human_resources/standing-deductions` · layout: `layouts.app`

| Vista | Render | Comportamiento |
|---|---|---|
| `index.blade.php` | Blade | Pestaña "Caja de ahorro" de la ventana Préstamos y caja de ahorro: por persona, aportación semanal vigente, acumulado y fecha de la próxima devolución; al abrir una fila, sus movimientos. El modal "Editar descuentos fijos" (pensión, Infonavit, caja de ahorro y motivo) se abre desde aquí y desde el perfil. |

**Búsqueda / filtros:** Nombre y tipo

## 5. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-016, HR-018, HR-032, HR-039 y HR-040. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- Todo lo de esta pantalla es dato con montos: solo lo ven quienes tienen `hr_amounts.view` (HR-016) y se registra en la bitácora con su `type`, que HR-047 oculta a los demás.
- Cambiar un monto (prototipo: `setStandingDeduction`): si es igual no pasa nada; si no, el vigente se cierra con until_period_start = periodo en curso y se crea uno nuevo desde el periodo en curso (si el monto nuevo es 0, solo se cierra). Bitácora: "{tipo}: $X por semana → $Y por semana desde {periodo}".
- Monto de un tipo en un periodo = el registro con from ≤ periodo y (until null o until > periodo) (prototipo: `standingFor`).
- En la nómina (HR-039) pensión e Infonavit se descuentan automáticos en el Proyecto principal; RH jefe puede escribir otro valor ese periodo (HR-040). La caja de ahorro se descuenta después del préstamo y nunca deja el pago en negativo.
- Saldo de la caja = saldo inicial + aportaciones − devoluciones, sin los movimientos revertidos (prototipo: `savingsBalance`).
- Arranque (decisión del equipo 2026-12-01; en el prototipo los descuentos fijos se cargan como "Carga inicial", seed-zero.js:170-177, y la caja arranca en cero): RH jefe captura los descuentos fijos vigentes en el perfil. En la pestaña Caja de ahorro registra una sola vez por persona el "Saldo inicial" (movimiento opening, periodo en curso, motivo obligatorio). El saldo inicial no se puede repetir y no lo escribe el cierre de nómina.
- Devolución (prototipo: `savingsPayoutReason`): en el periodo que contiene el día configurado (HR-018, default 15/12) → "Devolución anual"; en el periodo que contiene la fecha de una baja procesada y no cancelada → "Devolución por baja". Se paga el saldo completo antes del periodo y ese periodo no aporta.
- Los movimientos los escribe el cierre del Proyecto (HR-040); reabrirlo los revierte.

## 6. Validaciones

| Campo | Regla |
|---|---|
| `weekly_amount` | required\|numeric\|min:0 |
| `type` | required\|in:alimony,infonavit,savings |
| `reason` | required si cambia el monto\|string\|max:500 |

## 7. Excepciones a los docs

Estas reglas de este spec **sustituyen** a las de docs/ solo para este cambio:

- SavingsMovement no tiene pantalla ni rutas propias de CRUD: lo escriben el cierre y la reapertura de la nómina (HR-040). No hay show ni edit: un cambio de monto es un registro nuevo.

## 8. Preguntas abiertas

- [x] ¿Cómo se cargan los acumulados de caja de ahorro y los descuentos de pensión e Infonavit que ya existen (hoy se capturan por línea de nómina)? → **RH jefe los captura: los descuentos fijos en el perfil y el acumulado de caja como saldo inicial por persona (decisión del equipo 2026-12-01, regla de arranque).**
- [x] ¿La caja de ahorro tiene rendimiento o tope? El prototipo solo devuelve lo aportado. → **No: el saldo es solo lo aportado menos lo devuelto (`savingsBalance`) y se devuelve completo (`savingsPayoutReason`).**

## 9. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

## 10. Orden de implementación

1. Migraciones (en orden de FKs)
2. Modelos: fillable, casts, relaciones
3. Controller(s) y rutas en routes/web.php
4. Vistas Blade y entrada en el menú de navegación

## 11. Criterios de aceptación

- [ ] `php artisan migrate` corre sin errores; las migraciones se crean en orden de dependencia de FKs.
- [ ] `StandingDeduction` declara `$fillable`, `$casts` y las relaciones belongsTo(Worker), belongsTo(User).
- [ ] `SavingsMovement` declara `$fillable`, `$casts` y las relaciones belongsTo(Worker), belongsTo(Project), belongsTo(User).
- [ ] `Route::resource('human_resources.standing-deductions', StandingDeductionController::class)` bajo middleware `auth + permission:hr_loans.{view|update}`; `create()` redirige a `human_resources.standing-deductions.index`.
- [ ] `SavingsMovement` se crea y edita desde la pantalla de `StandingDeduction`; no tiene controller ni rutas propios.
- [ ] Existe `resources/views/human_resources/standing-deductions/index.blade.php` que extiende `layouts.app`.
- [ ] El módulo tiene su entrada en el menú de navegación (parcial de `resources/views/layouts/`) apuntando a `human_resources.standing-deductions.index`.
- [ ] El index pagina con `paginate(25)`; búsqueda/filtros: Nombre y tipo.
- [ ] Los errores de validación se muestran en el formulario y el modal de creación se reabre si hay errores.
- [ ] Eliminar pide confirmación previa.
- [ ] store/update/destroy de StandingDeduction registran NotificationService con `type` = nombre del modelo (también desde componentes Livewire).
- [ ] Los mensajes flash usan las llaves success / error / info.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-038]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
