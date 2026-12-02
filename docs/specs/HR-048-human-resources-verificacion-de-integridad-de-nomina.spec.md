---
spec_id: HR-048
type: admin-view
location: page
title: Verificación de integridad de nómina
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
open_questions: 0
---

# HR-048 · Recursos Humanos — Verificación de integridad de nómina

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** Vista de consulta · Administrativa · página propia

> ⚠ Estado: **Borrador**. No implementar hasta que el estado sea "aprobado".

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`

## 1. Propósito

Un botón "Verificar ahora" que reconstruye los saldos de préstamos y caja de ahorro desde sus movimientos y compara lo congelado y lo autorizado con lo que hay hoy en la base. Sirve después de restaurar un respaldo o ante cualquier duda; cada revisión sale "Correcto" o dice qué no cuadra.

**Flujo de interacción**

1. RH jefe o Dirección abre Integridad y pulsa "Verificar ahora".
2. Ve cuatro bloques (Préstamos, Caja de ahorro, Nómina cerrada, Autorizaciones), cada uno "Correcto" con su resumen o la lista de diferencias.

## 2. Ruta

- **URI:** `GET /human_resources/payroll/integrity`
- **Nombre:** `human_resources.payroll.integrity`
- **Middleware:** `auth + permission:hr_reports.view`
- **Quién la ve:** RH jefe, Dirección y admin (`hr_reports.view` y `hr_amounts.view`)
- **Layout:** `layouts.app`

## 3. Fuentes de datos (solo lectura)

| Modelo | Filtro / condición | Campos visibles |
|---|---|---|
| WorkerLoan / WorkerLoanMovement | Todos | Importe, movimientos, Proyecto y periodo de cada abono |
| SavingsMovement | Todos | Tipo, importe, reversas |
| PayrollProject / PayrollEntry | Cerrados | frozen_total y frozen_row |
| PayrollPeriod | Autorizados | authorized_amount, dispersion, dispersion_checksum |

## 4. Indicadores

| Indicador | Cálculo | Agrupado por | Período | Presentación |
|---|---|---|---|---|
| Préstamos | Por préstamo: saldo = importe − abonos no revertidos ≥ 0; toda reversa apunta a un abono existente; todo abono vigente pertenece a un Proyecto cerrado de ese periodo |  | Todo el historial | Bloque con "Correcto" o la lista de problemas |
| Caja de ahorro | Por persona: saldo ≥ 0; todo movimiento vigente, salvo el saldo inicial (opening), pertenece a un Proyecto cerrado |  | Todo el historial | Bloque |
| Nómina cerrada | Por Proyecto cerrado: suma de frozen_row.total = frozen_total |  | Todo el historial | Bloque |
| Autorizaciones | Por periodo autorizado: suma de frozen_total de sus Proyectos = authorized_amount, y el checksum de dispersion coincide |  | Todo el historial | Bloque |

**Casos verificables**

- Con los datos de la demo todas las revisiones salen "Correcto" (D6-35).
- Si alguien cambia a mano en la base un importe de una línea de dispersión, Autorizaciones dice "el archivo de dispersión no coincide con su suma de verificación".

## 5. Comportamiento

- **Interactividad Livewire:** no
- **Caché:** no
- **Exportación:** no

## 6. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-037, HR-038, HR-039, HR-040 y HR-043. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- Reglas del prototipo `verifyIntegrity`. Solo lee; no corrige nada.

## 7. Validaciones

_Convenciones de docs/controller-structure-and-notifications.md §4._

## 8. Excepciones a los docs

_Ninguna. Aplican todos los docs listados en la sección 0._

## 9. Preguntas abiertas

- [x] Respaldos y puntos de recuperación (prototipo V6.18): en producción son respaldos de la base de datos. ¿Hay que pedir a infraestructura un respaldo antes de cada cierre y autorización, o basta con el respaldo diario? → **No es parte de la aplicación. El prototipo toma un punto de recuperación al cerrar un Proyecto y al autorizar (`autoRecoveryPoint`, store.js) porque guardaba todo en el navegador; en el ERP los respaldos de la base son de infraestructura. Este spec solo conserva la verificación de integridad.**

## 10. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

**Además, fuera de alcance en este spec:**

- Descargar o restaurar respaldos desde la aplicación (en el prototipo existían porque los datos vivían en el navegador).

## 11. Orden de implementación

1. Ruta bajo middleware y controller de lectura con permisos
2. Consulta de indicadores (agregaciones/scopes, caché)
3. Vista con layout de la app y entrada en el menú

## 12. Criterios de aceptación

- [ ] La ruta `GET /human_resources/payroll/integrity` (`human_resources.payroll.integrity`) está bajo middleware `auth + permission:hr_reports.view` y la vista extiende `layouts.app`.
- [ ] La vista tiene su entrada en el menú de navegación (parcial de `resources/views/layouts/`).
- [ ] Solo la ven: RH jefe, Dirección y admin (`hr_reports.view` y `hr_amounts.view`). El resto recibe 403.
- [ ] Se consultan registros de `WorkerLoan / WorkerLoanMovement` que cumplan: Todos.
- [ ] Se consultan registros de `SavingsMovement` que cumplan: Todos.
- [ ] Se consultan registros de `PayrollProject / PayrollEntry` que cumplan: Cerrados.
- [ ] Se consultan registros de `PayrollPeriod` que cumplan: Autorizados.
- [ ] El indicador «Préstamos» se calcula como: Por préstamo: saldo = importe − abonos no revertidos ≥ 0; toda reversa apunta a un abono existente; todo abono vigente pertenece a un Proyecto cerrado de ese periodo; período: Todo el historial.
- [ ] El indicador «Caja de ahorro» se calcula como: Por persona: saldo ≥ 0; todo movimiento vigente, salvo el saldo inicial (opening), pertenece a un Proyecto cerrado; período: Todo el historial.
- [ ] El indicador «Nómina cerrada» se calcula como: Por Proyecto cerrado: suma de frozen_row.total = frozen_total; período: Todo el historial.
- [ ] El indicador «Autorizaciones» se calcula como: Por periodo autorizado: suma de frozen_total de sus Proyectos = authorized_amount, y el checksum de dispersion coincide; período: Todo el historial.
- [ ] Los indicadores se calculan con agregaciones en la base de datos o eager loading, sin consultas N+1.
- [ ] Caso verificable: Con los datos de la demo todas las revisiones salen "Correcto" (D6-35).
- [ ] Caso verificable: Si alguien cambia a mano en la base un importe de una línea de dispersión, Autorizaciones dice "el archivo de dispersión no coincide con su suma de verificación".
- [ ] No se exponen rutas de escritura ni se registra NotificationService.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-048]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
