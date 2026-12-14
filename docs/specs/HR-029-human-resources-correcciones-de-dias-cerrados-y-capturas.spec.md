---
spec_id: HR-029
type: new-module
variant: workflow
title: Correcciones de días cerrados y capturas retroactivas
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

# HR-029 · Recursos Humanos — Correcciones de días cerrados y capturas retroactivas

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** Módulo nuevo (CRUD + Workflow)

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`

## 1. Propósito

Que un día ya cerrado no se cambie desde campo sin que RH lo apruebe. El Supervisor o el Gerente pide la corrección de un día (cambio de incidencia) o el registro retroactivo de alguien que trabajó y no estaba en su padrón; RH aprueba o rechaza y la bitácora guarda quién pidió y quién aprobó.

**Flujo de interacción**

Supervisor / Gerente:
1. En un día cerrado o bloqueado, fila de la persona → "Solicitar corrección…": incidencia nueva y motivo.
2. "Registrar a alguien que no estaba en mi padrón…": persona, días e incidencia, con motivo.

RH (Bandeja de personal → Conflictos, e Incongruencias → Corrección pendiente):
3. Ve la incidencia actual y la pedida, días, Obra, motivo y quién pidió.
4. Aprueba o rechaza con nota.

## 2. Modelos

### AttendanceCorrection — tabla `attendance_corrections`

auditable: sí · soft_deletes: no

| Columna | Tipo | Null | Notas |
|---|---|---|---|
| `type` | string | no | change \| retro. |
| `worker_id` | foreignId | no |  |
| `project_work_id` | foreignId | no | Obra que pide. |
| `dates` | json | no | Un día en change; uno o varios en retro. |
| `current_incident` | string | sí | Incidencia al pedir (null = sin captura). |
| `new_incident` | string | no |  |
| `reason` | text | no |  |
| `requested_by_user_id` | foreignId | no |  |
| `status` | string | no | pending \| approved \| rejected. Default pending. |
| `resolved_by_user_id` | foreignId | sí |  |
| `resolved_at` | timestamp | sí |  |
| `resolution` | text | sí |  |

Relaciones:
- `belongsTo` → Worker (`worker_id`)
- `belongsTo` → ProjectWork (`project_work_id`)
- `belongsTo` → User (`requested_by_user_id`)

## 3. Rutas

- **Prefijo:** `/human_resources/attendance-corrections`
- **Nombres de ruta:** `human_resources.attendance-corrections.*`
- **Middleware:** `auth + permission:hr_corrections.{view|create|authorize}`

## 4. Vistas

Carpeta: `resources/views/human_resources/attendance-corrections` · layout: `layouts.app`

| Vista | Render | Comportamiento |
|---|---|---|
| `index.blade.php` | Blade | Para RH redirige a la Bandeja de personal, pestaña "Conflictos" (las correcciones se listan debajo de los conflictos de personal, con Aprobar / Rechazar). Para Supervisor/Gerente, sus solicitudes con estatus. |

**Búsqueda / filtros:** RH: Proyecto, Obra, tipo (cambio, retroactiva) y nombre

## 5. Estatus y transiciones

| Valor | Etiqueta | Puede pasar a |
|---|---|---|
| `pending` | Pendiente | approved, rejected |
| `approved` | Aprobada | — |
| `rejected` | Rechazada | — |

## 6. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-016, HR-019, HR-023 y HR-024. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- Cambio (change): se pide para un día de la persona en esa Obra que ya no se puede capturar (día liberado, otro día, descanso rechazado). Guarda la incidencia actual (prototipo: `requestCorrection`).
- Retroactiva (retro): uno o varios días pasados de una persona que no estaba en el padrón (prototipo: `requestRetro`). Alta en obra con fecha de inicio pasada la crea sola (HR-030).
- Aprobar (prototipo: `resolveCorrection`, D6-17): en retro, si ese día la persona no estaba asignada a esa Obra, se cierra su asignación anterior y se crea una nueva desde el primer día (source retroactive, HR-019); luego, en ambos tipos, se registra la incidencia en cada día sin importar bloqueos (source correction) con change_reason "Solicitada por {usuario}: {motivo}. Aprobó RH: {nota}". Rechazar no cambia nada.
- Mientras haya una corrección pendiente, el día se marca "Corrección pendiente" en la captura y en la nómina (HR-039).
- Avisos: al solicitante, las resueltas de los últimos 2 días: "Corrección aprobada: {nombre} dd/mm." / "Corrección rechazada: …".
- Bandeja personal (decisión de HR-024): al aprobar o rechazar una corrección o retroactiva, RH envía el resultado a la bandeja personal de quien la pidió con `NotificationService::sendToRecipients`, con el mismo texto del aviso. En una resolución en bloque se manda un solo mensaje por solicitante con el resumen agrupado por resultado, como agrupa los avisos el prototipo (`notifications`, rules.js:2528-2540).
- Las correcciones pendientes son uno de los tres tipos de Incongruencias (HR-034).
- Dirección consulta en solo lectura, como da la matriz implementada en HR-016 (`hr_corrections`: DIR V): ve la pestaña "Conflictos" de la Bandeja de personal con todas las solicitudes y su resolución, sin casillas ni botones. (Sin respaldo en el prototipo, donde Dirección no abre la Bandeja de personal; se respeta la matriz vigente.)
- Las correcciones y retroactivas no se borran ni se retiran: en el prototipo `requestCorrection`, `requestRetro` y `resolveCorrection` no tienen borrado ni retiro (rules.js:988-1024); solo un alta rechazada rechaza sus correcciones pendientes (`rejectAlta`). Una equivocada la rechaza RH con motivo (estatus rejected) y queda en el historial. No hay ruta destroy ni botón de eliminar para ningún rol.

## 7. Validaciones

| Campo | Regla |
|---|---|
| `type` | required\|in:change,retro |
| `dates` | required\|array\|min:1; cada uno date\|before_or_equal:today |
| `new_incident` | required\|in:(catálogo de HR-023) |
| `reason` | required\|string\|max:500 |
| `resolution` | required\|string\|max:500 |

## 8. Excepciones a los docs

Estas reglas de este spec **sustituyen** a las de docs/ solo para este cambio:

- No hay eliminar: los criterios generales "Eliminar pide confirmación previa" y el registro de NotificationService en destroy no aplican.
- No hay vistas show ni edit: se solicita en modales de la captura diaria y se resuelve en la Bandeja de personal.

## 9. Preguntas abiertas

- [x] ¿Una corrección de un periodo ya autorizado por Dirección se permite (genera ajuste en el siguiente periodo, HR-042) o se bloquea? → **Se permite y genera ajuste en el siguiente periodo abierto: en el prototipo `requestCorrection` y `resolveCorrection` no ven el estado del periodo y `autoAdjust` crea el ajuste para todo Proyecto cerrado, autorizado o no (rules.js:988-1024 y 2183). La demo D6-29 lo prueba con un periodo cerrado por RH.**

## 10. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

## 11. Orden de implementación

1. Migraciones (en orden de FKs)
2. Modelos: fillable, casts, relaciones
3. Controller(s) y rutas en routes/web.php
4. Vistas Blade y entrada en el menú de navegación

## 12. Criterios de aceptación

- [ ] `php artisan migrate` corre sin errores; las migraciones se crean en orden de dependencia de FKs.
- [ ] `AttendanceCorrection` declara `$fillable`, `$casts` y las relaciones belongsTo(Worker), belongsTo(ProjectWork), belongsTo(User).
- [ ] `Route::resource('human_resources.attendance-corrections', AttendanceCorrectionController::class)` bajo middleware `auth + permission:hr_corrections.{view|create|authorize}`; `create()` redirige a `human_resources.attendance-corrections.index`.
- [ ] Existe `resources/views/human_resources/attendance-corrections/index.blade.php` que extiende `layouts.app`.
- [ ] El módulo tiene su entrada en el menú de navegación (parcial de `resources/views/layouts/`) apuntando a `human_resources.attendance-corrections.index`.
- [ ] El index pagina con `paginate(25)`; búsqueda/filtros: RH: Proyecto, Obra, tipo (cambio, retroactiva) y nombre.
- [ ] Los errores de validación se muestran en el formulario y el modal de creación se reabre si hay errores.
- [ ] Eliminar pide confirmación previa.
- [ ] store/update/destroy de AttendanceCorrection registran NotificationService con `type` = nombre del modelo (también desde componentes Livewire).
- [ ] Los mensajes flash usan las llaves success / error / info.
- [ ] El estatus solo cambia por las transiciones declaradas en la tabla de estatus; una transición no permitida regresa con flash `error`.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-029]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
