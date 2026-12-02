---
spec_id: HR-027
type: new-module
variant: workflow
title: Descansos propuestos por Obra y aprobados por RH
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

# HR-027 · Recursos Humanos — Descansos propuestos por Obra y aprobados por RH

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** Módulo nuevo (CRUD + Workflow)

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`

## 1. Propósito

Que los días de descanso los proponga el Supervisor o el Gerente y los apruebe RH viendo el último descanso de cada persona. Solo un día aprobado se puede capturar como Descanso o Descanso trabajado. Un descanso rechazado deja esos días como Falta bloqueada (si trabajó, se pide corrección).

**Flujo de interacción**

Supervisor / Gerente:
1. "Proponer descanso…" desde Asistencias, Mis trabajadores o el perfil: elige personas o una cuadrilla, uno o varios días (de hoy en adelante) y motivo. Cada persona muestra su último descanso (fecha, Obra, hace cuántos días).
2. En Asistencias, abajo, "Descansos de esta Obra": sus propuestas con estatus.

RH (Bandeja de personal → Descansos):
3. Filtra por Proyecto y Obra; columna "Último descanso (Obra)" y días trabajados desde entonces.
4. Marca la casilla del encabezado → "Aprobar seleccionadas"; o "Rechazar…" con motivo.
5. Las vencidas (sin días por aprobar) aparecen como "Vencido".

## 2. Modelos

### RestRequest — tabla `rest_requests`

auditable: sí · soft_deletes: no

| Columna | Tipo | Null | Notas |
|---|---|---|---|
| `worker_id` | foreignId | no |  |
| `project_work_id` | foreignId | no | Obra que propone. |
| `dates` | json | no | Días propuestos (ordenados, sin repetir). |
| `approved_dates` | json | sí | Días aprobados (los que aún se podían aprobar al resolver). |
| `rejected_dates` | json | sí | Días que quedan como Falta bloqueada al rechazar. |
| `reason` | string | sí |  |
| `proposed_by_user_id` | foreignId | no |  |
| `status` | string | no | pending \| approved \| rejected \| cancelled. Default pending. "Vencido" se calcula. |
| `resolved_by_user_id` | foreignId | sí | Null cuando lo cancela el sistema por una baja. |
| `resolved_at` | timestamp | sí |  |
| `resolution` | text | sí |  |

Relaciones:
- `belongsTo` → Worker (`worker_id`)
- `belongsTo` → ProjectWork (`project_work_id`)
- `belongsTo` → User (`proposed_by_user_id`)

## 3. Rutas

- **Prefijo:** `/human_resources/rest-requests`
- **Nombres de ruta:** `human_resources.rest-requests.*`
- **Middleware:** `auth + permission:hr_rest_requests.{view|create|authorize}`

## 4. Vistas

Carpeta: `resources/views/human_resources/rest-requests` · layout: `layouts.app`

| Vista | Render | Comportamiento |
|---|---|---|
| `index.blade.php` | Blade | Para RH redirige a la Bandeja de personal, pestaña "Descansos": tabla con casillas, días (los que ya pasaron, tachados), motivo, quién propuso, último descanso (fecha · Obra) y días trabajados desde entonces; acciones por fila y en bloque. Para Supervisor/Gerente, sus propuestas. El bloque "Descansos de esta Obra" se muestra también en la captura diaria (HR-024). |

**Búsqueda / filtros:** RH: Proyecto, Obra y nombre

## 5. Estatus y transiciones

| Valor | Etiqueta | Puede pasar a |
|---|---|---|
| `pending` | Por aprobar | approved, rejected, cancelled |
| `approved` | Aprobado | cancelled (baja) |
| `rejected` | Rechazado | — |
| `cancelled` | Cancelado por baja | — |

## 6. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-016, HR-019, HR-023 y HR-024. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- Al proponer, cada persona se valida aparte y las que fallan se informan con su motivo (prototipo: `restProblem`, D6-05): elige al menos un día; debe estar en una Obra del usuario; "solo se proponen días de hoy en adelante"; debe estar en el padrón de esa Obra cada día; "el dd/mm ya está capturado"; "tiene vacaciones el dd/mm"; "ya tiene un descanso propuesto o aprobado el dd/mm".
- Días aprobables = de hoy en adelante, sin captura y sin vacaciones. Una propuesta pendiente sin días aprobables es "Vencido" y ya no se resuelve (prototipo: `approvableDates`, `restStatus`).
- Aprobar guarda approved_dates = días aprobables (los demás se descartan y el resumen lo dice). Rechazar pide motivo y guarda rejected_dates = días aprobables: esos días son Falta bloqueada en la captura (prototipo: `resolveRest`, V6.14, D6-13).
- Un día con descanso aprobado aparece precargado como Descanso y solo admite Descanso o Descanso trabajado; uno con descanso rechazado, Falta, salvo que tenga vacaciones o descanso aprobado (gana el aprobado).
- Último descanso (prototipo: `lastRest`): el día más reciente hasta hoy capturado como Descanso (o descanso aprobado ya alcanzado), su Obra, hace cuántos días, cuántos días trabajados desde entonces y el próximo descanso aprobado. Se muestra al proponer y en la bandeja. No hay mínimo obligatorio.
- En bloque cada propuesta guarda su propio registro ("Descanso aprobado" con el último descanso como antes).
- Avisos: a RH "N descanso(s) propuesto(s) por aprobar en la bandeja."; al que propuso, agrupados por resultado de los últimos 2 días: "Descansos aprobados (N): {nombre} (días)…" / "Descansos rechazados (N): … Motivo: …".
- Bandeja personal (decisión de HR-024): al aprobar o rechazar una propuesta de descanso, RH envía el resultado a la bandeja personal de quien la pidió con `NotificationService::sendToRecipients`, con el mismo texto del aviso. En una resolución en bloque se manda un solo mensaje por solicitante con el resumen agrupado por resultado, como agrupa los avisos el prototipo (`notifications`, rules.js:2528-2540).
- Dirección consulta en solo lectura, como da la matriz implementada en HR-016 (`hr_rest_requests`: DIR V): ve la pestaña "Descansos" de la Bandeja de personal con todas las solicitudes y su resolución, sin casillas ni botones. (Sin respaldo en el prototipo, donde Dirección no abre la Bandeja de personal; se respeta la matriz vigente.)
- Las propuestas de descanso no se borran ni se retiran: en el prototipo `proposeRest` y `resolveRest` no tienen borrado ni retiro; solo las cancela una baja (`cancelAfterBaja`, rules.js:447-463) y las que llegan a su día sin respuesta quedan "Vencido". Una equivocada la rechaza RH con motivo (estatus rejected) y queda en el historial. No hay ruta destroy ni botón de eliminar para ningún rol.

## 7. Validaciones

| Campo | Regla |
|---|---|
| `worker_ids` | required\|array\|min:1 |
| `dates` | required\|array\|min:1; cada uno date entre hoy y hoy + 13 días (prototipo attendance.js:197, "hoy y las próximas 2 semanas") |
| `reason` | nullable\|string\|max:255 |
| `resolution` | required al rechazar\|string\|max:500 |

## 8. Excepciones a los docs

Estas reglas de este spec **sustituyen** a las de docs/ solo para este cambio:

- No hay eliminar: los criterios generales "Eliminar pide confirmación previa" y el registro de NotificationService en destroy no aplican.
- No hay vistas show ni edit: se propone en modales y se resuelve en la Bandeja de personal.

## 9. Preguntas abiertas

- [x] ¿Hay un límite de días hacia adelante para proponer descansos (ej. la semana en curso y la siguiente)? → **Sí: hoy y los 13 días siguientes. El diálogo "Proponer descanso" del prototipo solo ofrece esos 14 días ("Días de descanso (hoy y las próximas 2 semanas)", attendance.js:197 y 209).**
- [x] ¿El descanso dominical se sigue proponiendo cada semana, o se puede programar como regla fija por Obra? → **Se propone cada vez; no hay regla fija por Obra. En el prototipo todo descanso nace de `proposeRest`; el descanso dominical de la demo son propuestas aprobadas una por domingo ("Descanso semanal", "Programación semanal", seed-demo6.js) y el paso D6-05 propone el domingo 20/09 por cuadrilla.**

## 10. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

## 11. Orden de implementación

1. Migraciones (en orden de FKs)
2. Modelos: fillable, casts, relaciones
3. Controller(s) y rutas en routes/web.php
4. Vistas Blade y entrada en el menú de navegación

## 12. Criterios de aceptación

- [ ] `php artisan migrate` corre sin errores; las migraciones se crean en orden de dependencia de FKs.
- [ ] `RestRequest` declara `$fillable`, `$casts` y las relaciones belongsTo(Worker), belongsTo(ProjectWork), belongsTo(User).
- [ ] `Route::resource('human_resources.rest-requests', RestRequestController::class)` bajo middleware `auth + permission:hr_rest_requests.{view|create|authorize}`; `create()` redirige a `human_resources.rest-requests.index`.
- [ ] Existe `resources/views/human_resources/rest-requests/index.blade.php` que extiende `layouts.app`.
- [ ] El módulo tiene su entrada en el menú de navegación (parcial de `resources/views/layouts/`) apuntando a `human_resources.rest-requests.index`.
- [ ] El index pagina con `paginate(25)`; búsqueda/filtros: RH: Proyecto, Obra y nombre.
- [ ] Los errores de validación se muestran en el formulario y el modal de creación se reabre si hay errores.
- [ ] Eliminar pide confirmación previa.
- [ ] store/update/destroy de RestRequest registran NotificationService con `type` = nombre del modelo (también desde componentes Livewire).
- [ ] Los mensajes flash usan las llaves success / error / info.
- [ ] El estatus solo cambia por las transiciones declaradas en la tabla de estatus; una transición no permitida regresa con flash `error`.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-027]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
