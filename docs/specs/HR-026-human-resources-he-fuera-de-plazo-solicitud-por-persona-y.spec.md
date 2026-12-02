---
spec_id: HR-026
type: new-module
variant: workflow
title: HE fuera de plazo: solicitud por persona y aprobación de RH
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

# HR-026 · Recursos Humanos — HE fuera de plazo: solicitud por persona y aprobación de RH

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** Módulo nuevo (CRUD + Workflow)

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`

## 1. Propósito

Que las horas extra que no se capturaron antes de la hora límite se pidan a RH persona por persona, con horas y motivo, y que RH las apruebe o rechace (también en bloque) sin ver importes. Al aprobar, las horas quedan registradas como "fuera de plazo" en ese día con quién las pidió, quién las aprobó y por qué.

**Flujo de interacción**

Supervisor / Gerente:
1. En Asistencias, en la fila de una persona de un día pasado con la columna HE cerrada: "HE fuera de plazo…" → horas y motivo.
2. Una segunda solicitud de la misma persona y día se rechaza mientras la primera siga pendiente.

RH (Bandeja de personal → HE fuera de plazo):
3. Ve persona, Obra, día, horas, motivo y quién pidió; filtra por Proyecto u Obra.
4. Aprueba o rechaza (con motivo), una por una o seleccionadas.

## 2. Modelos

### LateOvertimeRequest — tabla `late_overtime_requests`

auditable: sí · soft_deletes: no

| Columna | Tipo | Null | Notas |
|---|---|---|---|
| `worker_id` | foreignId | no |  |
| `project_work_id` | foreignId | no |  |
| `date` | date | no | Día de las HE. |
| `hours` | decimal(10,2) | no | 1 a 16. |
| `reason` | text | no |  |
| `requested_by_user_id` | foreignId | no |  |
| `status` | string | no | pending \| approved \| rejected. Default pending. |
| `resolved_by_user_id` | foreignId | sí |  |
| `resolved_at` | timestamp | sí |  |
| `resolution` | text | sí | Nota de RH (obligatoria al rechazar). |

Relaciones:
- `belongsTo` → Worker (`worker_id`)
- `belongsTo` → ProjectWork (`project_work_id`)
- `belongsTo` → User (`requested_by_user_id`)

## 3. Rutas

- **Prefijo:** `/human_resources/late-overtime-requests`
- **Nombres de ruta:** `human_resources.late-overtime-requests.*`
- **Middleware:** `auth + permission:hr_overtime.{create|authorize}`

## 4. Vistas

Carpeta: `resources/views/human_resources/late-overtime-requests` · layout: `layouts.app`

| Vista | Render | Comportamiento |
|---|---|---|
| `index.blade.php` | Blade | Para RH redirige a la Bandeja de personal, pestaña "HE fuera de plazo" (tabla con casillas, Aprobar / Rechazar seleccionadas y por fila). Sin ninguna columna de importes. Para Supervisor/Gerente lista sus solicitudes con estatus. |

**Búsqueda / filtros:** RH: Proyecto, Obra y nombre

## 5. Estatus y transiciones

| Valor | Etiqueta | Puede pasar a |
|---|---|---|
| `pending` | Por aprobar | approved, rejected |
| `approved` | Aprobada | — |
| `rejected` | Rechazada | — |

## 6. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-016, HR-024 y HR-025. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- Validaciones de la solicitud, en este orden y con su mensaje (prototipo: `requestLateOvertime`, D6-03): la persona debe estar en una Obra del usuario; horas de 1 a 16 ("Captura las horas (de 1 a 16)."); solo días anteriores a hoy; si la ventana de ese día sigue abierta, "Las HE de ese día todavía se pueden capturar directamente."; la persona debía estar en el padrón de esa Obra ese día; motivo obligatorio; una sola pendiente por persona y día ("{nombre} ya tiene una solicitud de HE pendiente para ese día.").
- Aprobar registra las horas del día como WorkerOvertime source late (reemplaza las horas que hubiera) con change_reason "Solicitada por {usuario}: {motivo}. Aprobó RH: {nota}" y registra NotificationService "HE fuera de plazo aprobada" (antes y después en horas). Rechazar registra "HE fuera de plazo rechazadas" con el motivo (prototipo: `resolveLateOvertime`, D6-15).
- Aprobar o rechazar una ya resuelta responde "La solicitud ya fue resuelta.". En bloque, cada una guarda su propio registro y el resumen dice cuántas se aplicaron y cuáles no.
- La pestaña no muestra importes para nadie; el valor de las horas lo pone RH jefe en la nómina (HR-040). Las horas aprobadas después de la revisión aparecen en "Cambios después de la revisión" (HR-039).
- Avisos: a RH "N solicitud(es) de HE fuera de plazo por aprobar en la bandeja."; al solicitante, las resueltas de los últimos 2 días: "HE fuera de plazo resueltas por RH (N): {nombre} dd/mm: {estatus} (motivo)…".
- Bandeja personal (decisión de HR-024): al aprobar o rechazar una solicitud de HE fuera de plazo, RH envía el resultado a la bandeja personal de quien la pidió con `NotificationService::sendToRecipients`, con el mismo texto del aviso. En una resolución en bloque se manda un solo mensaje por solicitante con el resumen agrupado por resultado, como agrupa los avisos el prototipo (`notifications`, rules.js:2528-2540).
- Dirección consulta en solo lectura, como da la matriz implementada en HR-016 (`hr_overtime`: DIR V): ve la pestaña "HE fuera de plazo" de la Bandeja de personal con todas las solicitudes y su resolución, sin casillas ni botones. (Sin respaldo en el prototipo, donde Dirección no abre la Bandeja de personal; se respeta la matriz vigente.)
- Las solicitudes de HE fuera de plazo no se borran ni se retiran: en el prototipo `requestLateOvertime` y `resolveLateOvertime` no tienen borrado ni retiro y la pestaña solo ofrece Aprobar y Rechazar (rules.js:881-921). Una equivocada la rechaza RH con motivo (estatus rejected) y queda en el historial. No hay ruta destroy ni botón de eliminar para ningún rol.

## 7. Validaciones

| Campo | Regla |
|---|---|
| `hours` | required\|numeric\|min:1\|max:16 |
| `date` | required\|date\|before:today |
| `reason` | required\|string\|max:500 |
| `resolution` | required al rechazar\|string\|max:500 |

## 8. Excepciones a los docs

Estas reglas de este spec **sustituyen** a las de docs/ solo para este cambio:

- No hay eliminar: los criterios generales "Eliminar pide confirmación previa" y el registro de NotificationService en destroy no aplican.
- No hay vistas show ni edit: la solicitud se crea desde un modal en la captura diaria y se resuelve en la Bandeja de personal.

## 9. Preguntas abiertas

_Ninguna._

## 10. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

## 11. Orden de implementación

1. Migraciones (en orden de FKs)
2. Modelos: fillable, casts, relaciones
3. Controller(s) y rutas en routes/web.php
4. Vistas Blade y entrada en el menú de navegación

## 12. Criterios de aceptación

- [ ] `php artisan migrate` corre sin errores; las migraciones se crean en orden de dependencia de FKs.
- [ ] `LateOvertimeRequest` declara `$fillable`, `$casts` y las relaciones belongsTo(Worker), belongsTo(ProjectWork), belongsTo(User).
- [ ] `Route::resource('human_resources.late-overtime-requests', LateOvertimeRequestController::class)` bajo middleware `auth + permission:hr_overtime.{create|authorize}`; `create()` redirige a `human_resources.late-overtime-requests.index`.
- [ ] Existe `resources/views/human_resources/late-overtime-requests/index.blade.php` que extiende `layouts.app`.
- [ ] El módulo tiene su entrada en el menú de navegación (parcial de `resources/views/layouts/`) apuntando a `human_resources.late-overtime-requests.index`.
- [ ] El index pagina con `paginate(25)`; búsqueda/filtros: RH: Proyecto, Obra y nombre.
- [ ] Los errores de validación se muestran en el formulario y el modal de creación se reabre si hay errores.
- [ ] Eliminar pide confirmación previa.
- [ ] store/update/destroy de LateOvertimeRequest registran NotificationService con `type` = nombre del modelo (también desde componentes Livewire).
- [ ] Los mensajes flash usan las llaves success / error / info.
- [ ] El estatus solo cambia por las transiciones declaradas en la tabla de estatus; una transición no permitida regresa con flash `error`.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-026]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
