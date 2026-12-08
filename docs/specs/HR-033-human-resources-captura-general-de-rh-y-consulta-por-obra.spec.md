---
spec_id: HR-033
type: ext-action
title: Captura general de RH y consulta por Obra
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

# HR-033 · Recursos Humanos — Captura general de RH y consulta por Obra

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** C2 · Nueva acción

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`
- `docs/livewire-conventions.md`

## 1. Propósito

Que RH jefe y RH ayudante registren la incidencia y las horas extra de cualquier persona de cualquier Obra, con filtros, y consulten el día de cada Obra. Hoy, en un día sin bloqueo, es una captura normal; un día pasado o bloqueado es una corrección directa: pide motivo, queda en la bitácora y, si el periodo ya cerró, genera ajuste (HR-042).

**Flujo de interacción**

1. RH abre Asistencias. Pestañas: "Captura general" y "Consulta por Obra".
2. Captura general: fecha (hoy por omisión), filtros Proyecto, Obra, cuadrilla, cargo, estado y búsqueda; casillas y aplicar incidencia en bloque; HE por persona. Si la fecha es pasada o el día está bloqueado, pide "Motivo" antes de aplicar.
3. Consulta por Obra: Obra y fecha; padrón con incidencias, HE, quién capturó, si el día está liberado o "Día sin liberar", y el botón "Habilitar captura al Supervisor (24 h)" (HR-024).

## 2. Módulo afectado

- **Módulo:** Recursos Humanos
- **Usa Livewire:** sí

**Comportamiento actual**

Después de HR-049 y HR-024, la única captura es la diaria por Obra de HR-024, para los supervisores de captura de cada Obra (RH captura ahí la Oficina). RH no tiene captura de cualquier persona ni consulta del día por Obra.

**Archivos que se tocan**

- app/Http/Controllers/DailyAttendanceController.php (de HR-024)
- app/Livewire/HumanResources/GeneralAttendance.php (nuevo)
- resources/views/human_resources/daily-attendance/general.blade.php
- routes/web.php

**Debe permanecer igual**

- La captura de Supervisor y Gerente (HR-024) y sus reglas de ventana.

**Riesgos**

- Una corrección directa sobre un periodo cerrado mueve dinero: siempre pide motivo y se ve en "Cambios después de la revisión" (HR-039).

## 3. Acción

- **Controller:** `DailyAttendanceController`
- **Método:** `general()`
- **Ruta:** `GET /human_resources/daily-attendance/general` → `human_resources.daily-attendance.general`
- **Respuesta:** vista
- **Quién puede ejecutarla:** RH jefe y RH ayudante (`hr_attendances.update` sin alcance de obra)
- **Disparador en la UI:** Menú Recursos Humanos → Asistencias (para RH abre esta vista en lugar de la captura por Obra)
- **Notificación:** sí — data: "Captura general de RH: {incidencia} a N trabajador(es) · dd/mm · motivo"

**Entrada esperada**

Filtros por query string: date, project_id, project_work_id, worker_group_id, position_category_id, state, q. Las capturas van al componente Livewire de la vista.

## 4. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-016, HR-019, HR-023, HR-024 y HR-025. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- RH registra a cualquier persona: la Obra del registro es la del registro existente o la de su asignación ese día; sin asignación ese día se rechaza "No tiene asignación ese día: asígnalo primero." (prototipo: `hrSetIncident`, D6-20).
- Corrección directa: si la fecha no es hoy, si el día tiene bloqueo (vacaciones, descanso aprobado o rechazado) o si RH escribe un motivo, la captura es forzada (ignora bloqueos y choques), source hr, change_reason "Corrección directa de RH: {motivo}". Sin motivo se rechaza "Es un día pasado o bloqueado: usa Corregir… con el motivo."
- En bloque: cada persona se valida aparte; un solo registro de bitácora con el resumen y los que no se aplicaron (prototipo: `hrSetIncidentBulk`).
- HE de cualquier persona y día con motivo (source hr, prototipo: `hrSetOvertime`).
- La columna de incentivo no aparece para quien no tiene `hr_incentives.view` (RH ayudante).
- Consulta por Obra: Obra, fecha y padrón con incidencia, HE (y si fueron "fuera de plazo"), quién capturó y cuándo; muestra si el día está liberado o "Día sin liberar" y permite habilitar o retirar la habilitación de 24 h.

## 5. Validaciones

| Campo | Regla |
|---|---|
| `reason` | required si la fecha no es hoy o el día está bloqueado\|string\|max:500 |
| `incident` | required\|in:(catálogo de HR-023) |

## 6. Excepciones a los docs

_Ninguna. Aplican todos los docs listados en la sección 0._

## 7. Preguntas abiertas

- [x] ¿RH ayudante también puede hacer correcciones directas de periodos ya cerrados (mueven dinero), o solo RH jefe? → **También RH ayudante: en el prototipo `hrSetIncident` no distingue entre RH jefe y RH ayudante (los dos tienen la Captura general) y la demo D6-20 la hace RH ayudante (cambia a alguien de LT Champayán el 15/09 con motivo). El ajuste que genera solo lo ve quien tiene montos.**

## 8. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

## 9. Orden de implementación

1. Ruta
2. Método en el controller
3. Disparador en la vista

## 10. Criterios de aceptación

- [ ] Existe la ruta `GET /human_resources/daily-attendance/general` con nombre `human_resources.daily-attendance.general` dentro del grupo de rutas existente.
- [ ] `DailyAttendanceController::general()` existe con return type `View`; los métodos existentes no cambian.
- [ ] La entrada se valida con `$request->validate()`: Filtros por query string: date, project_id, project_work_id, worker_group_id, position_category_id, state, q. Las capturas van al componente Livewire de la vista.
- [ ] Solo pueden ejecutarla: RH jefe y RH ayudante (`hr_attendances.update` sin alcance de obra).
- [ ] Registra NotificationService con data: "Captura general de RH: {incidencia} a N trabajador(es) · dd/mm · motivo".
- [ ] La acción se dispara desde: Menú Recursos Humanos → Asistencias (para RH abre esta vista en lugar de la captura por Obra).
- [ ] Permanece igual: La captura de Supervisor y Gerente (HR-024) y sus reglas de ventana.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-033]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
