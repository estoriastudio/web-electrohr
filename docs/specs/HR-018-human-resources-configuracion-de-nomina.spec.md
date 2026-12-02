---
spec_id: HR-018
type: new-module
variant: crud
title: Configuración de nómina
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

# HR-018 · Recursos Humanos — Configuración de nómina

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** Módulo nuevo (CRUD)

> ✓ Estado: **Implementado** (2026-12-01). Este spec describe código que ya existe: no lo vuelvas a implementar. Los cambios nuevos van en un spec de extensión (C1–C4).

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`

## 1. Propósito

Un lugar donde RH jefe ajusta los parámetros de la nómina semanal sin tocar código: hora límite de las horas extra, regla del domingo con Asistencia, porcentaje que paga cada Libranza (A, B, C) y fecha anual de devolución de la caja de ahorro. Cada cambio pide motivo, queda en la bitácora y aplica a los periodos que aún no cierra RH.

**Flujo de interacción**

1. RH jefe abre Recursos Humanos → Configuración de nómina.
2. Cambia Libranza A 100 %, B 50 %, C 0 % (o deja "por definir"), la hora límite de HE, el divisor y bono del domingo y la fecha de la caja de ahorro.
3. Escribe el motivo y guarda. La nómina de los Proyectos sin cerrar se recalcula con los valores nuevos; lo cerrado no cambia.

## 2. Modelos

### PayrollSetting — tabla `payroll_settings`

auditable: sí · soft_deletes: no

| Columna | Tipo | Null | Notas |
|---|---|---|---|
| `overtime_deadline_hour` | unsignedInteger | no | Default 10. Hora (0–23) del día siguiente hasta la que se capturan las HE de un día (V6.1). |
| `sunday_divisor` | decimal(10,2) | no | Default 6. Domingo con Asistencia = sueldo semanal ÷ divisor + bono (V6.4). |
| `sunday_bonus` | decimal(10,2) | no | Default 50.00. |
| `day_off_a_pct` | decimal(10,2) | sí | Porcentaje del día que paga Libranza A. Null = por definir (paga 100 % con la etiqueta "% por definir"). |
| `day_off_b_pct` | decimal(10,2) | sí | Igual que A. |
| `day_off_c_pct` | decimal(10,2) | sí | Igual que A. |
| `savings_payout_day` | string | no | Default "12-15" (MM-DD). La nómina cuyo periodo contiene ese día devuelve la caja de ahorro completa (V6.17). |
| `updated_by_user_id` | foreignId | sí | Quién guardó el último cambio. |
| `change_reason` | text | sí | Motivo del último cambio. |

Relaciones:
- `belongsTo` → User (`updated_by_user_id`)

## 3. Rutas

- **Prefijo:** `/human_resources/payroll-settings`
- **Nombres de ruta:** `human_resources.payroll-settings.*`
- **Middleware:** `auth + permission:hr_payroll_settings.view (ver) / hr_payroll_settings.update (guardar)`

## 4. Vistas

Carpeta: `resources/views/human_resources/payroll-settings` · layout: `layouts.app`

| Vista | Render | Comportamiento |
|---|---|---|
| `index.blade.php` | Blade | Formulario con los valores vigentes (Libranza A, B, C con opción "Por definir"; hora límite de HE; divisor y bono del domingo; fecha de la caja de ahorro) y campo Motivo obligatorio. Abajo, solo lectura: porcentajes del incentivo (A 33 %, B 18 %, C 11 %, D 5 %, N/A 0 %, de config/payroll.php) y el historial de cambios (fecha, usuario, antes, después, motivo) leído de la bitácora. |

## 5. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-016. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- Es una configuración de un solo registro: la migración inserta la fila con los defaults del prototipo (`defaultConfig`, seed-common.js): HE hasta las 10, domingo ÷ 6 + $50, Libranzas por definir y caja de ahorro el 12-15. No hay crear ni borrar.
- Guardar exige motivo cuando algún valor cambia; si nada cambió no se registra nada (prototipo: `setConfig`). NotificationService guarda antes y después en una línea: "Libranza A 100 %, B por definir, C 0 % · caja de ahorro 12-15 · HE hasta las 10:00".
- Los valores nuevos aplican a la nómina de los Proyectos que no están cerrados por RH (HR-039); los cerrados conservan sus filas congeladas (D6-28).
- Los porcentajes del incentivo se siguen leyendo de `config('payroll.incentive_rates.incentive')` y aquí solo se muestran; N/A vale 0 %.
- Un helper `PayrollSetting::current()` regresa la fila (cacheada por request) para que captura, horas extra y nómina lean de un solo lugar.

## 6. Validaciones

| Campo | Regla |
|---|---|
| `overtime_deadline_hour` | required\|integer\|between:0,23 |
| `sunday_divisor` | required\|numeric\|min:1 |
| `sunday_bonus` | required\|numeric\|min:0 |
| `day_off_a_pct / day_off_b_pct / day_off_c_pct` | nullable\|numeric\|between:0,100 |
| `savings_payout_day` | required\|date_format:m-d |
| `change_reason` | required si algún valor cambia\|string\|max:500 |

## 7. Excepciones a los docs

Estas reglas de este spec **sustituyen** a las de docs/ solo para este cambio:

- Solo existen dos rutas, sin id porque es una configuración de un registro: `GET /human_resources/payroll-settings` (`human_resources.payroll-settings.index`, permiso `hr_payroll_settings.view`) y `PUT /human_resources/payroll-settings` (`human_resources.payroll-settings.update`, permiso `hr_payroll_settings.update`), que actualiza `PayrollSetting::current()` y regresa al index con flash. No hay create, store, show, edit ni destroy, y el index no pagina.

## 8. Preguntas abiertas

- [x] ¿Qué porcentaje paga cada Libranza (A, B, C)? En el prototipo están "por definir" y pagan 100 % mientras tanto. → **Arrancan en null ("por definir", pagan 100 % con la nota), como el default del prototipo (`defaultConfig`). RH jefe captura los porcentajes en esta pantalla cuando se definan (demo D6-28: A 100 %, B 50 %, C 0 %); no bloquea la implementación.**
- [x] ¿La fecha anual de devolución de la caja de ahorro es el 15 de diciembre? → **Sí por omisión ("12-15", prototipo `savingsPayoutDate`); RH jefe la cambia aquí.**
- [x] El pago de comida por día (`meal_amount_per_day` en config/payroll.php) no existe en el prototipo. ¿Se deja de pagar, o se agrega aquí como parámetro y a la nómina (HR-039)? → **No se agrega aquí: la comida es parte de la regla de pago que decide HR-039 (su pregunta sobre la nómina actual). Esta pantalla solo lleva los parámetros del prototipo.**

## 9. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

**Además, fuera de alcance en este spec:**

- Editar los porcentajes del incentivo (siguen en config/payroll.php).

## 10. Orden de implementación

1. Migraciones (en orden de FKs)
2. Modelos: fillable, casts, relaciones
3. Controller(s) y rutas en routes/web.php
4. Vistas Blade y entrada en el menú de navegación

## 11. Criterios de aceptación

- [ ] `php artisan migrate` corre sin errores; las migraciones se crean en orden de dependencia de FKs.
- [ ] `PayrollSetting` declara `$fillable`, `$casts` y las relaciones belongsTo(User).
- [ ] `Route::resource('human_resources.payroll-settings', PayrollSettingController::class)` bajo middleware `auth + permission:hr_payroll_settings.view (ver) / hr_payroll_settings.update (guardar)`; `create()` redirige a `human_resources.payroll-settings.index`.
- [ ] Existe `resources/views/human_resources/payroll-settings/index.blade.php` que extiende `layouts.app`.
- [ ] El módulo tiene su entrada en el menú de navegación (parcial de `resources/views/layouts/`) apuntando a `human_resources.payroll-settings.index`.
- [ ] El index pagina con `paginate(25)`.
- [ ] Los errores de validación se muestran en el formulario y el modal de creación se reabre si hay errores.
- [ ] Eliminar pide confirmación previa.
- [ ] store/update/destroy de PayrollSetting registran NotificationService con `type` = nombre del modelo (también desde componentes Livewire).
- [ ] Los mensajes flash usan las llaves success / error / info.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-018]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
