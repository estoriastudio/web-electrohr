---
spec_id: HR-045
type: admin-view
location: page
title: Costos de mano de obra por Gerente, Proyecto y Obra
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

# HR-045 · Recursos Humanos — Costos de mano de obra por Gerente, Proyecto y Obra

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

Cuánto cuesta la mano de obra de cada Obra en un rango de periodos, agrupado por Gerente, Proyecto u Obra. El costo de un día va a la Obra donde se registró, salvo la parte que se prestó como apoyo a otra Obra; las HE van a donde se trabajaron; el incentivo se reparte como los días; ajustes y diferencias van a la Obra de la persona. Los descuentos no son costo.

**Flujo de interacción**

1. Rango de periodos (desde, hasta), agrupar por Gerente, Proyecto u Obra; filtros Gerente, Proyecto y Obra.
2. Tabla ordenable: personal, días pagados, costo propio, apoyos recibidos y enviados, HE, incentivo, ajustes, diferencia y total.
3. Exporta CSV.

## 2. Ruta

- **URI:** `GET /human_resources/payroll/costs`
- **Nombre:** `human_resources.payroll.costs`
- **Middleware:** `auth + permission:hr_reports.view`
- **Quién la ve:** RH jefe, Dirección y admin (`hr_reports.view` y `hr_amounts.view`)
- **Layout:** `layouts.app`

## 3. Fuentes de datos (solo lectura)

| Modelo | Filtro / condición | Campos visibles |
|---|---|---|
| PayrollProject / PayrollEntry | Periodos del rango; filas congeladas o en vivo (HR-039) | Días con su Obra e importe, HE por Obra de cargo, incentivo, ajustes, diferencia |
| WorkerSupport | Días del rango | Obra origen, Obra destino, fracción |
| Project / ProjectWork | Todas, incluida la Oficina, que se marca "Indirecto" (prototipo costs.js:64 y 133) | Nombre, Gerente |

## 4. Indicadores

| Indicador | Cálculo | Agrupado por | Período | Presentación |
|---|---|---|---|---|
| Costo propio | Suma del importe de los días registrados en la Obra menos la parte movida por apoyos (medio día 50 %, día completo 100 %) | Obra / Proyecto / Gerente | Rango de periodos | Columna |
| Apoyos recibidos / enviados | Parte del importe del día que un apoyo mueve de la Obra origen a la destino | Obra | Rango | Columnas |
| HE | Importe de HE de la fila repartido por las horas cargadas a cada Obra (charge_project_work_id) | Obra | Rango | Columna |
| Incentivo | Importe del incentivo repartido en proporción al costo de días de cada Obra | Obra | Rango | Columna |
| Ajustes y diferencia | Ajustes del periodo y salario final − propuesto, a la Obra de la fila | Obra | Rango | Columnas |
| Personal | Personas distintas con algún día pagado en la Obra | Obra / Proyecto / Gerente | Rango | Columna |
| Total | Costo propio + apoyos recibidos + HE + incentivo + ajustes + diferencia | Obra / Proyecto / Gerente | Rango | Columna |

**Filtros del usuario**

| Filtro | Valor por defecto |
|---|---|
| Desde (periodo) | El último periodo terminado (prototipo costs.js:78) |
| Hasta (periodo) | El mismo periodo |
| Agrupar por | Proyecto |
| Gerente / Proyecto / Obra | Todos |

**Casos verificables**

- El apoyo de medio día del 15/09 de un operador de Línea de transmisión a Subestación pasa la mitad del costo de ese día de Línea de transmisión a Subestación (D6-31).
- Agrupado por Gerente, el personal de cada Gerente cuadra con la gente asignada a las Obras de sus Proyectos (D6-31).
- Los descuentos (préstamo, pensión, Infonavit, caja) no cambian el costo.

## 5. Comportamiento

- **Interactividad Livewire:** sí
- **Caché:** no
- **Exportación:** no

## 6. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-016, HR-024 y HR-039. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- Reparto según el prototipo (`siteCosts`).
- Es el único reporte de costos: los anteriores ("Costo por obra" y "Costo por cuadrilla") los retiró HR-049 (decisión del equipo 2026-12-01).
- Con 7 semanas de captura y 300 personas la vista responde en menos de medio segundo (D6-37): las filas se calculan una vez por periodo y se agregan.

## 7. Validaciones

_Convenciones de docs/controller-structure-and-notifications.md §4._

## 8. Excepciones a los docs

_Ninguna. Aplican todos los docs listados en la sección 0._

## 9. Preguntas abiertas

- [x] ¿Este reporte sustituye a "Costo por obra" y "Costo por cuadrilla" actuales (PayrollCostReportController) o conviven? → **Los sustituye: los retira HR-049 y solo aplica la lógica nueva (decisión del equipo 2026-12-01). El prototipo tiene una sola ventana de Costos.**

## 10. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

## 11. Orden de implementación

1. Ruta bajo middleware y controller de lectura con permisos
2. Consulta de indicadores (agregaciones/scopes, caché)
3. Componente Livewire
4. Vista con layout de la app y entrada en el menú

## 12. Criterios de aceptación

- [ ] La ruta `GET /human_resources/payroll/costs` (`human_resources.payroll.costs`) está bajo middleware `auth + permission:hr_reports.view` y la vista extiende `layouts.app`.
- [ ] La vista tiene su entrada en el menú de navegación (parcial de `resources/views/layouts/`).
- [ ] Solo la ven: RH jefe, Dirección y admin (`hr_reports.view` y `hr_amounts.view`). El resto recibe 403.
- [ ] Se consultan registros de `PayrollProject / PayrollEntry` que cumplan: Periodos del rango; filas congeladas o en vivo (HR-039).
- [ ] Se consultan registros de `WorkerSupport` que cumplan: Días del rango.
- [ ] Se consultan registros de `Project / ProjectWork` que cumplan: Todas, incluida la Oficina, que se marca "Indirecto" (prototipo costs.js:64 y 133).
- [ ] El indicador «Costo propio» se calcula como: Suma del importe de los días registrados en la Obra menos la parte movida por apoyos (medio día 50 %, día completo 100 %); agrupado por Obra / Proyecto / Gerente; período: Rango de periodos.
- [ ] El indicador «Apoyos recibidos / enviados» se calcula como: Parte del importe del día que un apoyo mueve de la Obra origen a la destino; agrupado por Obra; período: Rango.
- [ ] El indicador «HE» se calcula como: Importe de HE de la fila repartido por las horas cargadas a cada Obra (charge_project_work_id); agrupado por Obra; período: Rango.
- [ ] El indicador «Incentivo» se calcula como: Importe del incentivo repartido en proporción al costo de días de cada Obra; agrupado por Obra; período: Rango.
- [ ] El indicador «Ajustes y diferencia» se calcula como: Ajustes del periodo y salario final − propuesto, a la Obra de la fila; agrupado por Obra; período: Rango.
- [ ] El indicador «Personal» se calcula como: Personas distintas con algún día pagado en la Obra; agrupado por Obra / Proyecto / Gerente; período: Rango.
- [ ] El indicador «Total» se calcula como: Costo propio + apoyos recibidos + HE + incentivo + ajustes + diferencia; agrupado por Obra / Proyecto / Gerente; período: Rango.
- [ ] Los indicadores se calculan con agregaciones en la base de datos o eager loading, sin consultas N+1.
- [ ] Filtro «Desde (periodo)» con valor por defecto: El último periodo terminado (prototipo costs.js:78).
- [ ] Filtro «Hasta (periodo)» con valor por defecto: El mismo periodo.
- [ ] Filtro «Agrupar por» con valor por defecto: Proyecto.
- [ ] Filtro «Gerente / Proyecto / Obra» con valor por defecto: Todos.
- [ ] Caso verificable: El apoyo de medio día del 15/09 de un operador de Línea de transmisión a Subestación pasa la mitad del costo de ese día de Línea de transmisión a Subestación (D6-31).
- [ ] Caso verificable: Agrupado por Gerente, el personal de cada Gerente cuadra con la gente asignada a las Obras de sus Proyectos (D6-31).
- [ ] Caso verificable: Los descuentos (préstamo, pensión, Infonavit, caja) no cambian el costo.
- [ ] Los filtros en vivo usan un componente Livewire según docs/livewire-conventions.md.
- [ ] No se exponen rutas de escritura ni se registra NotificationService.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-045]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
