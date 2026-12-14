---
spec_id: HR-047
type: admin-view
location: page
title: Bitácora de RH por rol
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

# HR-047 · Recursos Humanos — Bitácora de RH por rol

**Módulo:** Recursos Humanos (`human_resources`) · **Tipo:** Vista de consulta · Administrativa · página propia

## 0. Contexto obligatorio

Antes de generar código, lee completos estos archivos (si ya los leíste en esta conversación y no cambiaron, no los vuelvas a leer). Sus reglas aplican sin repetirse aquí; este spec solo declara lo específico del cambio y sus excepciones.

- `docs/specs/_project.json` — perfil del proyecto (Laravel 13, layouts, paquetes, archivos protegidos, fuera de alcance)
- `docs/controller-structure-and-notifications.md`
- `docs/ui-kit-design-system.md`
- `docs/ui-kit-table-structure.md`
- `docs/livewire-conventions.md`

## 1. Propósito

Que cada acción de RH v6 se pueda consultar: quién, cuándo, qué, antes, después y motivo. RH ayudante y el Revisor ven la bitácora sin las entradas que traen montos (préstamos, forma de pago, nómina, ajustes, autorización) y RH ayudante tampoco ve las de incentivos.

**Flujo de interacción**

1. Filtros: tipo de registro (Asignación, Asistencia, Horas extra, Descanso, Vacaciones, Préstamo, Forma de pago, Nómina…), usuario, rango de fechas y texto (persona, Obra).
2. Tabla: fecha y hora, usuario, acción, registro y el texto con antes, después y motivo.

## 2. Ruta

- **URI:** `GET /human_resources/audit-log`
- **Nombre:** `human_resources.audit-log`
- **Middleware:** `auth + permission:hr_audit_log.view`
- **Quién la ve:** RH jefe, RH ayudante, Revisor de nómina, Dirección y admin (`hr_audit_log.view`)
- **Layout:** `layouts.app`

## 3. Fuentes de datos (solo lectura)

| Modelo | Filtro / condición | Campos visibles |
|---|---|---|
| Notification (NotificationService) | type en los modelos de RH v6 (HR-017 a HR-043) y los de RH existentes | created_at, action_by (usuario), model_action, type, model_id, data |

## 4. Indicadores

| Indicador | Cálculo | Agrupado por | Período | Presentación |
|---|---|---|---|---|
| Entradas | Número de entradas que cumplen los filtros |  | Rango elegido | Encabezado |

**Filtros del usuario**

| Filtro | Valor por defecto |
|---|---|
| Tipo | Todos los permitidos para el rol |
| Usuario | Todos |
| Desde / hasta | Últimos 7 días |
| Texto | vacío |

**Casos verificables**

- RH jefe filtra préstamos, forma de pago, HE fuera de plazo y correcciones directas de RH: cada entrada dice quién, cuándo, antes, después y motivo (D6-36).
- Como RH ayudante o Revisor no aparece ninguna entrada de préstamo, forma de pago, nómina, ajuste ni autorización (D6-22, D6-36).

## 5. Comportamiento

- **Interactividad Livewire:** sí
- **Caché:** no
- **Exportación:** no

## 6. Reglas de negocio

- Contexto adicional obligatorio: leer docs/rh-v6-plan-de-specs.md (glosario prototipo → ERP y orden de los specs RH v6), docs/roles-permissions-matrix.md y database/data/access_matrix.php, y los specs HR-016. La referencia funcional es el prototipo RH v6 (js/rules.js); cada regla cita la función que la describe.
- Además de los tipos, cualquier entrada cuyo texto `data` muestre un importe en pesos (un "$" seguido de un número) se oculta a quien no tiene `hr_amounts.view`, como hace el prototipo (`isSensitive`, audit.js:13-15). Así no se filtran entradas de otros tipos que mencionan dinero, como el sueldo acordado de un alta en obra o un cambio de sueldo.
- Tipos con montos (solo con `hr_amounts.view`): WorkerLoan, WorkerLoanMovement, SavingsMovement, StandingDeduction, WorkerPayoutMethod, Payee, PayrollEntry, PayrollWorkerDeduction, PayrollProject (cierre y reapertura), PayrollAdjustment, PayrollPeriod (autorización y pago anticipado), PayrollSetting. Tipos de incentivo (solo con `hr_incentives.view` o `hr_payroll_review.view`, HR-016): Incentive.
- Convención para el texto `data` que escriben los specs RH v6 (NotificationService no se modifica, es archivo protegido): "{acción}: {antes} → {después} · Motivo: {motivo}". Así la bitácora se lee sin columnas nuevas.
- Pagina de 25 en 25, ordenada de la más reciente a la más antigua.

## 7. Validaciones

_Convenciones de docs/controller-structure-and-notifications.md §4._

## 8. Excepciones a los docs

_Ninguna. Aplican todos los docs listados en la sección 0._

## 9. Preguntas abiertas

- [x] ¿La bitácora de RH reemplaza la consulta de Auditoría global para RH, o RH también debe ver la global? → **RH ve solo la bitácora de RH: en el prototipo es la única bitácora, y en el ERP la Auditoría global ya es solo de Dirección y admin (matriz, Fase 2 Configuración).**

## 10. Fuera de alcance

Aplica la lista `oos` de `docs/specs/_project.json`.

## 11. Orden de implementación

1. Ruta bajo middleware y controller de lectura con permisos
2. Consulta de indicadores (agregaciones/scopes, caché)
3. Componente Livewire
4. Vista con layout de la app y entrada en el menú

## 12. Criterios de aceptación

- [ ] La ruta `GET /human_resources/audit-log` (`human_resources.audit-log`) está bajo middleware `auth + permission:hr_audit_log.view` y la vista extiende `layouts.app`.
- [ ] La vista tiene su entrada en el menú de navegación (parcial de `resources/views/layouts/`).
- [ ] Solo la ven: RH jefe, RH ayudante, Revisor de nómina, Dirección y admin (`hr_audit_log.view`). El resto recibe 403.
- [ ] Se consultan registros de `Notification (NotificationService)` que cumplan: type en los modelos de RH v6 (HR-017 a HR-043) y los de RH existentes.
- [ ] El indicador «Entradas» se calcula como: Número de entradas que cumplen los filtros; período: Rango elegido.
- [ ] Los indicadores se calculan con agregaciones en la base de datos o eager loading, sin consultas N+1.
- [ ] Filtro «Tipo» con valor por defecto: Todos los permitidos para el rol.
- [ ] Filtro «Usuario» con valor por defecto: Todos.
- [ ] Filtro «Desde / hasta» con valor por defecto: Últimos 7 días.
- [ ] Filtro «Texto» con valor por defecto: vacío.
- [ ] Caso verificable: RH jefe filtra préstamos, forma de pago, HE fuera de plazo y correcciones directas de RH: cada entrada dice quién, cuándo, antes, después y motivo (D6-36).
- [ ] Caso verificable: Como RH ayudante o Revisor no aparece ninguna entrada de préstamo, forma de pago, nómina, ajuste ni autorización (D6-22, D6-36).
- [ ] Los filtros en vivo usan un componente Livewire según docs/livewire-conventions.md.
- [ ] No se exponen rutas de escritura ni se registra NotificationService.
- [ ] No se modificó ningún archivo protegido del perfil del proyecto.
- [ ] No se generó nada listado en Fuera de alcance ni se instalaron paquetes nuevos.
- [ ] Los commits incluyen `[HR-047]` en el mensaje.

---

_Generado con Estoria Spec Tool v4.1 · Estoria Studio_
