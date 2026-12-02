---
spec_id: HR-025
type: new-module
variant: crud
title: Horas extra: captura del día anterior hasta las 10:00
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

# HR-025 · Recursos Humanos — Horas extra: captura del día anterior hasta las 10:00

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** Módulo nuevo (CRUD)

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`
- `docs/livewire-conventions.md`

## 1. Propósito

Que las horas extra de cada día se capturen al día siguiente, a más tardar a la hora límite (10:00 por omisión, HR-018), por persona o por cuadrilla, y que "Liberar horas extra" cierre la captura. Pasada la hora, la columna queda cerrada y las HE se piden a RH persona por persona (HR-026). Las horas se guardan aparte de la incidencia.

**Flujo de interacción**

1. Día siguiente antes de las 10:00: en Asistencias el Supervisor elige "Ayer". Las incidencias son consulta; la columna HE está abierta con el aviso "Hasta hoy a las 10:00".
2. Captura horas por persona o aplica a la selección en bloque.
3. "Liberar horas extra" cierra esa captura.
4. Después de las 10:00 la columna dice "Las HE de ayer se cerraron hoy a las 10:00. Solicítalas a RH por persona."

## 2. Modelos

### WorkerOvertime — tabla `worker_overtimes`

auditable: sí · soft_deletes: no

| Columna | Tipo | Null | Notas |
|---|---|---|---|
| `worker_id` | foreignId | no | Único junto con date (entre no anuladas). |
| `date` | date | no | Día trabajado. |
| `project_work_id` | foreignId | no | Obra donde se registró el día. |
| `charge_project_work_id` | foreignId | no | Obra a la que se carga el costo. Default = project_work_id; cambia solo con el selector de apoyo (regla). |
| `hours` | decimal(10,2) | no | 1 a 16. |
| `source` | string | no | field \| hr \| late. Default field. |
| `captured_by_user_id` | foreignId | no |  |
| `captured_at` | timestamp | no |  |
| `change_reason` | text | sí | Obligatorio cuando la registra RH o viene de una solicitud fuera de plazo. |
| `voided_at` | timestamp | sí | Se anula junto con su día (asignación anulada). |
| `voided_by_user_id` | foreignId | sí |  |

Relaciones:
- `belongsTo` → Worker (`worker_id`)
- `belongsTo` → ProjectWork (`project_work_id`)
- `belongsTo` → ProjectWork (`charge_project_work_id`)
- `belongsTo` → User (`captured_by_user_id`)

### OvertimeDayRelease — tabla `overtime_day_releases` · detalle de WorkerOvertime (sin pantalla propia)

auditable: sí · soft_deletes: no

| Columna | Tipo | Null | Notas |
|---|---|---|---|
| `project_work_id` | foreignId | no | Único junto con date. |
| `date` | date | no | Día cuyas HE se liberan. |
| `released_by_user_id` | foreignId | no |  |
| `released_at` | timestamp | no |  |

Relaciones:
- `belongsTo` → ProjectWork (`project_work_id`)
- `belongsTo` → User (`released_by_user_id`)

## 3. Rutas

- **Prefijo:** `/human_resources/overtime`
- **Nombres de ruta:** `human_resources.overtime.*`
- **Middleware:** `auth + permission:hr_overtime.{view|create|update}`

## 4. Vistas

Carpeta: `resources/views/human_resources/overtime` · layout: `layouts.app`

| Vista | Render | Comportamiento |
|---|---|---|
| `index.blade.php` | Blade + Livewire | No es pantalla propia: la columna HE y el botón "Liberar horas extra" viven en la captura diaria (HR-024) cuando el día elegido es Ayer. El index redirige a Asistencias. |

**Búsqueda / filtros:** —

## 5. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-018, HR-023 y HR-024. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- Ventana de captura (prototipo: `overtimeWindow`, V6.1): solo se capturan las HE del día anterior, hoy antes de la hora límite y mientras no se liberen. Fuera de eso la columna queda cerrada con su motivo: "Solo se capturan las HE del día anterior, hasta las 10:00. Después se solicitan a RH por persona." · "HE liberadas por {usuario}" · "Las HE de ayer se cerraron hoy a las 10:00. Solicítalas a RH por persona.". Las del jueves se capturan el viernes con la misma regla.
- Una habilitación de 24 h (HR-024) abre incidencias, no horas extra (D6-19).
- Solo se capturan HE a personas con incidencia trabajada ese día en esa Obra. La Oficina no captura HE.
- En bloque: mismas horas a la selección; registra NotificationService "HE aplicadas en bloque: N h a M trabajador(es) · {Obra} dd/mm".
- Capturar 0 horas borra la captura de ese día (si no viene de RH o de una solicitud).
- RH registra o cambia HE de cualquier día con motivo (source hr; la pantalla está en HR-033). Una solicitud fuera de plazo aprobada (HR-026) guarda source late.
- Aviso para quien captura, antes de la hora límite: "{Obra}: las HE de ayer se capturan hasta hoy a las 10:00; después se solicitan a RH por persona."
- Obra de las HE: si la persona tiene apoyo ese día (HR-024), la celda de HE muestra un selector "HE en {Obra}" / "HE en {Obra que apoyó}" que fija charge_project_work_id; sin apoyo no hay selector y es la Obra del registro (prototipo attendance.js:136-140 y 409).

## 6. Validaciones

| Campo | Regla |
|---|---|
| `hours` | captura de campo: required\|numeric\|min:0\|max:12, en múltiplos de 0.5 (prototipo attendance.js:141); RH (source hr): required\|numeric\|min:0\|max:16 |
| `change_reason` | required si source es hr o late\|string\|max:500 |

## 7. Excepciones a los docs

Estas reglas de este spec **sustituyen** a las de docs/ solo para este cambio:

- No hay CRUD propio: las HE se capturan desde la captura diaria (HR-024) y desde la captura general de RH (HR-033). El único recurso con ruta es `overtime.release` (POST).

## 8. Preguntas abiertas

- [x] ¿Quién y cuándo cambia la Obra a la que se cargan las HE (`charge_project_work_id`)? El prototipo la guarda pero no tiene pantalla para cambiarla. → **Quien captura las HE, y solo cuando la persona tiene apoyo ese día: el prototipo sí tiene pantalla, un selector "HE en {Obra}" / "HE en {Obra que apoyó}" en la celda de HE (attendance.js:136-140).**
- [x] Los incentivos con category = overtime (horas × tarifa) que existen hoy, ¿se migran a worker_overtimes o se quedan como histórico? → **No se migran: el RH anterior no se usa (decisión del equipo 2026-12-01); HR-049 borra los incentivos de HE y sus columnas. Desde este spec las HE solo viven en worker_overtimes.**

## 9. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

**Además, fuera de alcance en este spec:**

- HE fuera de plazo (HR-026).
- Valor de la hora extra y su pago (HR-039, HR-040).

## 10. Orden de implementación

1. Migraciones (en orden de FKs)
2. Modelos: fillable, casts, relaciones
3. Controller(s) y rutas en routes/web.php
4. Componentes Livewire
5. Vistas Blade y entrada en el menú de navegación

## 11. Criterios de aceptación

- [ ] `php artisan migrate` corre sin errores; las migraciones se crean en orden de dependencia de FKs.
- [ ] `WorkerOvertime` declara `$fillable`, `$casts` y las relaciones belongsTo(Worker), belongsTo(ProjectWork), belongsTo(ProjectWork), belongsTo(User).
- [ ] `OvertimeDayRelease` declara `$fillable`, `$casts` y las relaciones belongsTo(ProjectWork), belongsTo(User).
- [ ] `Route::resource('human_resources.overtime', WorkerOvertimeController::class)` bajo middleware `auth + permission:hr_overtime.{view|create|update}`; `create()` redirige a `human_resources.overtime.index`.
- [ ] `OvertimeDayRelease` se crea y edita desde la pantalla de `WorkerOvertime`; no tiene controller ni rutas propios.
- [ ] Existe `resources/views/human_resources/overtime/index.blade.php` que extiende `layouts.app` y monta un componente Livewire según docs/livewire-conventions.md.
- [ ] El módulo tiene su entrada en el menú de navegación (parcial de `resources/views/layouts/`) apuntando a `human_resources.overtime.index`.
- [ ] El index pagina con `paginate(25)`; búsqueda/filtros: —.
- [ ] Los errores de validación se muestran en el formulario y el modal de creación se reabre si hay errores.
- [ ] Eliminar pide confirmación previa.
- [ ] store/update/destroy de WorkerOvertime, OvertimeDayRelease registran NotificationService con `type` = nombre del modelo (también desde componentes Livewire).
- [ ] Los mensajes flash usan las llaves success / error / info.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-025]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
