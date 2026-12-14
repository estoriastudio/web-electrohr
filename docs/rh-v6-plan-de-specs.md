# RH v6: plan de specs

Este documento acompaña a los specs **HR-016 a HR-049**. Explica de dónde salen, cómo se traducen los términos del prototipo al ERP, en qué orden se implementan y qué paso del guion de demo cubre cada uno. Todos los specs lo listan como contexto obligatorio.

Estado (2026-12-01): **lote 1 aprobado** (22 specs). El lote 2 está revisado con `/revisar-spec` y listo para aprobar, en borrador. HR-035, pospuesto. El RH anterior no se usa, así que no se migran datos (HR-049).

## Origen

Prototipo navegable **RH / Nómina v6** (carpeta "Recursos Humanos HR"): de la solicitud de personal a la autorización de la dispersión. Su archivo `js/rules.js` es la especificación ejecutable; cada regla de los specs cita la función que la describe (`reassign`, `computeRow`, `closeProject`…).

- **15 ventanas:** Solicitud de personal / Bandeja de personal, Asistencias, Incongruencias, Controles semanales, Trabajadores, Revisión de incidencias, Nómina de RH jefe, Préstamos y caja de ahorro, Por persona, Costos, Autorización de dispersión, Altas y bajas, Respaldos, Configuración de nómina, Bitácora.
- **6 perfiles:** Supervisor, Gerente de proyecto, RH jefe, RH ayudante, Revisor de nómina y Dirección / Admin.
- **Guion de demo:** 37 pasos (D6-01 a D6-37), cada uno con "Qué hacer" y "Qué debe pasar". Los specs citan el paso en sus casos y reglas.

### Datos de la demo

| Proyecto | Gerente | Obras (Supervisor) |
|---|---|---|
| SE Atequiza | Isaac Castro | Subestación y Línea de transmisión (Mario Martínez) |
| Proyecto 1805 | Juan Rojas | LT Champayán y SE Champayán (Ramiro Salcedo), LT Güemez y SE Güemez (Claudia Rentería), LT Regiomontano (Fernando Lugo) |
| Proyecto Microsoft | Toño Hernández | Microsoft (Rebeca Montoya, Gustavo Peralta, Lorena Cisneros, Óscar Valdivia) |
| Oficina | — | Oficina central (RH) |

RH jefe: Laura Méndez · RH ayudante: Patricia Ortega · Revisor: Carlos Ibarra · Dirección: Ing. Ricardo Sánchez. 300 trabajadores ficticios en 26 cuadrillas, la cuadrilla OPERADORES (50 operadores de maquinaria) y 16 personas sin cuadrilla. La demo arranca el jueves 17/09/2026: el periodo 28/08–03/09 ya está autorizado, el 04–10/09 cerrado por RH y el 16/09 es festivo.

## Glosario: prototipo → ERP

| Prototipo | En el ERP | Notas |
|---|---|---|
| Proyecto | `Project` | El Gerente es `projects.manager_user_id`. |
| Obra | `ProjectWork` | Supervisores de captura en el pivote nuevo `project_work_supervisors` (HR-017). |
| Oficina | `ProjectWork` con `is_office` | Dentro de un Proyecto "Oficina" (HR-017). |
| Cuadrilla | `WorkerGroup` | Deja de pertenecer a una Obra (HR-020). |
| Cargo | `PositionCategory` | Sin cambios. |
| Trabajador / maestro del ERP | `Worker` | En el prototipo el ERP era externo; aquí es el mismo sistema. "Evento ERP" = acción del módulo de Trabajadores, Vacaciones o Bajas. |
| Cuenta bancaria del trabajador | `workers.employee_code` | El formulario la llama "No. de cuenta bancaria" y la llena la importación de nómina; `workers.bank_account` no se usa. |
| Asignación | `WorkerAssignment` (nuevo, HR-019) | Sustituye a "la Obra de la cuadrilla". |
| Registro de asistencia (incidencia) | `WorkerAttendance` | Gana incidencia, Obra, origen y anulación (HR-023). |
| Horas extra | `WorkerOvertime` (nuevo, HR-025) | `worker_attendances.overtime_hours` lo retira HR-049. |
| Incentivo semanal (letra) | `Incentive` con category `incentive` | rate_type A, B, C, D o NA (HR-024). |
| Periodo | `PayrollPeriod` | Viernes a jueves, como hoy. |
| Nómina por Proyecto | `PayrollProject` + `PayrollEntry` (nuevos, HR-039) | La nómina anterior (`payroll_lines`) la retira HR-049. |
| Montos en centavos | `decimal(10,2)` en pesos | Convención del ERP. |
| Bitácora | `NotificationService` | El texto sigue la convención de HR-047; el servicio no se modifica. |
| Campana / avisos | Componente "Avisos de RH" (HR-024) | Calculados en pantalla. |

## Perfiles → roles

| Prototipo | Rol | Estado |
|---|---|---|
| Supervisor | `Supervisor` | existe |
| Gerente de proyecto | `Gerente de Proyecto` | existe |
| RH jefe | `Recursos Humanos` | existe |
| RH ayudante | `RH Ayudante` | nuevo (HR-016) |
| Revisor de nómina | `Revisor de Nómina` | nuevo (HR-016) |
| Dirección / Admin | `Dirección` y `admin` | existen |

Solo RH jefe, Dirección y admin ven montos (`hr_amounts.view`). RH ayudante no ve la letra del incentivo (`hr_incentives.view`).

## Specs en orden de implementación

El RH anterior no se usa (decisión del equipo 2026-12-01): no se migran datos ni se conserva histórico, y HR-049 retira lo que el prototipo no tiene. Cada spec es un PR; un spec solo usa lo que crean los anteriores. La implementación va en dos lotes: primero toda la operación de campo y de la Bandeja de RH, y después el dinero y la nómina. HR-020 va después de HR-024 aunque su número sea menor, porque sus alcances usan la Obra de cada asistencia y la captura por Obra.

La consulta de RH (HR-033) reutiliza las rutas POST `human_resources.daily-attendance.unlock` (Obra, `date` y `reason`) y `human_resources.daily-attendance.unlock.revoke` (habilitación). Ambas requieren editar y autorizar asistencias. La habilitación solo reabre incidencias, no horas extra.

HR-025 integra las horas extra en Asistencias, sin pantalla ni menú propios. La captura de campo acepta de 1 a 12 horas en pasos de media hora; 0 borra solo una captura de campo. Si una selección contiene una fila no elegible, no se aplica el bloque. Las capturas de RH y de solicitudes aprobadas son de solo consulta para campo. El POST `human_resources.overtime.release` cierra las HE de la Obra y fecha sin liberar las incidencias.

HR-026 pide las HE fuera de plazo desde la fila de Asistencias y RH las resuelve en la pestaña "HE fuera de plazo" de la Bandeja de personal. Solo pide quien tiene `hr_overtime.create` sin `hr_overtime.authorize`, y solo para personas con incidencia trabajada ese día en la Obra; al aprobar se vuelve a revisar. Las FKs de `late_overtime_requests` son restrict.

### Lote 1 · Operación: campo y Bandeja de RH

| # | Spec | Tipo | Depende de |
|---|---|---|---|
| 1 | HR-016 Roles de RH v6: RH ayudante, Revisor de nómina y quién ve montos | C3 | — |
| 2 | HR-049 Retiro del RH anterior que no aplica en RH v6 (incluye destajo) | C3 | HR-016 |
| 3 | HR-017 Obras para RH: Oficina y supervisores de captura | C1 `project_works` | — |
| 4 | HR-018 Configuración de nómina | Módulo nuevo | HR-016 |
| 5 | HR-019 Asignaciones de personal a Obra y Bandeja de personal | Módulo nuevo (workflow) | HR-016, HR-017 |
| 6 | HR-021 Solicitud de personal y visto bueno de RH | Módulo nuevo (workflow) | HR-019 |
| 7 | HR-022 Salidas de Obra: "Ya no está en mi Obra" | Módulo nuevo (workflow) | HR-019, HR-021 |
| 8 | HR-023 Incidencias diarias en asistencias | C1 `worker_attendances` | HR-049, HR-019 |
| 9 | HR-024 Captura diaria por Obra, liberación del día, habilitación 24 h y apoyos | Módulo nuevo | HR-018, HR-023 |
| 10 | HR-020 Cuadrillas globales con historial | C1 `worker_groups` | HR-019, HR-023, HR-024 |
| 11 | HR-025 Horas extra: captura del día anterior hasta las 10:00 | Módulo nuevo | HR-024 |
| 12 | HR-026 HE fuera de plazo | Módulo nuevo (workflow) | HR-025 |
| 13 | HR-027 Descansos propuestos por Obra y aprobados por RH | Módulo nuevo (workflow) | HR-024 |
| 14 | HR-028 Vacaciones solicitadas desde Obra y aprobación en bloque | C1 `worker_vacations` | HR-024, HR-027 |
| 15 | HR-029 Correcciones de días cerrados y capturas retroactivas | Módulo nuevo (workflow) | HR-024 |
| 16 | HR-030 Alta en obra con NSS y CURP, activación y fusión | C1 `workers` | HR-019, HR-029 |
| 17 | HR-031 DC3 con vigencia y Mis trabajadores para Obra | C1 `worker_dc3s` | HR-022, HR-027, HR-028 |
| 18 | HR-032 Baja: cierra la asignación y cancela lo posterior | C3 | HR-019, HR-022, HR-027, HR-028 |
| 19 | HR-033 Captura general de RH y consulta por Obra | C2 | HR-024, HR-025 |
| 20 | HR-034 Incongruencias diarias y controles semanales | Módulo nuevo | HR-021, HR-024, HR-029 |
| 21 | HR-046 Altas y bajas | Vista de consulta | HR-019, HR-030, HR-032 |
| 22 | HR-047 Bitácora de RH por rol | Vista de consulta | HR-016 |

Al cerrar el lote 1 se verifican completos los pasos D6-01 a D6-15, D6-17 a D6-21 y D6-34. En parte:

- **D6-16:** activar el alta y fusionar un NSS duplicado; la forma de pago en efectivo va en el lote 2.
- **D6-22:** lo que RH ayudante no ve en perfil y bitácora; préstamos y caja aún no existen.
- **D6-23:** "Dar de alta sin expediente completo"; recibos, forma de pago y descuentos van en el lote 2.
- **D6-25:** la baja cancela descansos y vacaciones; la devolución de caja va en el lote 2 y el celular sin señal es HR-035, pospuesto.
- **D6-36:** filtros de HE fuera de plazo y correcciones directas; los de préstamos y forma de pago van en el lote 2.

Entre los dos lotes no hay nómina en el sistema: HR-049 retira la anterior y la nueva llega con HR-039.

### Lote 2 · Dinero y nómina en dos etapas

| # | Spec | Tipo | Depende de |
|---|---|---|---|
| 23 | HR-036 Forma de pago y beneficiarios | Módulo nuevo | HR-016 |
| 24 | HR-037 Préstamos con abonos automáticos | Módulo nuevo (workflow) | HR-036 |
| 25 | HR-038 Descuentos fijos y caja de ahorro | Módulo nuevo | HR-018, HR-032, HR-036 |
| 26 | HR-039 Nómina por Proyecto: cálculo y revisión del Revisor | Módulo nuevo (workflow) | Lote 1, HR-036 a HR-038 |
| 27 | HR-040 Nómina de RH jefe: montos, descuentos y cierre | C2 | HR-039 |
| 28 | HR-041 Pago anticipado | C1 `payroll_periods` | HR-039, HR-040 |
| 29 | HR-042 Ajustes por cambios en periodos cerrados | C4 de `PayrollPeriod` | HR-039, HR-040 |
| 30 | HR-043 Autorización de dispersión y Excel para el banco | C1 `payroll_periods` | HR-039 a HR-042 |
| 31 | HR-044 Por persona | Vista de consulta | HR-039 |
| 32 | HR-045 Costos de mano de obra | Vista de consulta | HR-024, HR-039 |
| 33 | HR-048 Verificación de integridad de nómina | Vista de consulta | HR-037 a HR-043 |

Al cerrar el lote 2 se verifican D6-24, D6-26 a D6-33, D6-35 y D6-37, y lo que quedó pendiente de D6-16, D6-22, D6-23, D6-25 y D6-36.

HR-037 conserva los movimientos de préstamo sin edición ni borrado; una reapertura añade una reversa por abono y todas las claves foráneas del módulo usan `RESTRICT`. `WorkerLoanLedger` recibe importes en centavos: HR-039 consulta el abono en el Proyecto principal con el neto disponible, y HR-040 registra el abono aplicado al cerrar o añade las reversas al reabrir. Estas escrituras deben formar parte de la misma transacción que el cambio de estado del Proyecto.

HR-038 conserva el historial de descuentos por periodos y admite un solo saldo inicial de caja por persona, con motivo. HR-039 consulta `StandingDeduction::forPeriod()` y `SavingsMovementService::payrollAmounts()` en el Proyecto principal, con el neto disponible después del préstamo. HR-040 registra y revierte la caja en la transacción de cierre o reapertura. La baja no escribe un pago: solo señala la devolución del periodo, y el cierre reutiliza devoluciones de baja ya registradas sin duplicarlas. Los movimientos de caja no se editan ni se borran.

HR-045 muestra Costos en el menú de RH, con CSV que conserva el rango, los filtros, la agrupación y el orden de la tabla. Las horas extra nuevas se pagan en el Proyecto donde se registraron y se costean en la Obra de cargo. Si un periodo ya tiene filas cerradas anteriores a HR-045, conserva el criterio anterior de pago para no duplicar ni omitir horas entre Proyectos del mismo periodo. No se reescriben filas cerradas; cuando no traen el reparto histórico, se consultan los apoyos y las horas registradas disponibles sin recalcular los importes pagados.

HR-048 agrega «Integridad» al menú de RH. «Verificar ahora» revisa préstamos, caja de ahorro, nóminas cerradas y dispersiones de periodos autorizados o pagados. Compara los importes congelados y reutiliza la suma de verificación de HR-043; no recalcula la nómina en vivo, modifica registros ni restaura respaldos.

### Pospuesto

- ~~HR-035 Captura sin conexión desde el celular~~ (decisión 2026-12-01: por ahora la captura requiere señal).

## Cobertura del guion de demo

| Paso | Qué prueba | Specs |
|---|---|---|
| D6-01 | Captura del jueves, bloque, vacaciones, descanso rechazado, incentivo, liberar | HR-024, HR-027, HR-028 |
| D6-02 | HE del festivo antes de las 10:00 | HR-025 |
| D6-03 | Límite de las 10:00 y HE fuera de plazo | HR-025, HR-026 |
| D6-04 | "Ya no está en mi Obra" | HR-022 |
| D6-05 | Proponer descanso | HR-027 |
| D6-06 | Alta en obra con NSS y CURP | HR-030 |
| D6-07 | Vacaciones por cuadrilla | HR-028 |
| D6-08 | Perfil reducido, documentos y DC3 | HR-031, HR-016 |
| D6-09 | Vista de celular | HR-024 |
| D6-10 | Visto bueno de solicitudes | HR-021 |
| D6-11 | Conflictos | HR-021, HR-022 |
| D6-12 | Salidas de Obra | HR-022, HR-032 |
| D6-13 | Descansos: último descanso, bloque y rechazo | HR-027 |
| D6-14 | Vacaciones: avisos y bloque | HR-028 |
| D6-15 | HE fuera de plazo (RH) | HR-026, HR-033 |
| D6-16 | Altas en obra y forma de pago | HR-030, HR-036 |
| D6-17 | Corrección y retroactiva | HR-029 |
| D6-18 | Anular asignación | HR-019 |
| D6-19 | Habilitar captura 24 h | HR-024, HR-025, HR-033 |
| D6-20 | Captura general de RH | HR-033 |
| D6-21 | Incongruencias y controles semanales | HR-034 |
| D6-22 | RH ayudante: lo que no ve | HR-016, HR-047 |
| D6-23 | Perfil completo y acciones laborales | HR-030, HR-036, HR-038, HR-043 |
| D6-24 | Préstamos, caja de ahorro y beneficiarios | HR-036, HR-037, HR-038 |
| D6-25 | Baja y celular sin señal | HR-032, HR-038 (la parte del celular sin señal es HR-035, pospuesto) |
| D6-26 | Revisión de incidencias sin montos | HR-039 |
| D6-27 | Nómina de RH jefe: montos, pegar y cerrar | HR-040, HR-018 |
| D6-28 | Domingo con Asistencia y Libranza configurada | HR-018, HR-039 |
| D6-29 | Corrección de un periodo cerrado | HR-029, HR-042 |
| D6-30 | Pago anticipado | HR-041 |
| D6-31 | Costos por Gerente y apoyos | HR-045 |
| D6-32 | Por persona | HR-044 |
| D6-33 | Autorizar, devolver y Excel de dispersión | HR-043, HR-040 |
| D6-34 | Reporte de altas y bajas | HR-046 |
| D6-35 | Integridad | HR-048 |
| D6-36 | Bitácora por rol | HR-047 |
| D6-37 | Varias semanas de captura (rendimiento) | HR-039, HR-044, HR-045 |

## Lo que no se lleva a specs

- **Guion de demo, atajos de demo, reloj simulado y juegos de datos:** son herramientas del prototipo. Los atajos simulaban eventos del ERP o del celular; en el ERP esos eventos son acciones reales (HR-032; la del celular es HR-035, pospuesto).
- **Respaldos y puntos de recuperación en el navegador:** existían porque el prototipo guardaba todo en el navegador. En producción son respaldos de la base de datos; HR-048 conserva la verificación de integridad y deja la pregunta de respaldos para infraestructura.

## Supuestos para la revisión

Al escribir los specs se tomaron estas decisiones. Si alguna no aplica, se cambia en el spec antes de aprobarlo.

1. Los specs extienden el módulo `human_resources` que ya existe en lugar de crear otro módulo de RH.
2. El RH anterior no se usa: HR-049 retira la nómina por línea, los reportes de costos y de campo, los incentivos con categorías, la asistencia por cuadrilla y el destajo. No hay histórico.
3. Los avisos se calculan en pantalla, igual que la campana del prototipo, y los resultados de cada solicitud llegan a la bandeja personal; correo y push quedan para un spec aparte (HR-024).
4. La bitácora usa `NotificationService` sin modificarlo (archivo protegido); el texto sigue la convención de HR-047.
5. No se migran datos del RH anterior: los trabajadores arrancan sin asignación y RH los asigna, como el arranque "Prueba desde ceros" del prototipo. Solo HR-017 llena su pivote desde las Obras, que sí se usan en otros módulos. Los préstamos y la caja de ahorro vigentes (que existen fuera del sistema) los captura RH jefe al arrancar (HR-037, HR-038).
6. Un seeder con los datos de la demo para QA no está en ningún spec: el perfil del proyecto deja fuera factories y seeders. Si se quiere, se pide con `/autorizar` o en un spec aparte.
