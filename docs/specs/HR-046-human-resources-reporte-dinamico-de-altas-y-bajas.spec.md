---
spec_id: HR-046
type: admin-view
location: page
title: Reporte dinámico de altas y bajas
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

# HR-046 · Recursos Humanos — Reporte dinámico de altas y bajas

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** Vista de consulta · Administrativa · página propia

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`
- `docs/livewire-conventions.md`

## 1. Propósito

Ver cuánta gente entró y salió en un rango de fechas, agrupada como se necesite: filas por Obra, Proyecto, cuadrilla, cargo o motivo y columnas por semana o mes; cada celda con altas, bajas y neto. Sin montos.

**Flujo de interacción**

1. Fechas desde y hasta; filtros tipo (alta, baja), Proyecto, Obra, cuadrilla, cargo y motivo.
2. Filas por: Obra, Proyecto, Cuadrilla, Cargo o Motivo. Columnas por: Semana o Mes. Medida: altas, bajas, neto o ambas.
3. Totales por fila y columna; abajo, el detalle (fecha, tipo, persona, Obra, cuadrilla, cargo, motivo).
4. Exporta CSV.

## 2. Ruta

- **URI:** `GET /human_resources/reports/staff-movements`
- **Nombre:** `human_resources.reports.staff-movements`
- **Middleware:** `auth + permission:hr_movements_report.view`
- **Quién la ve:** RH jefe, RH ayudante, Dirección y admin (`hr_movements_report.view`)
- **Layout:** `layouts.app`

## 3. Fuentes de datos (solo lectura)

| Modelo | Filtro / condición | Campos visibles |
|---|---|---|
| Worker | Alta = hire_date, o field_start_date si vino de un alta en obra (HR-030); dentro del rango; sin fusionados | Nombre, cargo, cuadrilla |
| WorkerTermination | Bajas con fecha en el rango que no se cancelaron | Fecha, motivo |
| WorkerAssignment | Asignación en la fecha del movimiento (o la última antes) | Proyecto y Obra |

## 4. Indicadores

| Indicador | Cálculo | Agrupado por | Período | Presentación |
|---|---|---|---|---|
| Altas | Número de altas | Fila elegida | Semana (viernes a jueves) o mes | Celda |
| Bajas | Número de bajas | Fila elegida | Semana o mes | Celda |
| Neto | Altas − bajas | Fila elegida | Semana o mes | Celda |

**Filtros del usuario**

| Filtro | Valor por defecto |
|---|---|
| Desde / hasta | Últimos 90 días a hoy (prototipo movements.js:31) |
| Filas | Obra |
| Columnas | Mes |
| Medida | Ambas |

**Casos verificables**

- Las altas del 01/09 (arranque) y del 07/09 (refuerzo de Microsoft) y las bajas aparecen en su semana (D6-34).
- Los totales de la tabla cuadran con el detalle (D6-34).
- Motivo de alta: "Alta en obra" o "Contratación"; de baja: el motivo de la baja.

## 5. Comportamiento

- **Interactividad Livewire:** sí
- **Caché:** no
- **Exportación:** no

## 6. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-016, HR-019, HR-030 y HR-032. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- Reglas del prototipo `staffMovements`.

## 7. Validaciones

_Convenciones de docs/controller-structure-and-notifications.md §4._

## 8. Excepciones a los docs

_Ninguna. Aplican todos los docs listados en la sección 0._

## 9. Preguntas abiertas

_Ninguna._

## 10. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

## 11. Orden de implementación

1. Ruta bajo middleware y controller de lectura con permisos
2. Consulta de indicadores (agregaciones/scopes, caché)
3. Componente Livewire
4. Vista con layout de la app y entrada en el menú

## 12. Criterios de aceptación

- [ ] La ruta `GET /human_resources/reports/staff-movements` (`human_resources.reports.staff-movements`) está bajo middleware `auth + permission:hr_movements_report.view` y la vista extiende `layouts.app`.
- [ ] La vista tiene su entrada en el menú de navegación (parcial de `resources/views/layouts/`).
- [ ] Solo la ven: RH jefe, RH ayudante, Dirección y admin (`hr_movements_report.view`). El resto recibe 403.
- [ ] Se consultan registros de `Worker` que cumplan: Alta = hire_date, o field_start_date si vino de un alta en obra (HR-030); dentro del rango; sin fusionados.
- [ ] Se consultan registros de `WorkerTermination` que cumplan: Bajas con fecha en el rango que no se cancelaron.
- [ ] Se consultan registros de `WorkerAssignment` que cumplan: Asignación en la fecha del movimiento (o la última antes).
- [ ] El indicador «Altas» se calcula como: Número de altas; agrupado por Fila elegida; período: Semana (viernes a jueves) o mes.
- [ ] El indicador «Bajas» se calcula como: Número de bajas; agrupado por Fila elegida; período: Semana o mes.
- [ ] El indicador «Neto» se calcula como: Altas − bajas; agrupado por Fila elegida; período: Semana o mes.
- [ ] Los indicadores se calculan con agregaciones en la base de datos o eager loading, sin consultas N+1.
- [ ] Filtro «Desde / hasta» con valor por defecto: Últimos 90 días a hoy (prototipo movements.js:31).
- [ ] Filtro «Filas» con valor por defecto: Obra.
- [ ] Filtro «Columnas» con valor por defecto: Mes.
- [ ] Filtro «Medida» con valor por defecto: Ambas.
- [ ] Caso verificable: Las altas del 01/09 (arranque) y del 07/09 (refuerzo de Microsoft) y las bajas aparecen en su semana (D6-34).
- [ ] Caso verificable: Los totales de la tabla cuadran con el detalle (D6-34).
- [ ] Caso verificable: Motivo de alta: "Alta en obra" o "Contratación"; de baja: el motivo de la baja.
- [ ] Los filtros en vivo usan un componente Livewire según docs/livewire-conventions.md.
- [ ] No se exponen rutas de escritura ni se registra NotificationService.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-046]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
