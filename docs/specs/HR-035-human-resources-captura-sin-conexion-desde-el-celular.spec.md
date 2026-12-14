---
spec_id: HR-035
type: new-module
variant: listing
title: Captura sin conexión desde el celular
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
open_questions: 3
---

# HR-035 · Recursos Humanos — Captura sin conexión desde el celular

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** Módulo nuevo (Solo listado)

> ⚠ Estado: **Borrador**. No implementar hasta que el estado sea "aprobado".

> ⚠ 3 pregunta(s) abierta(s). Ver "Preguntas abiertas".

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`

## 1. Propósito

POSPUESTO (decisión del equipo 2026-12-01): queda fuera del paquete RH v6; por ahora la captura requiere señal. No implementar ni aprobar hasta retomarlo. Objetivo cuando se retome: que el Supervisor capture aunque en la Obra no haya señal: el celular guarda las capturas y las envía cuando vuelve la conexión. Lo que llega tarde (más de 48 horas), choca con otro registro o no está permitido ese día se rechaza en el servidor y el Supervisor lo ve en sus avisos para pedir corrección. Nada se aplica en silencio.

**Flujo de interacción**

1. Sin señal, el Supervisor captura en Asistencias como siempre; la pantalla muestra "Sin conexión: N captura(s) por enviar".
2. Al volver la señal, el celular envía la cola.
3. El servidor aplica las válidas y rechaza las demás con su motivo.
4. El Supervisor ve en Avisos cada captura no aplicada y pide corrección (HR-029).

## 2. Modelos

### AttendanceSyncRejection — tabla `attendance_sync_rejections`

auditable: no · soft_deletes: no

| Columna | Tipo | Null | Notas |
|---|---|---|---|
| `worker_id` | foreignId | no |  |
| `date` | date | no |  |
| `project_work_id` | foreignId | no |  |
| `incident` | string | no |  |
| `captured_by_user_id` | foreignId | no |  |
| `captured_at` | timestamp | no | Hora de captura en el celular. |
| `reason` | text | no | Motivo del rechazo. |

Relaciones:
- `belongsTo` → Worker (`worker_id`)
- `belongsTo` → ProjectWork (`project_work_id`)
- `belongsTo` → User (`captured_by_user_id`)

## 3. Rutas

- **Prefijo:** `/human_resources/attendance-sync-rejections`
- **Nombres de ruta:** `human_resources.attendance-sync-rejections.*`
- **Middleware:** `auth + permission:hr_attendances.create`

## 4. Vistas

Carpeta: `resources/views/human_resources/attendance-sync-rejections` · layout: `layouts.app`

| Vista | Render | Comportamiento |
|---|---|---|
| `index.blade.php` | Blade | Para RH: capturas sin conexión rechazadas con persona, día, Obra, incidencia, quién y cuándo capturó, cuándo llegó y motivo. |

**Búsqueda / filtros:** Para RH: Obra, usuario y fecha

## 5. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-023, HR-024 y HR-029. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- Endpoint POST /human_resources/daily-attendance/sync con la lista de capturas {worker_id, date, project_work_id, incident, captured_at}. Usa la sesión del usuario (no API).
- Por captura, en este orden (prototipo: `ingestOfflineCaptures`, D6-25): más de 48 h entre captured_at y la llegada → "Llegó N h después de capturarse (máximo 48 h)"; ya hay otro registro con otra Obra o incidencia → "Ya había otro registro ({Obra}: {incidencia}, por {usuario})"; la incidencia no está permitida ese día → "Día con descanso aprobado por RH: solo Descanso o Descanso trabajado" (o vacaciones, o descanso rechazado, o "Incidencia no permitida en un día normal"). Si es igual a la existente no hace nada.
- Las válidas se guardan con source offline y captured_at del celular. Un solo registro de bitácora "Sincronización sin conexión: N aplicada(s), M rechazada(s)".
- Aviso al Supervisor por cada rechazo: "Captura sin conexión no aplicada ({nombre}, dd/mm): {motivo}. Solicita corrección."
- El celular guarda la cola en el navegador (IndexedDB o localStorage) y la envía sola al recuperar la conexión; no se pierde al cerrar la pestaña.

## 6. Validaciones

| Campo | Regla |
|---|---|
| `captures` | required\|array\|max:500 |
| `captures.*.captured_at` | required\|date |

## 7. Excepciones a los docs

_Ninguna. Aplican todos los docs listados en la sección 0._

## 8. Preguntas abiertas

- [ ] ¿Cuánto trabajo sin señal se espera en obra? Esto define si basta con una cola en la página de captura o se necesita una app instalable (PWA con service worker).
- [ ] El perfil excluye cambios a vite.config.js / package.json. Si se necesita un service worker o una librería de IndexedDB, ¿se autoriza?
- [ ] ¿Qué pasa si la sesión del celular expiró cuando vuelve la señal (Fortify)? ¿Se guarda la cola hasta que el usuario vuelva a entrar?

## 9. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

**Además, fuera de alcance en este spec:**

- App nativa de celular.

## 10. Orden de implementación

1. Migraciones (en orden de FKs)
2. Modelos: fillable, casts, relaciones
3. Controller(s) y rutas en routes/web.php
4. Vistas Blade y entrada en el menú de navegación

## 11. Criterios de aceptación

- [ ] `php artisan migrate` corre sin errores; las migraciones se crean en orden de dependencia de FKs.
- [ ] `AttendanceSyncRejection` declara `$fillable`, `$casts` y las relaciones belongsTo(Worker), belongsTo(ProjectWork), belongsTo(User).
- [ ] Solo existen las rutas `human_resources.attendance-sync-rejections.index` y `human_resources.attendance-sync-rejections.show` bajo middleware `auth + permission:hr_attendances.create`. No existen store/update/destroy.
- [ ] Existe `resources/views/human_resources/attendance-sync-rejections/index.blade.php` que extiende `layouts.app`.
- [ ] El módulo tiene su entrada en el menú de navegación (parcial de `resources/views/layouts/`) apuntando a `human_resources.attendance-sync-rejections.index`.
- [ ] El index pagina con `paginate(25)`; búsqueda/filtros: Para RH: Obra, usuario y fecha.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-035]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
