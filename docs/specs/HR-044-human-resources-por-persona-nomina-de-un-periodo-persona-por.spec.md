---
spec_id: HR-044
type: admin-view
location: page
title: Por persona: nómina de un periodo persona por persona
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
  - docs/livewire-conventions.md
open_questions: 0
---

# HR-044 · Recursos Humanos — Por persona: nómina de un periodo persona por persona

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** Vista de consulta · Administrativa · página propia

> ⚠ Estado: **Borrador**. No implementar hasta que el estado sea "aprobado".

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`
- `docs/livewire-conventions.md`

## 1. Propósito

Que Dirección y RH jefe consulten la nómina de un periodo persona por persona, con una línea por trabajador que suma todos sus Proyectos, y abran el detalle de cada Proyecto y cada día. Por omisión aparece todo el personal; los filtros se combinan y el CSV trae lo filtrado.

**Flujo de interacción**

1. Periodo (por omisión el último con nómina), búsqueda por persona, Proyecto, Obra y cuadrilla.
2. Tabla: persona, cuadrilla, Obras, días pagados, importe días, HE (horas e importe), incentivo, ajustes, reembolsos, devolución de caja, descuentos (préstamo, material, pensión, Infonavit, caja, otros), propuesto, final y diferencia.
3. Clic en una persona: por Proyecto, cada día con su incidencia y su valor.
4. "Exportar CSV".

## 2. Ruta

- **URI:** `GET /human_resources/payroll/people`
- **Nombre:** `human_resources.payroll.people`
- **Middleware:** `auth + permission:hr_reports.view`
- **Quién la ve:** RH jefe, Dirección y admin (`hr_reports.view` y `hr_amounts.view`)
- **Layout:** `layouts.app`

## 3. Fuentes de datos (solo lectura)

| Modelo | Filtro / condición | Campos visibles |
|---|---|---|
| PayrollProject / PayrollEntry / PayrollWorkerDeduction | Proyectos del periodo; filas congeladas si el Proyecto está cerrado y en vivo si no | Todas las columnas de la fila de HR-039 |
| Worker | No fusionados | Nombre, apodo, NSS, cargo, cuadrilla |

## 4. Indicadores

| Indicador | Cálculo | Agrupado por | Período | Presentación |
|---|---|---|---|---|
| Personas | Número de trabajadores distintos con fila en algún Proyecto del periodo |  | Periodo elegido | Encabezado |
| Total final | Suma del salario final de todas las filas filtradas |  | Periodo elegido | Encabezado |
| Total por persona | Suma por trabajador de cada columna de sus filas en todos los Proyectos (prototipo: workerTotals) | Trabajador | Periodo elegido | Tabla |

**Filtros del usuario**

| Filtro | Valor por defecto |
|---|---|
| Periodo | El último con nómina (D6-32 usa 04–10/09) |
| Búsqueda por nombre o apodo | vacío |
| Proyecto | Todos |
| Obra | Todas |
| Cuadrilla | Todas |

**Casos verificables**

- Sin filtros aparecen todas las personas con nómina en el periodo, con sus totales (D6-32).
- Una persona que trabajó en dos Proyectos aparece una vez; su detalle muestra los dos Proyectos y cada día.
- Filtrar por la cuadrilla Los Lobos y exportar: el CSV trae solo esas personas y sus totales cuadran con la pantalla.

## 5. Comportamiento

- **Interactividad Livewire:** sí
- **Caché:** no
- **Exportación:** no

## 6. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-016 y HR-039. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- Usa el servicio de cálculo de HR-039; no recalcula reglas aquí.
- Los filtros por Obra y cuadrilla usan la Obra y cuadrilla de la fila en cada Proyecto (la del último día pagado).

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

- [ ] La ruta `GET /human_resources/payroll/people` (`human_resources.payroll.people`) está bajo middleware `auth + permission:hr_reports.view` y la vista extiende `layouts.app`.
- [ ] La vista tiene su entrada en el menú de navegación (parcial de `resources/views/layouts/`).
- [ ] Solo la ven: RH jefe, Dirección y admin (`hr_reports.view` y `hr_amounts.view`). El resto recibe 403.
- [ ] Se consultan registros de `PayrollProject / PayrollEntry / PayrollWorkerDeduction` que cumplan: Proyectos del periodo; filas congeladas si el Proyecto está cerrado y en vivo si no.
- [ ] Se consultan registros de `Worker` que cumplan: No fusionados.
- [ ] El indicador «Personas» se calcula como: Número de trabajadores distintos con fila en algún Proyecto del periodo; período: Periodo elegido.
- [ ] El indicador «Total final» se calcula como: Suma del salario final de todas las filas filtradas; período: Periodo elegido.
- [ ] El indicador «Total por persona» se calcula como: Suma por trabajador de cada columna de sus filas en todos los Proyectos (prototipo: workerTotals); agrupado por Trabajador; período: Periodo elegido.
- [ ] Los indicadores se calculan con agregaciones en la base de datos o eager loading, sin consultas N+1.
- [ ] Filtro «Periodo» con valor por defecto: El último con nómina (D6-32 usa 04–10/09).
- [ ] Filtro «Búsqueda por nombre o apodo» con valor por defecto: vacío.
- [ ] Filtro «Proyecto» con valor por defecto: Todos.
- [ ] Filtro «Obra» con valor por defecto: Todas.
- [ ] Filtro «Cuadrilla» con valor por defecto: Todas.
- [ ] Caso verificable: Sin filtros aparecen todas las personas con nómina en el periodo, con sus totales (D6-32).
- [ ] Caso verificable: Una persona que trabajó en dos Proyectos aparece una vez; su detalle muestra los dos Proyectos y cada día.
- [ ] Caso verificable: Filtrar por la cuadrilla Los Lobos y exportar: el CSV trae solo esas personas y sus totales cuadran con la pantalla.
- [ ] Los filtros en vivo usan un componente Livewire según docs/livewire-conventions.md.
- [ ] No se exponen rutas de escritura ni se registra NotificationService.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-044]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
