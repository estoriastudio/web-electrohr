---
spec_id: HR-034
type: new-module
variant: crud
title: Incongruencias diarias y controles semanales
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

# HR-034 · Recursos Humanos — Incongruencias diarias y controles semanales

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** Módulo nuevo (CRUD)

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`

## 1. Propósito

Que a RH solo le lleguen tres tipos de incongruencia diaria, cada una con su acción de un clic (todo lo demás se previene en la captura), y que cada semana revise patrones raros y una muestra al azar para verificar en campo. Nada de esto detiene el pago.

**Flujo de interacción**

Incongruencias (contador en el menú):
1. Una sola lista con filtro por tipo; cada caso se resuelve ahí mismo: "Activo sin asignación" → Asignar (una persona o varias a la misma Obra); "Solicitado por más de una Obra" → Mover, Dejar donde está u Otra Obra; "Corrección pendiente" → Aprobar o rechazar con motivo.

Controles semanales:
2. Elige el periodo. Alertas: HE todos los días trabajados, 7 de 7 días trabajados, muchas solicitudes de corrección de un mismo usuario, 100 % Asistencia en bloque.
3. "Marcar como revisada" con nota.
4. "Generar muestra": 8 trabajador-día al azar para verificar en campo; cada uno se marca "Coincide" o "Discrepancia" con nota.

## 2. Modelos

### AttendanceAlertReview — tabla `attendance_alert_reviews`

auditable: sí · soft_deletes: no

| Columna | Tipo | Null | Notas |
|---|---|---|---|
| `period_start` | date | no | Viernes de inicio del periodo. |
| `alert_key` | string | no | Clave estable de la alerta (ej. OT-{worker_id}, 77-{worker_id}, CR-{user_id}, BK-{user_id}). Único junto con period_start. |
| `note` | text | no |  |
| `reviewed_by_user_id` | foreignId | no |  |
| `reviewed_at` | timestamp | no |  |

Relaciones:
- `belongsTo` → User (`reviewed_by_user_id`)

### FieldAuditItem — tabla `field_audit_items` · detalle de AttendanceAlertReview (sin pantalla propia)

auditable: sí · soft_deletes: no

| Columna | Tipo | Null | Notas |
|---|---|---|---|
| `period_start` | date | no |  |
| `worker_attendance_id` | foreignId | no | Registro a verificar. |
| `generated_by_user_id` | foreignId | no |  |
| `result` | string | sí | ok \| mismatch. Null = sin verificar. |
| `note` | text | sí | Obligatoria en discrepancia. |
| `checked_by_user_id` | foreignId | sí |  |
| `checked_at` | timestamp | sí |  |

Relaciones:
- `belongsTo` → WorkerAttendance (`worker_attendance_id`)
- `belongsTo` → User (`generated_by_user_id`)

## 3. Rutas

- **Prefijo:** `/human_resources/controls`
- **Nombres de ruta:** `human_resources.controls.*`
- **Middleware:** `auth + permission:hr_controls.{view|update}`

## 4. Vistas

Carpeta: `resources/views/human_resources/controls` · layout: `layouts.app`

| Vista | Render | Comportamiento |
|---|---|---|
| `index.blade.php` | Blade | Incongruencias: una sola lista (solo los tres tipos; primero conflictos y correcciones) con persona, contexto para decidir (última Obra, quién lo pide o qué cambia) y la acción en la fila, sin salir de la pantalla; el número total va en el menú. |
| `show.blade.php` | Blade | Controles semanales (ruta /human_resources/controls/weekly?period=): selector de periodo, alertas con su detalle y "Marcar como revisada", y la muestra de auditoría con su resultado. |

**Búsqueda / filtros:** Incongruencias: filtro por tipo y búsqueda por nombre. Controles: periodo

## 5. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-016, HR-019, HR-021, HR-023, HR-024, HR-025 y HR-029. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- Incongruencias, solo tres tipos (prototipo: `computeInconsistencies`, D6-21): Activo sin asignación (activo sin asignación vigente, ni Obra ni Oficina); Solicitado por más de una Obra (líneas pendientes de dos Obras, o de una Obra distinta a su asignación vigente; mensaje "vigente en X · pedido por Y · pedido por Z"); Corrección pendiente (HR-029, con el día, el cambio y "Pidió {usuario}: {motivo}"). Se calculan al abrir; no se guardan.
- Alertas del periodo (prototipo: `patternAlerts`): "Horas extra todos los días trabajados" (4 o más días trabajados y todos con HE); "7 de 7 días trabajados"; "Muchas solicitudes de corrección" (3 o más del mismo usuario en el periodo); "100 % Asistencia en bloque" (un usuario aplicó Asistencia en bloque a todo su padrón 3 o más días del periodo, con AttendanceBulkCapture de HR-024). Se calculan; la revisión se guarda en AttendanceAlertReview.
- Muestra de auditoría (prototipo: `generateAuditSample`): 8 registros al azar del periodo con incidencia trabajada, de Obras (no Oficina) y anteriores a hoy. La semilla sale del periodo, así que regenerarla da la misma muestra. Una muestra por periodo.
- Aviso a RH los lunes y viernes: "Controles semanales: N alerta(s) del periodo anterior." y cada día el resumen "Activo sin asignación: N · Solicitado por más de una Obra: N · Corrección pendiente: N".
- Nada de esta pantalla bloquea la revisión, el cierre ni la autorización de la nómina.

## 6. Validaciones

| Campo | Regla |
|---|---|
| `note` | required\|string\|max:500 (alerta revisada y discrepancia) |
| `result` | required\|in:ok,mismatch |

## 7. Excepciones a los docs

Estas reglas de este spec **sustituyen** a las de docs/ solo para este cambio:

- No hay create, edit ni destroy de CRUD: las alertas y la muestra se calculan; solo se guardan la revisión de una alerta (POST) y el resultado de cada trabajador-día de la muestra (PATCH).

## 8. Preguntas abiertas

- [x] ¿Los umbrales (4 días con HE, 3 correcciones, 3 días de bloque al 100 %, muestra de 8) son los definitivos? → **Sí, son los del prototipo: `patternAlerts` (worked.length ≥ 4 con HE todos los días, 7 de 7, n ≥ 3 correcciones, set.size ≥ 3 días de bloque) y `generateAuditSample` (n = 8), rules.js:2443-2490; demo D6-21.**

## 9. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

## 10. Orden de implementación

1. Migraciones (en orden de FKs)
2. Modelos: fillable, casts, relaciones
3. Controller(s) y rutas en routes/web.php
4. Vistas Blade y entrada en el menú de navegación

## 11. Criterios de aceptación

- [ ] `php artisan migrate` corre sin errores; las migraciones se crean en orden de dependencia de FKs.
- [ ] `AttendanceAlertReview` declara `$fillable`, `$casts` y las relaciones belongsTo(User).
- [ ] `FieldAuditItem` declara `$fillable`, `$casts` y las relaciones belongsTo(WorkerAttendance), belongsTo(User).
- [ ] `Route::resource('human_resources.controls', AttendanceAlertReviewController::class)` bajo middleware `auth + permission:hr_controls.{view|update}`; `create()` redirige a `human_resources.controls.index`.
- [ ] `FieldAuditItem` se crea y edita desde la pantalla de `AttendanceAlertReview`; no tiene controller ni rutas propios.
- [ ] Existe `resources/views/human_resources/controls/index.blade.php` que extiende `layouts.app`.
- [ ] Existe `resources/views/human_resources/controls/show.blade.php` que extiende `layouts.app`.
- [ ] El módulo tiene su entrada en el menú de navegación (parcial de `resources/views/layouts/`) apuntando a `human_resources.controls.index`.
- [ ] El index pagina con `paginate(25)`; búsqueda/filtros: Incongruencias: filtro por tipo y búsqueda por nombre. Controles: periodo.
- [ ] Los errores de validación se muestran en el formulario y el modal de creación se reabre si hay errores.
- [ ] Eliminar pide confirmación previa.
- [ ] store/update/destroy de AttendanceAlertReview, FieldAuditItem registran NotificationService con `type` = nombre del modelo (también desde componentes Livewire).
- [ ] Los mensajes flash usan las llaves success / error / info.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-034]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
