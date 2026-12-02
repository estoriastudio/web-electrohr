---
spec_id: HR-036
type: new-module
variant: crud
title: Forma de pago y beneficiarios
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

# HR-036 · Recursos Humanos — Forma de pago y beneficiarios

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** Módulo nuevo (CRUD)

> ⚠ Estado: **Borrador**. No implementar hasta que el estado sea "aprobado".

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`

## 1. Propósito

Saber a quién se le deposita a cada persona: a su cuenta, a la de otro trabajador, a la de otra persona registrada (por ejemplo su esposa) o en efectivo. Quien no tiene cuenta queda "Sin forma de pago definida" hasta que RH jefe decide, y aparece así en la dispersión. Este spec crea también la ventana "Préstamos y caja de ahorro" con su pestaña "Beneficiarios y forma de pago"; HR-037 y HR-038 agregan las suyas.

**Flujo de interacción**

1. RH jefe abre Préstamos y caja de ahorro → "Beneficiarios y forma de pago": personas activas con su forma de pago; filtro "Sin forma de pago definida".
2. "Cambiar forma de pago…" (aquí o en el perfil): Su cuenta · Otro trabajador (busca a alguien con cuenta) · Otra persona (elige una cuenta registrada o "Registrar cuenta de otra persona": titular, cuenta, banco, parentesco) · Efectivo. Motivo.
3. El historial de cambios queda en la bitácora y en el perfil.

## 2. Modelos

### WorkerPayoutMethod — tabla `worker_payout_methods`

auditable: sí · soft_deletes: no

| Columna | Tipo | Null | Notas |
|---|---|---|---|
| `worker_id` | foreignId | no | Una fila por cambio; la vigente es la más reciente. |
| `method` | string | no | own \| worker \| payee \| cash. |
| `payee_worker_id` | foreignId | sí | Otro trabajador que recibe (method worker). FK a workers. |
| `payee_id` | foreignId | sí | Cuenta registrada que recibe (method payee). FK a payees. |
| `reason` | text | sí |  |
| `set_by_user_id` | foreignId | no |  |

Relaciones:
- `belongsTo` → Worker (`worker_id`)
- `belongsTo` → Payee (`payee_id`)
- `belongsTo` → User (`set_by_user_id`)

### Payee — tabla `payees` · detalle de WorkerPayoutMethod (sin pantalla propia)

auditable: sí · soft_deletes: no

| Columna | Tipo | Null | Notas |
|---|---|---|---|
| `name` | string | no | Titular de la cuenta. |
| `bank_account` | string | no | CLABE (máximo 18 caracteres, convención de docs §4). |
| `bank` | string | sí |  |
| `relation` | string | sí | Parentesco o relación (esposa, madre…). |
| `is_active` | boolean | no | Default true. |
| `created_by_user_id` | foreignId | no |  |

Relaciones:
- `belongsTo` → User (`created_by_user_id`)

## 3. Rutas

- **Prefijo:** `/human_resources/payout-methods`
- **Nombres de ruta:** `human_resources.payout-methods.*`
- **Middleware:** `auth + permission:hr_loans.{view|create|update}`

## 4. Vistas

Carpeta: `resources/views/human_resources/payout-methods` · layout: `layouts.app`

| Vista | Render | Comportamiento |
|---|---|---|
| `index.blade.php` | Blade | Ventana "Préstamos y caja de ahorro" con pestañas. Este spec entrega "Beneficiarios y forma de pago": tabla de personas con forma de pago vigente (quién recibe y cuenta), filtro "Sin forma de pago definida", modal "Cambiar forma de pago…" y lista de cuentas registradas con "Registrar cuenta de otra persona". Dirección la ve sin botones. |

**Búsqueda / filtros:** Nombre, forma de pago y "Sin forma de pago definida"

## 5. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-016 y HR-030. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- Todo lo de esta pantalla es dato con montos: solo lo ven quienes tienen `hr_amounts.view` (HR-016) y se registra en la bitácora con su `type`, que HR-047 oculta a los demás.
- La cuenta propia del trabajador es `workers.employee_code`, el campo "No. de cuenta bancaria" del formulario de Trabajadores que llena la importación de nómina (`workers.bank_account` existe pero no se usa). Sin elección explícita: si `employee_code` tiene valor se le paga a su cuenta (own); si no, "Sin definir" (prototipo: `payoutOf`).
- Quién recibe (prototipo: `resolvePayout`): own → la persona y su cuenta; worker → el otro trabajador y su cuenta; payee → el titular y la cuenta registrada; cash → la persona, sin cuenta.
- Validaciones al cambiar (prototipo: `setPayout`): own sin cuenta → "No tiene cuenta registrada: elige otra persona o efectivo."; worker sin elegir o él mismo → "Elige a la persona que recibe el pago."; worker sin cuenta → "Esa persona no tiene cuenta registrada."; payee no elegido → "Elige o registra la cuenta que recibe el pago.". Registrar cuenta exige titular y cuenta.
- Problema para el archivo del banco (prototipo: `payoutProblem`, usado en HR-043): "Sin forma de pago definida"; "{nombre} no tiene cuenta registrada" (worker); "Sin cuenta registrada". Efectivo no es problema: va en su propia hoja.
- El perfil del trabajador muestra la sección "Forma de pago" (quién recibe, cuenta completa e historial) y el botón "Cambiar forma de pago…" a RH jefe.
- Backfill: no se crean filas; los trabajadores con cuenta quedan en own por la regla de omisión y los demás "Sin definir".

## 6. Validaciones

| Campo | Regla |
|---|---|
| `method` | required\|in:own,worker,payee,cash |
| `payee_worker_id` | required_if:method,worker\|exists:workers,id\|different:worker_id |
| `payee_id` | required_if:method,payee\|exists:payees,id |
| `payee.name` | required\|string\|max:255 |
| `payee.bank_account` | required\|string\|max:18 (CLABE, docs/controller-structure-and-notifications.md §4) |

## 7. Excepciones a los docs

Estas reglas de este spec **sustituyen** a las de docs/ solo para este cambio:

- Payee se captura desde el modal de esta pantalla; no tiene rutas propias de CRUD. No hay show ni edit: un cambio de forma de pago es una fila nueva.

## 8. Preguntas abiertas

- [x] ¿Se valida el formato de CLABE (18 dígitos) para las cuentas de otras personas y de los trabajadores? → **No se valida formato: el prototipo solo exige titular y cuenta (`createPayee`, rules.js:1479). Aplica la convención del ERP para CLABE: string de máximo 18 caracteres (docs §4). La cuenta del trabajador sigue con la validación actual de `employee_code`.**

## 9. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

## 10. Orden de implementación

1. Migraciones (en orden de FKs)
2. Modelos: fillable, casts, relaciones
3. Controller(s) y rutas en routes/web.php
4. Vistas Blade y entrada en el menú de navegación

## 11. Criterios de aceptación

- [ ] `php artisan migrate` corre sin errores; las migraciones se crean en orden de dependencia de FKs.
- [ ] `WorkerPayoutMethod` declara `$fillable`, `$casts` y las relaciones belongsTo(Worker), belongsTo(Payee), belongsTo(User).
- [ ] `Payee` declara `$fillable`, `$casts` y las relaciones belongsTo(User).
- [ ] `Route::resource('human_resources.payout-methods', WorkerPayoutMethodController::class)` bajo middleware `auth + permission:hr_loans.{view|create|update}`; `create()` redirige a `human_resources.payout-methods.index`.
- [ ] `Payee` se crea y edita desde la pantalla de `WorkerPayoutMethod`; no tiene controller ni rutas propios.
- [ ] Existe `resources/views/human_resources/payout-methods/index.blade.php` que extiende `layouts.app`.
- [ ] El módulo tiene su entrada en el menú de navegación (parcial de `resources/views/layouts/`) apuntando a `human_resources.payout-methods.index`.
- [ ] El index pagina con `paginate(25)`; búsqueda/filtros: Nombre, forma de pago y "Sin forma de pago definida".
- [ ] Los errores de validación se muestran en el formulario y el modal de creación se reabre si hay errores.
- [ ] Eliminar pide confirmación previa.
- [ ] store/update/destroy de WorkerPayoutMethod, Payee registran NotificationService con `type` = nombre del modelo (también desde componentes Livewire).
- [ ] Los mensajes flash usan las llaves success / error / info.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-036]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
