# Pruebas de usuario · pasos demo RH v6 (D6-01 a D6-37)

Fecha: 08/12/2026 · Servidor: http://127.0.0.1:8000 · Usuarios con "Simular acceso".

**Estado actual:** se corrigieron los 23 hallazgos, salvo dos puntos del 19 que se dejaron como los hace el prototipo. Los cambios no tienen commit.

## Cómo se adaptó el calendario

El reloj del servidor no se puede mover. Hoy es martes 08/12/2026; en el prototipo era el jueves 17/09.

- Los periodos van de viernes a jueves. El periodo actual es 04/12–10/12. Para que hoy fuera día de incentivo, se le puso un pago anticipado al 08/12.
- La nómina (D6-26 a D6-33) se probó con el periodo 27/11–03/12.
- Los datos de prueba se cargaron con scripts. Personas y usuarios llevan el prefijo DEMO o el dominio `@demo.electrohr.test`.

## Resultado por paso

Los pasos que estaban en ⚠ por un hallazgo se volvieron a probar después de corregirlo.

| Paso | Resultado | Notas |
|---|---|---|
| D6-01 Asistencia en bloque | ✔ | Omite vacaciones y descanso rechazado. "Liberar" se bloquea sin incentivo. El filtro de Cuadrilla ya lista todas las cuadrillas (hallazgo 1). |
| D6-02 HE de ayer | ✔ | No se pudo probar día festivo: no hay ninguno configurado. |
| D6-03 HE fuera de plazo | ✔ | La hora límite se bajó a las 09:00 para probarlo y luego se regresó a las 10:00. La segunda solicitud se rechaza: "ya tiene una solicitud de HE pendiente". |
| D6-04 Salida de Obra | ✔ | |
| D6-05 Proponer descanso | ✔ | "Trabajados" ya cuenta los días cuando no hay descanso previo (hallazgo 2). |
| D6-06 Alta en obra | ✔ | Acepta cualquier cuadrilla activa (hallazgo 1). Sobre un día ya liberado, la captura se reabre sola 24 h (hallazgo 9). |
| D6-07 Vacaciones | ✔ | Error 500 corregido. Mensajes de validación en español (hallazgo 13). |
| D6-08 Perfil reducido y DC3 | ✔ | La descarga del archivo DC3 individual no se probó (vive en S3). |
| D6-09 Móvil 390 px | ✔ | |
| D6-10 Visto bueno de solicitudes | ✔ | |
| D6-11 Solicitado por 2 Obras | ✔ | |
| D6-12 Salidas de Obra | ✔ | La baja queda al 07/12 (el día de cierre, no el último día trabajado). "Dejar sin asignación" la manda a Sin asignación. La campana de Mario muestra los resultados agrupados. |
| D6-13 Descansos | ✔ | Último descanso y obra correctos. Aprobación en bloque de 10, conservando filtros. La fecha pasada sale tachada y la propuesta vieja sale "Vencido". El rechazo dice que el día queda como Falta. |
| D6-14 Vacaciones en bloque | ✔ | Los avisos de traslape y fecha pasada salen en rojo. El bloque aprueba 4 y explica las omitidas. |
| D6-15 HE fuera de plazo (RH) | ✔ | No aparecen importes. En Consulta por Obra llevan la etiqueta "fuera de plazo" (hallazgo 5). |
| D6-16 Altas en obra | ✔ | La alta vencida sale en rojo y se activa. Sin cuenta, se abre "Forma de pago" (hallazgo 8). Un NSS duplicado ya no se guarda y se ofrece "Fusionar" (hallazgo 7). Se fusionó RAUL DEMO CHAMPA (LT Champayán) en JOSE URIEL SANCHEZ HERNANDEZ: el alta queda "merged", su asignación provisional se anula y la bitácora registra la fusión. Igual que el prototipo (`mergeWorkers`). |
| D6-17 Corrección y retroactiva | ✔ | Se aplican y regresan a la bandeja de conflictos con aviso de éxito (hallazgo 3). |
| D6-18 Anular asignación | ✔ | Avisa que se anulan 2 días capturados. La persona vuelve a Sin asignación. |
| D6-19 Habilitar captura 24 h | ✔ | Botón "Habilitar captura al Supervisor (24 h)" en Consulta por Obra, con motivo, y "Retirar habilitación" (hallazgo 6). Fernando ve "Fecha habilitada…", libera el día y las HE siguen cerradas. |
| D6-20 Captura general | ✔ | Sin columna de incentivo para RH ayudante. Un día pasado pide motivo. La bitácora nombra a cada persona con antes → después. |
| D6-21 Incongruencias y controles | ✔ | Solo hay 3 tipos. Las alertas salen (7 de 7, HE todos los días, 100 % en bloque). Controles abre en el último periodo terminado (hallazgo 11). |
| D6-22 Lo que no ve RH ayudante | ✔ | |
| D6-23 Perfil completo | ✔ | "Expediente incompleto" sale. El recibo PDF abre después de autorizar. El cambio de forma de pago queda en la bitácora. |
| D6-24 Préstamos y caja | ✔ | Préstamo del módulo: se entrega el 04/12 y el primer abono es el 11/12. Préstamo anterior al módulo: saldo inicial $1,500, que ahora queda en la bitácora. No había datos previos de abonos ni de personas sin forma de pago. |
| D6-25 Baja | ✔ | Descanso y vacaciones quedan "Cancelado/Cancelada por baja". En la nómina 04–10/12 de DEMO Proyecto 1805, MARIA YOLANDA HERNANDEZ GALVAN sale con "Devolución por baja" de $750 (antes salía $0, hallazgo 21). Se verificó con el cálculo de la nómina: en pantalla se verá cuando el Revisor revise el periodo, después del cierre de HE del 09/12 a las 10:00. La "baja del ERP" es la baja registrada en este sistema (glosario del plan). El celular sin señal es HR-035, pospuesto. |
| D6-26 Revisión sin montos | ✔ | Sin importes, también en el CSV. No deja revisar sin marcar las Obras y dice cuáles faltan. |
| D6-27 Nómina RH jefe | ✔ | El pegado de 3×2 funciona con una sola entrada en la bitácora. El salario final con diferencia mayor a $50 ya se captura celda por celda (hallazgo 4; probado con script). Al cerrar, el total queda congelado. |
| D6-28 Domingo y Libranzas | ✔ | Domingo = sueldo ÷ 6 + $50. Libranza B paga medio día. Lo cerrado no cambia. El cambio queda en la bitácora. |
| D6-29 Corrección de periodo cerrado | ✔ | Ajuste automático de −$1,071.43 en 04–10/12. El periodo cerrado no cambia. La bitácora nombra a la persona. |
| D6-30 Pago anticipado | ✔ | La nómina de RH lista el periodo actual y el siguiente; se programó y se quitó un pago anticipado en 11/12 (hallazgo 12). Aprobación muestra el aviso. |
| D6-31 Costos | ✔ | Agrupa por Gerente y por Obra y cuadra con los totales congelados. Costos no incluye reembolsos ($400). No había apoyos que revisar. |
| D6-32 Por persona | ✔ | Muestra el detalle por día. Los filtros se combinan y el CSV trae lo filtrado. |
| D6-33 Autorizar y Excel | ✔ | Al devolver un Proyecto, "Autorizar" se deshabilita con su razón. En el Excel: suma $307,680.97, cuenta completa, pago a un tercero en su cuenta, sin hoja de efectivo porque no hubo efectivo. Autorización abre en el periodo terminado sin autorizar (hallazgo 10). Cambios después de la revisión con nombres y fechas legibles (hallazgo 17). |
| D6-34 Altas y bajas | ✔ | Agrupa y filtra bien. Las bajas ya traen cuadrilla y hay marca "Pre-registro" (hallazgo 19). El CSV se generó desde el componente (sin descargar en el navegador): por Motivo, Cuadrilla, Obra y Proyecto, por mes y por semana, filtrado por DEMO Proyecto 1805. Los totales cuadran con el detalle y trae "Estatus actual". |
| D6-35 Integridad | ✔ | Préstamos, caja y nómina cerrada salen "Correcto". Autorizaciones salen "Con diferencias" solo por el periodo viejo 04/09/2026 (datos que ya existían). Respaldos quedaron fuera de alcance según el plan. |
| D6-36 Bitácora por rol | ✔ | RH ayudante y Revisor no ven importes. Las entradas ya traen detalle (hallazgo 16). |
| D6-37 Volumen | ✔ | Medido sobre una copia (`electrodb_volume`) con 303 personas y captura del 16/10 al 07/12 (7.5 semanas), en día de incentivo; detalle abajo. Todas las vistas cargan en menos de medio segundo. Con los periodos pasados cerrados: Costos 0.24–0.25 s y el resto 0.08–0.15 s. Con dos periodos sin cerrar: Costos 0.43–0.45 s y el resto 0.17–0.32 s. La primera carga de Costos después de cerrar una nómina tarda 0.44–0.54 s, porque llena la caché. En el servidor de desarrollo, con los datos reales, las vistas de RH bajaron de 0.5–0.55 s a 0.16–0.25 s. |

## Hallazgos

| # | Hallazgo | Estado |
|---|---|---|
| 1 | El filtro de Cuadrilla solo mostraba "Todas"; las cuadrillas se filtraban por Obra aunque son globales desde HR-020. | Corregido |
| 2 | "Trabajados" salía en 0 si la persona no tenía descanso registrado. | Corregido |
| 3 | Aprobar una corrección redirigía a `tab=corrections`, que no existe ("El campo tab es inválido"). | Corregido |
| 4 | El salario final con diferencia mayor a $50 solo se podía capturar pegando salario y motivo juntos. | Corregido |
| 5 | En Consulta por Obra, las HE fuera de plazo no se distinguían. | Corregido |
| 6 | No había botón "Habilitar captura al Supervisor (24 h)". | Corregido |
| 7 | La validación de NSS único no normalizaba guiones; un alta en obra guardaba el NSS duplicado. | Corregido |
| 8 | "Completar y activar" sin cuenta no pedía forma de pago. | Corregido |
| 9 | Un alta en obra sobre un día ya liberado quedaba "Pendiente" sin forma de capturarla. | Corregido |
| 10 | Autorización abría en el periodo abierto más viejo (18/09/2026). | Corregido |
| 11 | Controles semanales abría en el periodo futuro 18/12. | Corregido |
| 12 | Pago anticipado solo se podía poner en periodos que ya tenían nómina. | Corregido |
| 13 | Mensajes de validación sin traducir (motivo de rechazo, fechas pasadas). | Corregido |
| 14 | Después de aprobar en bloque se perdían los filtros. | Corregido |
| 15 | El estatus de un descanso rechazado no decía que el día queda como Falta. | Corregido |
| 16 | Entradas de bitácora sin detalle (HE fuera de plazo, celdas de nómina, ajustes, préstamos, saldo inicial de caja, captura general). | Corregido |
| 17 | "Cambios después de la revisión" con códigos y fechas crudas; negativos como `$-71.46`. | Corregido |
| 18 | "Revisar Proyecto" deshabilitado sin razón; redondeo de centavos ($5,000.03); aviso de salida pendiente para siempre cuando la persona se movió por otra vía. | Corregido. El aviso de Saul que ya existía sigue "pending" en la base: el cambio aplica a avisos nuevos. |
| 19 | Altas y bajas: activación con "Dar de alta" no cuenta como alta; alta en obra pendiente sí cuenta; bajas "Sin cuadrilla". | Parcial. La cuadrilla se corrigió. Los dos primeros puntos se dejaron igual porque el prototipo hace lo mismo. |
| 20 | La migración de sueldos ponía vigencia al 04/12; había una migración vacía. | Corregido. La migración vacía se borró. |
| 21 | La "Devolución por baja" salía en $0 cuando el saldo inicial de caja se capturó en el mismo periodo de la baja: el saldo solo contaba movimientos de periodos anteriores. | Corregido |
| 22 | Los avisos de captura del menú (`DailyAttendanceService::notices`) revisan una por una todas las Obras activas (123): 2 consultas por Obra, unas 250 por página. Para RH pasa en día de incentivo o después de las 18:00, en cualquier página. Suma 0.35–0.5 s. | Corregido |
| 23 | Costos tarda más de 0.5 s con 7 semanas y 300 personas (0.66–0.69 s). Los periodos sin cerrar se calculan en vivo, unos 0.25 s cada uno; las nóminas cerradas se decodifican completas en cada carga. | Corregido |

## Correcciones aplicadas (sin commit)

### Durante la sesión de pruebas

Se corrigieron para poder seguir probando:

- **Directivas de Blade pegadas al texto**, en 3 vistas: `_rest-proposal-modal`, `rest-requests/index`, `rest-requests/_inbox`.
- **`@include('partials.flash')` cambiado a `human_resources.partials.flash`**, en 7 vistas: audit-log, payroll-periods/authorization, payroll-settings/index, staff-requests/index, staff-requests/show, payroll/people, reports/staff-movements.
- **`worker-assignments/index.blade.php`**: `@php`/`@endphp` cambiados por `<?php ?>`.
- **`app/Models/ProjectWork.php`**: scope `assigned_workers`.
- **`app/Livewire/HumanResources/PayrollPeopleReport.php`**: `pageName`.
- **`app/Http/Controllers/WorkerAssignmentController.php`**: `positionCategoryId` y `rest_service` en `compact()`.
- **`app/Services/DailyAttendanceService.php`**: imports de `RestRequest` y `WorkerVacation`.
- **Vacaciones:** error 500 corregido (D6-07).

### Por hallazgo

Se verificaron en Chrome el 08/12/2026, salvo el 4, que se probó con un script que deshace sus cambios.

- **1, cuadrillas globales.** El filtro de Asistencias y el diálogo de alta en obra usan todas las cuadrillas activas.
  - `DailyAttendanceTable`, `FieldRegistrationService`.
- **2, "Trabajados".** Sin descanso registrado, cuenta todos los días trabajados capturados, igual que el prototipo. "Próximo" también aparece. Los textos dicen "días trabajados registrados".
  - `RestRequestService::lastRest`, y las vistas `_inbox`, `_rest-proposal-modal`, `workers/show`, `_create-modal`, `rest-requests/index`, `daily-attendance-table`.
- **3, corrección aprobada.** Vuelve a `tab=conflicts` con el aviso de éxito.
  - `AttendanceCorrectionController`.
- **4, salario final.** El motivo escrito primero se conserva y el salario se captura después. Borrar el salario final borra también su motivo.
  - `PayrollProjectCalculator`.
- **5, HE fuera de plazo.** Etiqueta "fuera de plazo" en Consulta por Obra.
  - `daily-attendance-table.blade.php`.
- **6, habilitar captura.** Botón con motivo en Consulta por Obra y "Retirar habilitación" mientras está vigente.
  - `DailyAttendanceTable` (`$can_unlock`) y su vista.
- **7, NSS.** La validación ignora guiones y espacios. Si un alta en obra trae un NSS que ya existe, no se guarda: regresa a la bandeja de Altas con "Fusionar" para ese trabajador.
  - `WorkerController` (`nssMatch()`), `WorkerAssignmentController`.
- **8, forma de pago.** "Completar y activar" sin cuenta lleva al perfil con el diálogo "Forma de pago" abierto.
  - `WorkerController::completeFieldRegistration`, `payout-methods/_profile.blade.php`.
- **9, día liberado.** Si llega un alta en obra con el día ya liberado, la captura se reabre sola 24 h como una habilitación con motivo automático. Al volver a liberar, la habilitación se cierra.
  - `FieldRegistrationService::register`, `DailyAttendanceService::isEditable`, mensaje en `WorkerController`.
- **10 y 11, periodo por defecto.** Autorización abre en el periodo terminado más reciente sin autorizar (hoy 20/11–26/11, porque 27/11 ya está autorizado). Controles semanales abre en el último periodo terminado (27/11–03/12).
  - `PayrollPeriodController::authorization`, `AttendanceAlertReviewController::weekly`.
- **12, pago anticipado.** La nómina de RH lista también el periodo actual y el siguiente. Por defecto sigue abriendo el más reciente con nómina.
  - `PayrollProjectController::hr`.
- **13, traducciones.** "Indica el motivo del rechazo.", "La fecha de inicio no puede ser anterior a hoy." y "Las fechas no pueden ser anteriores a hoy.".
  - `lang/es/validation.php`.
- **14, filtros.** Después de una acción en bloque en Descansos, Vacaciones o Correcciones, la bandeja regresa con sus filtros.
  - `Controller::inboxUrl`, usado en los tres controladores.
- **15, descanso rechazado.** Estatus "Rechazado: el día queda como Falta".
  - `RestRequest::statusLabel`.
- **16, bitácora.**
  - Celdas de nómina de RH: persona, campo, antes y después (`PayrollHr`).
  - Ajustes: nombre e importe con formato (`PayrollAdjustmentService`).
  - HE: nombre en lugar de "trabajador #" (`WorkerOvertimeService`).
  - HE fuera de plazo: quién las pidió (`LateOvertimeRequestService`).
  - Préstamos: importe, abonos y primer abono (`WorkerLoanController`).
  - Saldo inicial de caja de ahorro: ahora genera entrada (`StandingDeductionController`).
  - Captura general de RH: cada persona con antes → después (`DailyAttendanceService`).
- **17, formato.** "Cambios después de la revisión" muestra nombres de incidencia ("Asistencia → Libranza B") y fechas dd/mm/aaaa, también en Autorización. Los negativos salen como -$71.46 en Autorización, nómina de RH, Por persona, Costos y el recibo.
  - `PayrollProjectCalculator` y las vistas de esas pantallas.
- **18, detalles menores.**
  - "Revisar Proyecto" dice qué Obras faltan por marcar (`PayrollProjectReview`).
  - Los días normales reparten los centavos de forma acumulada: 7 días de $5,000 suman $5,000.00 (`PayrollProjectCalculator`).
  - Si una persona con aviso de salida pendiente se reasigna por otra vía, el aviso queda "Ya se movió por otra vía" y se avisa a quien lo pidió. Cuando RH resuelve el propio aviso, no se duplica (`WorkerAssignmentService`, `WorkerReleaseRequestService`).
- **19, altas y bajas.** La cuadrilla se toma de la membresía de la persona en esa fecha; si no hay, la de la asignación y, para una baja, la última en la que estuvo. Se agregó la marca "Pre-registro" y la columna "Estatus actual" en el CSV, como en el prototipo.
  - `StaffMovementReportService`, `StaffMovementsReport` y su vista.
  - **Sin cambio:** que la activación con "Dar de alta" no cuente y que un alta en obra pendiente sí cuente es lo que hace el prototipo (`staffMovements`: alta = fecha de ingreso o inicio del alta en obra).
- **20, migraciones.**
  - `2026_12_07_180000_add_project_payroll_and_salary_fields.php` crea los sueldos con vigencia desde el viernes del primer periodo de nómina registrado (o desde el viernes actual si no hay periodos). Solo aplica al correr la migración desde cero.
  - Se borró la migración vacía `2026_12_02_150000_add_cancellation_to_worker_terminations_table.php`: la columna `cancelled_at` ya la agrega `2026_12_07_170000`.
- **22, avisos de captura.** Las Obras que llevan aviso (con gente asignada hoy y que la persona puede capturar) se obtienen en una sola consulta, en lugar de 2 consultas por cada Obra activa. Los avisos son los mismos: se compararon los nombres de Obra con la lógica anterior para 11 usuarios en 3 horarios (33 casos iguales).
  - `DailyAttendanceService::notices`.
- **23, cálculo en vivo de la nómina.** La revisión de filas cerradas anteriores a HR-045 se consulta una vez por periodo, no una por Proyecto. Las fechas de asignaciones y vacaciones se convierten a texto una vez por persona, no en cada día. Las filas son idénticas a las de antes: se compararon 60 cálculos (4,532 filas) en `electrodb` y `electrodb_volume`, con y sin montos. Una nómina en vivo de 3 Proyectos bajó de 216 a 190 ms.
  - `PayrollProjectCalculator::reviewData`.
- **23, Costos.** Además de lo anterior:
  - **Caché de nóminas cerradas.** El aporte a Costos de cada Proyecto cerrado se guarda en caché por 30 días. La clave cambia si el Proyecto se reabre y se vuelve a cerrar, si cambia alguna de sus filas congeladas, o si una Obra cambia de Proyecto. Las filas anteriores a HR-045 no se guardan, porque dependen de los apoyos y HE vigentes. Es el primer uso de `Cache` en el módulo; el almacén es el de la app (`CACHE_STORE=database`).
  - **Modo Costos del cálculo en vivo** (`reviewData(..., for_costs: true)`, solo desde `PayrollLaborCostReport`). Carga a las personas del periodo una vez para todos sus Proyectos, con sus HE, incentivos, apoyos y descuentos. Omite lo que Costos no usa: quién capturó, la cuadrilla del día, el puesto y las correcciones pendientes.
  - Las personas de cada Proyecto se buscan primero por id, en lugar de un OR de subconsultas.
  - **Índice nuevo** `(date, project_work_id)` en `worker_attendances` (migración `2026_12_08_120000_add_date_index_to_worker_attendances_table.php`). Antes, buscar asistencias por fecha recorría la tabla completa, y eso crece con cada semana capturada. Ya se corrió en `electrodb` y `electrodb_volume`.
  - **Equivalencia.** El cálculo normal sigue idéntico al original (60 comparaciones, 4,532 filas). El modo Costos solo difiere en los campos que omite. Los totales de Costos son idénticos con y sin caché en 216 combinaciones de rango, agrupación y orden: en frío, en caliente, con un Proyecto reabierto y con una fila cambiada después de cerrar. En el navegador, Costos del 27/11 da $307,280.97, igual que en D6-31.
  - `PayrollLaborCostReport::data`, `PayrollProjectCalculator::reviewData` y `rows`.
- **21, saldo inicial de caja.** El saldo inicial cuenta desde el periodo en que se captura, porque es dinero acumulado antes (HR-038: saldo = inicial + aportaciones − devoluciones). Las aportaciones y devoluciones siguen contando solo de periodos anteriores.
  - `SavingsMovementService::balanceInCents` y `payrollAmounts`.

### Medición de volumen (D6-37)

Copia `electrodb_volume` de la base local con 234 personas más: 303 con asignación vigente, 14,054 asistencias y 2,416 HE, del 16/10 al 07/12, en las 8 Obras DEMO. Tiempo de servidor (mediana de 4 cargas, dentro del proceso de PHP, sin el arranque del servidor de desarrollo).

| Vista | Rol | Antes, 20/11 sin cerrar, día normal | Después, 20/11 sin cerrar | Después, periodos pasados cerrados |
|---|---|---|---|---|
| Costos 16/10–04/12 | RH jefe | 0.66 s · 187 consultas | 0.43 s · 108 consultas | 0.24 s · 79 consultas |
| Costos 16/10–04/12 | Dirección | 0.69 s · 176 consultas | 0.45 s · 95 consultas | 0.25 s · 66 consultas |
| Nómina de RH 20/11, Proyecto 1805 | RH jefe | 0.24 s · 67 consultas | 0.21 s · 72 consultas | 0.08 s · 48 consultas |
| Por persona 20/11 (226 filas) | RH jefe | 0.34 s · 108 consultas | 0.32 s · 116 consultas | 0.10 s · 46 consultas |
| Autorización | RH jefe | 0.32 s · 107 consultas | 0.30 s · 116 consultas | 0.09 s · 45 consultas |
| Revisión de incidencias 20/11 | Revisor | 0.19 s · 39 consultas | 0.17 s · 41 consultas | 0.15 s · 41 consultas |

Las columnas "Después" se midieron en día de incentivo, con la caché de Costos ya llena. La primera carga después de cerrar una nómina tarda 0.44–0.54 s. "20/11 sin cerrar" simula una reapertura (estatus "reviewed" y filas congeladas en null) dentro de una transacción que después se revierte: hay dos periodos calculados en vivo, el 20/11 y el actual.

Antes de corregir el hallazgo 22, en día de incentivo o después de las 18:00 cada página de RH sumaba 0.35–0.5 s y unas 250 consultas: por ejemplo, la Nómina de RH tardaba 0.77 s y Autorización 0.84 s.

"Al recargar no se pierde nada" se cumple: todo queda guardado en la base.

### Tests

`HumanResourcesAccessTest` y `WorkerPayrollImportTest` en MySQL `electrodb_testing`: 8 fallas, las mismas que en HEAD antes de los cambios. No hay tests de Costos ni del cálculo de nómina; las comparaciones de equivalencia se hicieron con scripts sobre `electrodb` y `electrodb_volume`.

- Ruta `payroll-periods.index` inexistente (3).
- Importación: "all() on array" (2).
- 403 para Supervisor y Gerente (3).

## Pendientes

- D6-25: ver en pantalla la "Devolución por baja" de $750 después de que el Revisor revise el 04–10/12 (desde el 09/12 a las 10:00).
- Hacer commit de los cambios.

## Base de datos

- Respaldo previo a las pruebas: `/private/tmp/claude-501/s/486810469610/scratchpad/electrodb_before_hr_tests.sql` (25 MB). Está en una carpeta temporal que se puede borrar; conviene moverlo si se quiere conservar.
- `electrodb` tiene los datos DEMO y todo lo que se hizo en las pruebas:
  - Periodo 27/11–03/12 autorizado.
  - Pago anticipado en 04–10/12.
  - Libranzas en A 100 %, B 50 % y C 0 %.
  - Préstamos, caja de ahorro y bajas de prueba.
- Datos que dejaron las pruebas de las correcciones:
  - Luis DEMO DIA LIBERADO (1462) en pre-registro, en la obra 118.
  - Pedro (1459) activo, con pago en efectivo.
  - DIEGO SOBERANO con Falta el 07/12 (LT Regiomontano).
  - El aviso de salida de Saul (id 2) sigue "pending".
  - RAUL DEMO CHAMPA (1461) fusionado en JOSE URIEL SANCHEZ HERNANDEZ (21); su asignación 64 quedó anulada.
- La migración del índice de asistencias ya se corrió en `electrodb`. Costos guarda sus entradas en la tabla `cache` con la clave `payroll-costs:*`.
- `electrodb_volume`: copia para medir D6-37, con los datos de volumen y las nóminas del 16/10 al 20/11 cerradas. Se puede borrar cuando ya no se necesite volver a medir.
- Sueldos: en la base local, 1385 sueldos siguen con vigencia al 04/12; los 76 de las pruebas se movieron a mano al 13/11. La corrección de la migración no los cambia porque ya corrió.
