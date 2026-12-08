# Pruebas de usuario · pasos demo RH v6 (D6-01 a D6-37)

Fecha: 08/12/2026 · Servidor: http://127.0.0.1:8000 · Usuarios con "Simular acceso".

## Cómo se adaptó el calendario

El reloj del servidor no se puede mover. Hoy es martes 08/12/2026; en el prototipo era el jueves 17/09.

- Los periodos van de viernes a jueves. El periodo actual es 04/12–10/12. Para que hoy fuera día de incentivo, se le puso un pago anticipado al 08/12.
- La nómina (D6-26 a D6-33) se probó con el periodo 27/11–03/12.
- Los datos de prueba se cargaron con scripts. Personas y usuarios llevan el prefijo DEMO o el dominio `@demo.electrohr.test`.

## Resultado por paso

| Paso | Resultado | Notas |
|---|---|---|
| D6-01 Asistencia en bloque | ✔ | Omite vacaciones y descanso rechazado. "Liberar" se bloquea sin incentivo. Hallazgo 1. |
| D6-02 HE de ayer | ✔ | No se pudo probar día festivo: no hay ninguno configurado. |
| D6-03 HE fuera de plazo | ✔ | La hora límite se bajó a las 09:00 para probarlo y luego se regresó a las 10:00. La segunda solicitud se rechaza: "ya tiene una solicitud de HE pendiente". |
| D6-04 Salida de Obra | ✔ | |
| D6-05 Proponer descanso | ✔ | Hallazgo 2. |
| D6-06 Alta en obra | ✔ | Hallazgos 1 y 9. |
| D6-07 Vacaciones | ✔ | Error 500 corregido. Hallazgo 13. |
| D6-08 Perfil reducido y DC3 | ✔ | La descarga del archivo DC3 individual no se probó (vive en S3). |
| D6-09 Móvil 390 px | ✔ | |
| D6-10 Visto bueno de solicitudes | ✔ | |
| D6-11 Solicitado por 2 Obras | ✔ | |
| D6-12 Salidas de Obra | ✔ | La baja queda al 07/12 (el día de cierre, no el último día trabajado). "Dejar sin asignación" la manda a Sin asignación. La campana de Mario muestra los resultados agrupados. Hallazgo 18. |
| D6-13 Descansos | ✔ | Último descanso y obra correctos. Aprobación en bloque de 10. La fecha pasada sale tachada y la propuesta vieja sale "Vencido". Hallazgos 2, 13, 14 y 15. |
| D6-14 Vacaciones en bloque | ✔ | Los avisos de traslape y fecha pasada salen en rojo. El bloque aprueba 4 y explica las omitidas. |
| D6-15 HE fuera de plazo (RH) | ✔ | No aparecen importes. Hallazgos 5 y 16. |
| D6-16 Altas en obra | ⚠ | La alta vencida sale en rojo y se activa, pero **no se abre "Forma de pago"** (hallazgo 8). La fusión se ofrece, pero solo porque el NSS duplicado se guardó (hallazgo 7). La fusión no se ejecutó. |
| D6-17 Corrección y retroactiva | ⚠ | Se aplican bien, pero después sale el error "El campo tab es inválido" (hallazgo 3). |
| D6-18 Anular asignación | ✔ | Avisa que se anulan 2 días capturados. La persona vuelve a Sin asignación. |
| D6-19 Habilitar captura 24 h | ⚠ | **No existe el botón** (hallazgo 6). Con un POST directo a la ruta, Fernando ve "Fecha habilitada…", libera el día y las HE siguen cerradas. |
| D6-20 Captura general | ✔ | Sin columna de incentivo para RH ayudante. Un día pasado pide motivo. Hallazgo 16. |
| D6-21 Incongruencias y controles | ✔ | Solo hay 3 tipos. Las alertas salen (7 de 7, HE todos los días, 100 % en bloque). Hallazgo 11. |
| D6-22 Lo que no ve RH ayudante | ✔ | |
| D6-23 Perfil completo | ✔ | "Expediente incompleto" sale. El recibo PDF abre después de autorizar. El cambio de forma de pago queda en la bitácora. |
| D6-24 Préstamos y caja | ✔ | Préstamo del módulo: se entrega el 04/12 y el primer abono es el 11/12. Préstamo anterior al módulo: saldo inicial $1,500. No había datos previos de abonos ni de personas sin forma de pago. |
| D6-25 Baja | ⚠ | Descanso y vacaciones quedan "Cancelado/Cancelada por baja". La devolución de caja no se pudo ver: el periodo 04–10/12 aún no está en nómina. No existe en la web ni entrada del ERP ni sincronización del celular. |
| D6-26 Revisión sin montos | ✔ | Sin importes, también en el CSV. No deja revisar sin marcar las Obras. Hallazgo 18. |
| D6-27 Nómina RH jefe | ⚠ | El pegado de 3×2 funciona con una sola entrada en la bitácora. **El salario final con diferencia mayor a $50 no se puede capturar celda por celda** (hallazgo 4). Al cerrar, el total queda congelado. |
| D6-28 Domingo y Libranzas | ✔ | Domingo = sueldo ÷ 6 + $50. Libranza B paga medio día. Lo cerrado no cambia. El cambio queda en la bitácora. |
| D6-29 Corrección de periodo cerrado | ✔ | Ajuste automático de −$1,071.43 en 04–10/12. El periodo cerrado no cambia. Hallazgo 3. |
| D6-30 Pago anticipado | ⚠ | Solo se puede poner en periodos que ya salen en la nómina; no en el siguiente (hallazgo 12). Aprobación muestra el aviso. |
| D6-31 Costos | ✔ | Agrupa por Gerente y por Obra y cuadra con los totales congelados. Costos no incluye reembolsos ($400). No había apoyos que revisar. |
| D6-32 Por persona | ✔ | Muestra el detalle por día. Los filtros se combinan y el CSV trae lo filtrado. |
| D6-33 Autorizar y Excel | ✔ | Al devolver un Proyecto, "Autorizar" se deshabilita con su razón. En el Excel: suma $307,680.97, cuenta completa, pago a un tercero en su cuenta, sin hoja de efectivo porque no hubo efectivo. Hallazgos 10 y 17. |
| D6-34 Altas y bajas | ⚠ | Agrupa y filtra bien. Hallazgo 15. El CSV no se descargó (es una descarga de Livewire). |
| D6-35 Integridad | ✔ | Préstamos, caja y nómina cerrada salen "Correcto". Autorizaciones salen "Con diferencias" solo por el periodo viejo 04/09/2026 (datos que ya existían). Respaldos quedaron fuera de alcance según el plan. |
| D6-36 Bitácora por rol | ⚠ | RH ayudante y Revisor no ven importes. Faltan detalles en varias entradas (hallazgo 16). |
| D6-37 Volumen | ⚠ | Con RH jefe las vistas tardan unos 0.5–0.55 s en el servidor de desarrollo; con Dirección, unos 0.17–0.2 s. El volumen de datos es de solo 4 semanas. |

## Hallazgos (sin corregir)

1. **El filtro de Cuadrilla solo muestra "Todas".** Desde HR-020 las cuadrillas son globales, pero el código las sigue filtrando por Obra.
   - Asistencias: `app/Livewire/HumanResources/DailyAttendanceTable.php:455`.
   - Diálogo de alta en obra: `app/Services/FieldRegistrationService.php:46`. En la nómina de RH pasa lo mismo.
2. **"Trabajados" sale en 0 cuando la persona no tiene descanso registrado**, aunque lleve semanas trabajando. Está en `app/Services/RestRequestService.php:206`.
3. **Aprobar una corrección redirige a `tab=corrections`**, que no existe. La corrección sí se aplica, pero el usuario ve "El campo tab es inválido". Está en `app/Http/Controllers/AttendanceCorrectionController.php:110`.
4. **El salario final no se puede capturar cuando la diferencia es mayor a $50.**
   - Si se escribe primero el motivo, se borra porque aún no hay salario final (`app/Services/PayrollProjectCalculator.php:368-371`).
   - Si se escribe primero el salario, se rechaza por falta de motivo.
   - Solo funciona pegando las dos celdas juntas.
5. **En Consulta por Obra, las HE aprobadas fuera de plazo no se distinguen**: no dicen "fuera de plazo". Está en `resources/views/livewire/human-resources/daily-attendance-table.blade.php:264`.
6. **No hay botón "Habilitar captura al Supervisor (24 h)"** en ninguna vista. La ruta sí existe: `routes/web.php:355`.
7. **La validación de NSS único no normaliza guiones.** "05158860337" se aceptó aunque ya existía "05-15-88-6033-7". Está en `app/Http/Controllers/WorkerController.php:678-682`.
8. **"Completar y activar" sin cuenta no pide forma de pago.** La persona queda "Sin forma de pago definida". Está en `WorkerController::completeFieldRegistration`, línea 302.
9. **Una alta en obra registrada sobre un día ya liberado** queda "Pendiente", aunque el mensaje dice que ya está disponible para captura.
10. **Autorización abre por defecto en el periodo abierto más viejo** (18/09/2026, un dato que ya existía), no en el que está "por autorizar". Está en `app/Http/Controllers/PayrollPeriodController.php:33`.
11. **Controles semanales abre por defecto el periodo futuro 18/12**, no el actual. Está en `app/Http/Controllers/AttendanceAlertReviewController.php:56`.
12. **Pago anticipado solo se ofrece en periodos que ya salen en la nómina de RH.** No se puede programar en el periodo siguiente.
13. **Hay mensajes de validación sin traducir:**
    - "El campo resolution es obligatorio cuando el campo action es rejected." (rechazar descansos sin motivo)
    - "El campo start date debe ser una fecha posterior o igual a today" (vacaciones)
14. **Después de aprobar en bloque se pierde el filtro de Proyecto.** Pasa en Descansos y en Vacaciones.
15. **El estatus de un descanso rechazado no dice que el día queda como Falta.**
16. **A varias entradas de la bitácora les falta detalle:**
    - HE fuera de plazo resuelta: no dice quién la pidió.
    - Ediciones de celda en nómina: solo dicen "actualizó un dato de nómina", sin persona, campo, antes y después.
    - Ajuste automático: dice "trabajador #62" en lugar del nombre.
    - Préstamo: no trae importe.
    - Saldo inicial de caja de ahorro: no genera entrada.
    - Captura general de RH: no nombra a la persona ni el valor anterior.
17. **"Cambios después de la revisión" muestra códigos y fechas crudas**, por ejemplo `attendance → day_off_b` y `2026-11-28`. La diferencia se muestra como `$-71.46`.
18. **Detalles menores:**
    - "Revisar Proyecto" está deshabilitado sin decir por qué.
    - Hay un redondeo de centavos: $5,000.03 por un sueldo semanal de $5,000.
    - El aviso de Saul, que ya se movió por otra vía, se queda en "pendiente" para siempre, aunque el contador de "Salidas de Obra" marca 0.
19. **Altas y bajas:**
    - La activación con "Dar de alta" no aparece como alta.
    - Una alta en obra todavía pendiente sí cuenta como alta.
    - Las bajas salen "Sin cuadrilla".
20. **Datos:**
    - La migración `2026_12_07_180000_add_project_payroll_and_salary_fields.php` creó los sueldos con vigencia desde 04/12, así que los periodos abiertos anteriores salían "No hay sueldo registrado". En la BD de pruebas se cambió la vigencia de 76 sueldos al 13/11.
    - La migración `2026_12_02_150000_add_cancellation_to_worker_terminations_table.php` es un archivo vacío (0 bytes) y se marcó como ejecutada a mano.

## Correcciones de código aplicadas (aprobadas; sin commit)

- **Directivas de Blade pegadas al texto**, en 3 vistas:
  - `_rest-proposal-modal`
  - `rest-requests/index`
  - `rest-requests/_inbox`
- **`@include('partials.flash')` cambiado a `human_resources.partials.flash`**, en 7 vistas:
  - audit-log
  - payroll-periods/authorization
  - payroll-settings/index
  - staff-requests/index
  - staff-requests/show
  - payroll/people
  - reports/staff-movements
- **`worker-assignments/index.blade.php`**: `@php`/`@endphp` cambiados por `<?php ?>` en las líneas 451 y 459.
- **`app/Models/ProjectWork.php`**: scope `assigned_workers`.
- **`app/Livewire/HumanResources/PayrollPeopleReport.php`**: `pageName`.
- **`app/Http/Controllers/WorkerAssignmentController.php`**: `positionCategoryId` y `rest_service` en `compact()`.
- **`app/Services/DailyAttendanceService.php`**: imports de `RestRequest` y `WorkerVacation`.

## Base de datos

- Respaldo previo a las pruebas: `/private/tmp/claude-501/s/486810469610/scratchpad/electrodb_before_hr_tests.sql` (25 MB). Está en una carpeta temporal que se puede borrar; conviene moverlo si se quiere conservar.
- `electrodb` tiene ahora los datos DEMO y todo lo que se hizo en las pruebas:
  - Periodo 27/11–03/12 autorizado.
  - Pago anticipado en 04–10/12.
  - Libranzas en A 100 %, B 50 % y C 0 %.
  - Préstamos, caja de ahorro y bajas de prueba.

## Hallazgos corregidos después del reporte (sin commit)

Se verificaron en Chrome el 08/12/2026, salvo el 4, que se probó con un script que deshace sus cambios.

- **Hallazgo 1, cuadrillas globales:**
  - El filtro de Asistencias lista todas las cuadrillas activas.
  - El alta en obra acepta cualquier cuadrilla activa.
- **Hallazgo 3:** aprobar una corrección vuelve a `tab=conflicts` con el aviso de éxito.
- **Hallazgo 4, salario final:**
  - El motivo escrito primero se conserva y el salario se puede capturar después.
  - Borrar el salario final borra también su motivo.
- **Hallazgo 6:** Consulta por Obra tiene el botón "Habilitar captura al Supervisor (24 h)", que pide motivo. Mientras la habilitación está vigente, aparece "Retirar habilitación".
- **Hallazgo 7, NSS:**
  - La validación ignora guiones y espacios.
  - Si un alta en obra trae un NSS que ya existe, no se guarda: se regresa a la bandeja de Altas con la opción "Fusionar" para ese trabajador.
- **Hallazgo 8:** "Completar y activar" sin cuenta lleva al perfil con el diálogo "Forma de pago" abierto.
- **Hallazgos 10 y 11, periodo por defecto:**
  - Autorización abre en el periodo terminado más reciente sin autorizar. Hoy es 20/11–26/11, porque 27/11 ya está autorizado.
  - Controles semanales abre en el último periodo terminado (27/11–03/12).
