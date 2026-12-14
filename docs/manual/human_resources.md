---
module: human_resources
name: Recursos Humanos
area: Recursos Humanos
covers: [HR-016, HR-018, HR-019, HR-020, HR-021, HR-022, HR-023, HR-024, HR-025, HR-026, HR-027, HR-028, HR-029, HR-030, HR-031, HR-032, HR-033, HR-034, HR-036, HR-037, HR-038, HR-039, HR-040, HR-041, HR-042, HR-043, HR-044, HR-045, HR-046, HR-047, HR-048, HR-049]
generated_at: 2026-12-08
status: generado
verified_by:
verified_at:
---

# Recursos Humanos

<!-- gen:intro -->
Usa este módulo para asignar personal a las Obras, capturar incidencias y preparar la nómina semanal. Desde aquí también puedes dar seguimiento a solicitudes, consultar expedientes y revisar la dispersión.

**Dónde está:** menú **Recursos Humanos**. Las opciones dependen de tu rol y de las Obras a las que tienes acceso. Usa **Asistencias** o **Bandeja de personal** para la operación diaria y **Recursos Humanos → Revisión de incidencias** para la revisión semanal.
<!-- /gen:intro -->

## Quién puede hacer qué

<!-- gen:roles -->
| Tarea | Quién |
|---|---|
| Consultar el perfil reducido, capturar por Obra y enviar solicitudes | **Supervisor** y **Gerente de Proyecto**, en sus Obras |
| Resolver solicitudes de Obra, operar la bandeja y capturar en general | **Recursos Humanos** (RH jefe), **RH Ayudante** y **admin**, según la acción |
| Revisar incidencias, HE e incentivos y enviar el Proyecto a RH | **Revisor de Nómina** y **admin** |
| Editar montos, administrar préstamos y cerrar Proyectos | RH jefe y **admin** |
| Consultar dispersión e informes con importes | RH jefe, **Dirección** y **admin** |
| Devolver un Proyecto o autorizar dispersión | **Dirección** y **admin** |

Con **RH Ayudante** no ves importes ni la letra del incentivo. Con **Revisor de Nómina** ves la letra y las horas, pero no los importes. Los accesos directos del menú a **Cuadrillas**, **Bajas** y **Categorías de puesto** se muestran a **admin**; los permisos en otras pantallas pueden ser distintos.
<!-- /gen:roles -->

## Conceptos

<!-- gen:concepts -->
- **Proyecto** y **Obra**: captura por Obra; revisa y cierra la nómina por Proyecto.
- **Cuadrilla**: grupo de personas que puede trabajar en distintas Obras. Mover a una persona de Obra no cambia por sí solo su cuadrilla.
- **Incidencia**: indica cómo se registra un día, por ejemplo, **Asistencia**, **Falta** o **Libranza A**. **Pendiente** significa que aún falta capturarlo.
- **HE**: horas extra. Se liberan aparte de las incidencias.
- **Periodo**: semana de viernes a jueves. Un **Pago anticipado** puede acortar los días que se pagan en ese periodo.
<!-- /gen:concepts -->

## Tareas

### Asistencias por Obra

<!-- step:human_resources.daily-attendance.index fp:409de113ed -->
#### Consultar el padrón de una Obra

Entra a **Recursos Humanos → Asistencias**. Si ves **Captura general**, cambia a **Consulta por Obra**. Elige **Obra** y **Fecha**, o usa **Hoy** o **Ayer**. Filtra por **Nombre o apodo**, **Cuadrilla**, **Cargo** o **Estado**. Revisa el aviso de captura y las marcas del padrón. Debajo puedes consultar **Descansos de esta Obra**.
<!-- /step -->

<!-- human:human_resources.daily-attendance.index -->
![Padrón de la Obra con las acciones de captura marcadas](img/human_resources/asistencias-padron.jpg)

1. Marca personas para actuar sobre varias a la vez.
2. Con personas marcadas aparece la captura en bloque: **Incidencia**, **Motivo** y **Aplicar en bloque**.
3. Pulsa la incidencia de una persona (o **Pendiente**) para capturarla o cambiarla.
4. **Apoyo…** solo aparece en las filas con incidencia trabajada.
5. **Liberar incidencias** cierra el día de la Obra cuando ya no quedan filas pendientes.
<!-- /human -->

<!-- step:human_resources.daily-attendance.index@capture fp:0d46270251 -->
#### Capturar una incidencia

Con el día abierto, pulsa la incidencia de la persona (o **Pendiente**). Elige **Incidencia** y, si cambias una ya guardada, escribe el motivo (máximo 500 caracteres). Pulsa **Guardar**. Si la fila está bloqueada, solicita una corrección cuando aparezca esa opción.
<!-- /step -->

<!-- step:human_resources.daily-attendance.index@captureBulk fp:3345739ad0 -->
#### Aplicar incidencias en bloque

Marca personas o usa la casilla del encabezado para seleccionar todo el padrón filtrado. Elige **Asistencia**, **Falta** o **Libranza A**, **Libranza B** o **Libranza C**. Escribe el motivo si cambias una incidencia y pulsa **Aplicar en bloque**. Revisa qué personas quedaron sin cambios: la captura en bloque no sustituye las incidencias bloqueadas.
<!-- /step -->

<!-- step:human_resources.daily-attendance.index@selectRoster fp:9d22640ca9 -->
#### Seleccionar el padrón filtrado

Usa la casilla **Seleccionar todo el padrón filtrado** o, si aparece, **Seleccionar padrón para descanso** o **Seleccionar padrón para vacaciones**. La selección abarca las filas que coinciden con los filtros, no solo las de la página visible.
<!-- /step -->

<!-- step:human_resources.daily-attendance.index@saveRate fp:0715cfe65d -->
#### Capturar el incentivo

En el día de incentivo (jueves en una semana completa, o el último día pagado con corte anticipado), elige **A**, **B**, **C**, **D** o **N/A** en **Incentivo** para cada persona. La selección se guarda al cambiarla. En Oficina aparece **N/A**.
<!-- /step -->

<!-- step:human_resources.daily-attendance.index@saveSupport fp:3b005faa1e -->
#### Registrar un apoyo en otra Obra

En una fila trabajada y editable, pulsa **Apoyo…**. Elige **Obra destino** y **Duración**: **Medio día** o **Día completo**. Guarda. Si ya no corresponde, abre la misma fila y pulsa **Quitar apoyo**.
<!-- /step -->

<!-- step:human_resources.daily-attendance.index@releaseDay fp:cc00830d62 -->
#### Liberar las incidencias del día

Revisa el padrón y pulsa **Liberar incidencias**. Confirma. Si faltan incidencias o letras de incentivo obligatorias, completa las filas pendientes antes de volver a intentar. Esto no libera las horas extra.
<!-- /step -->

<!-- step:human_resources.daily-attendance.index@captureOvertime fp:8982d26d27 -->
#### Capturar las horas extra de una persona

Abre **Ayer** y revisa el aviso **Horas extra**. Captura de 1 a 12 horas, en incrementos de media hora. Si hubo un apoyo, selecciona la Obra de cargo. Pulsa **Guardar HE**. Usa **Borrar HE** para quitar una captura mientras la ventana siga abierta.
<!-- /step -->

<!-- step:human_resources.daily-attendance.index@captureOvertimeBulk fp:f30581c1c3 -->
#### Aplicar horas extra en bloque

Mientras las HE estén abiertas, selecciona las personas, indica de 0 a 12 horas en incrementos de media hora y pulsa **Aplicar HE en bloque**. Confirma. El valor 0 borra las capturas de campo de la selección.
<!-- /step -->

<!-- step:human_resources.overtime.release fp:21aabfe2cc -->
#### Liberar horas extra

Revisa las HE de la Obra y fecha seleccionadas. Pulsa **Liberar horas extra** y confirma. La captura ordinaria cierra al liberar o al llegar la hora límite indicada en pantalla; si ya cerró, solicita horas fuera de plazo por persona.
<!-- /step -->

<!-- step:human_resources.daily-attendance.unlock fp:a08e95244b -->
#### Habilitar un día para el Supervisor

En **Asistencias → Consulta por Obra**, elige la **Obra** y una **Fecha** de hoy o anterior. Pulsa **Habilitar captura al Supervisor (24 h)**, captura **Motivo** (obligatorio, máximo 500 caracteres) y pulsa **Habilitar**. El Supervisor verá hasta cuándo puede capturar y liberar las incidencias. Esto no reabre las HE.
<!-- /step -->

<!-- step:human_resources.daily-attendance.unlock.revoke fp:69ccc1bfbf -->
#### Retirar una habilitación

Mientras el aviso indique que la captura sigue habilitada para el Supervisor, pulsa **Retirar habilitación** y confirma.
<!-- /step -->

### Captura general y control de incidencias

<!-- step:human_resources.daily-attendance.general fp:6d68a5d7df -->
#### Consultar la captura general

Entra a **Recursos Humanos → Asistencias → Captura general**. Elige **Fecha** (hoy o anterior). Usa **Proyecto**, **Obra**, **Cuadrilla**, **Cargo**, **Estado** o **Buscar** para acotar el padrón. Para revisar quién capturó o si una Obra liberó el día, abre **Consulta por Obra**.
<!-- /step -->

<!-- step:human_resources.daily-attendance.general@captureOne fp:ee183d0bcf -->
#### Capturar una fila desde la vista general

Abre la edición de la fila, elige la incidencia y pulsa **Guardar**. Si editas una fecha pasada o bloqueada, escribe el motivo; el máximo es 500 caracteres. Si eres **RH Ayudante**, no verás la columna de incentivo.
<!-- /step -->

<!-- step:human_resources.daily-attendance.general@togglePageSelection fp:1e432e1df5 -->
#### Seleccionar las filas de una página

En **Captura general**, usa **Seleccionar todos** en el encabezado para marcar o desmarcar a las personas de la página visible. Revisa la selección antes de aplicar una incidencia.
<!-- /step -->

<!-- step:human_resources.daily-attendance.general@captureSelected fp:7396a6433f -->
#### Capturar un bloque desde la vista general

Selecciona de 1 a 200 personas. Elige **Incidencia para seleccionados** e indica **Motivo (obligatorio para fechas pasadas o bloqueadas)** cuando corresponda (máximo 500 caracteres). Pulsa **Aplicar a seleccionados** y revisa el resultado.
<!-- /step -->

<!-- step:human_resources.daily-attendance.general@captureOvertime fp:1abe79837a -->
#### Corregir horas extra desde la vista general

Edita **Horas extra** de la persona. Indica de 0 a 16 horas con hasta dos decimales y captura **Motivo HE** (obligatorio, máximo 500 caracteres). Pulsa **Guardar HE** en la misma fila.
<!-- /step -->

<!-- step:human_resources.controls.index fp:ed6421ce67 -->
#### Consultar incongruencias diarias

Abre **Recursos Humanos → Incongruencias**. Busca por persona o filtra por tipo: **Activo sin asignación**, **Solicitado por más de una Obra** o **Corrección pendiente**. Abre el caso para resolverlo en **Bandeja de personal**.
<!-- /step -->

<!-- step:human_resources.controls.weekly fp:9e223ff5c4 -->
#### Consultar controles semanales

Entra a **Recursos Humanos → Controles semanales**. Se abre el último periodo terminado; puedes elegir otro. Revisa las alertas de 7 días trabajados, HE en todos los días trabajados, solicitudes de corrección y captura de asistencia en bloque.
<!-- /step -->

<!-- step:human_resources.controls.reviews.store fp:d82350b009 -->
#### Marcar una alerta como revisada

En **Controles semanales**, captura una nota obligatoria (máximo 500 caracteres) junto a la alerta y pulsa **Marcar como revisada**. Esto registra tu revisión; no cambia la asistencia.
<!-- /step -->

<!-- step:human_resources.controls.sample.store fp:6a3d678a70 -->
#### Generar una muestra para verificar en campo

Selecciona el periodo y pulsa **Generar muestra**. Revisa las ocho filas de persona y fecha, o las que haya si hay menos registros elegibles. Puedes generar una muestra por periodo.
<!-- /step -->

<!-- step:human_resources.controls.sample.update fp:11807b5aee -->
#### Registrar el resultado de la verificación

Para cada fila de la muestra, marca **Coincide** o **Discrepancia**. En una discrepancia es obligatorio escribir una nota (máximo 500 caracteres). Guarda el resultado.
<!-- /step -->

### Solicitudes, asignaciones y salidas de Obra

<!-- step:human_resources.staff-requests.index fp:e569ad0d26 -->
#### Buscar personal para una Obra

Abre **Recursos Humanos → Solicitud de personal** y elige **Proyecto / Obra**. En **Personal disponible**, combina **Nombre o apodo**, **Cuadrilla**, **Cargo**, **Situación** y **Ubicación actual**. Revisa si la persona ya está asignada o si alguien más la solicitó.
<!-- /step -->

<!-- step:human_resources.staff-requests.index@loadMoreWorkers fp:b16a96a1d1 -->
#### Ver más personas en los resultados

Al final de **Personal disponible**, pulsa **Ver más** si hay resultados adicionales.
<!-- /step -->

<!-- step:human_resources.staff-requests.index@addSelectedWorkers fp:3ccffec9fd -->
#### Agregar personas al borrador

Indica **A partir de**, marca al menos una persona y pulsa **Agregar seleccionados**. Verifica que aparezcan en **Borrador** antes de enviarlo.
<!-- /step -->

<!-- human:human_resources.staff-requests.index@addSelectedWorkers -->
![Solicitud de personal con un borrador sin enviar](img/human_resources/solicitud-personal.jpg)

1. Elige el **Proyecto / Obra** que solicita.
2. Marca a las personas en **Personal disponible** y agrégalas.
3. Revisa el **Borrador**: todavía no se ha enviado a RH.
4. **Enviar solicitud a RH** la envía.
<!-- /human -->

<!-- step:human_resources.staff-requests.index@addSelectedGroup fp:6fdd648658 -->
#### Agregar una cuadrilla al borrador

Elige **A partir de** y una **Cuadrilla**. Pulsa **Seleccionar cuadrilla** y revisa quiénes se agregaron al **Borrador**.
<!-- /step -->

<!-- step:human_resources.staff-requests.index@removeDraftLine fp:e3d6cdcb99 -->
#### Quitar a una persona del borrador

En **Borrador**, pulsa la X de su fila y confirma. No hace falta descartar el resto de la solicitud.
<!-- /step -->

<!-- step:human_resources.staff-requests.index@sendDraft fp:d6f92b345d -->
#### Enviar la solicitud a RH

Revisa **Borrador**. Confirma **A partir de** dentro del intervalo permitido por el selector y pulsa **Enviar solicitud a RH**. Da seguimiento en **Solicitudes enviadas**.
<!-- /step -->

<!-- step:human_resources.staff-requests.index@discardDraft fp:20eeafff04 -->
#### Descartar una solicitud que aún no envías

En **Borrador**, pulsa **Descartar borrador** y confirma. Se quitan todas sus personas.
<!-- /step -->

<!-- step:human_resources.staff-requests.index@withdrawLine fp:8389724fe1 -->
#### Retirar a alguien de una solicitud enviada

En **Solicitudes enviadas**, busca a la persona. Si sigue **Pendiente**, pulsa **Retirar** y confirma.
<!-- /step -->

<!-- step:human_resources.worker-assignments.index fp:cd2e313163 -->
#### Consultar la bandeja de personal

Entra a **Recursos Humanos → Bandeja de personal**. Usa **Sin asignación** para encontrar personal activo sin Obra ni Oficina. En **Historial**, filtra por persona, Proyecto, Obra, cuadrilla o estatus. En **Pendientes**, **Conflictos** y **Altas**, revisa lo que necesita resolución.
<!-- /step -->

<!-- step:human_resources.staff-requests.show fp:ac195a24f8 -->
#### Consultar el detalle de una solicitud

Desde **Bandeja de personal → Pendientes**, abre la solicitud. Revisa la Obra, la fecha, quién la envió y el estatus de cada persona.
<!-- /step -->

<!-- step:human_resources.staff-requests.approve fp:035bc0beed -->
#### Dar el visto bueno a una solicitud

En **Pendientes**, pulsa **Visto bueno**. Revisa cuántas personas quedaron aprobadas y cuántas se enviaron a **Conflictos**.
<!-- /step -->

<!-- step:human_resources.staff-requests.reject fp:c53f04a569 -->
#### Rechazar la solicitud completa

Abre el detalle de la solicitud y usa **Rechazar…**. Escribe el motivo obligatorio (máximo 500 caracteres) y confirma.
<!-- /step -->

<!-- step:human_resources.staff-requests.lines.reject fp:4472906548 -->
#### Rechazar una persona sin rechazar toda la solicitud

En el detalle, escribe el motivo en la fila pendiente (máximo 500 caracteres) y pulsa **Rechazar** en esa fila.
<!-- /step -->

<!-- step:human_resources.staff-requests.lines.withdraw fp:db7dd250f3 -->
#### Retirar a una persona desde el detalle

Si abriste el detalle de una solicitud de tu Obra y la línea aún está pendiente, pulsa **Retirar** en la fila.
<!-- /step -->

<!-- step:human_resources.staff-requests.lines.resolve-conflict fp:1f8ccd32e4 -->
#### Resolver una solicitud con conflicto

En **Conflictos**, revisa la ubicación actual y las Obras que solicitan a la persona. Usa **Asignar aquí** en la Obra que elijas, **Dejar donde está** u **Otra Obra…**. Para una tercera Obra, selecciona el destino y la fecha de inicio. Al resolver, se rechazan las demás solicitudes en conflicto de esa persona.
<!-- /step -->

<!-- human:human_resources.staff-requests.lines.resolve-conflict -->
![Caso en Conflictos con las opciones para resolverlo](img/human_resources/conflictos.jpg)

1. Revisa dónde está la persona hoy.
2. **Asignar aquí**: la mueve a la Obra que la solicita.
3. **Dejar donde está**: se queda en su Obra actual.
4. **Otra Obra**: elige destino y fecha, y pulsa **Asignar a otra Obra**.
<!-- /human -->

<!-- step:human_resources.worker-assignments.assign fp:f40084c500 -->
#### Asignar personal sin Obra

En **Bandeja de personal → Sin asignación**, elige a la persona y pulsa **Asignar**. Indica **Obra** y fecha de inicio, y guarda. La persona aparece en el padrón desde esa fecha.
<!-- /step -->

<!-- step:human_resources.worker-assignments.reassign fp:f71f2721f5 -->
#### Reasignar a otra Obra

En **Historial**, busca la asignación y pulsa **Reasignar**. Indica la Obra destino y la fecha de inicio, y confirma.
<!-- /step -->

<!-- step:human_resources.worker-assignments.void fp:9ebe497cff -->
#### Anular una asignación

En **Historial**, pulsa **Anular**. Revisa cuántos días de captura se anularán. Escribe el motivo obligatorio (máximo 500 caracteres) y confirma.
<!-- /step -->

<!-- step:human_resources.worker-assignments.office.add fp:659b8032ad -->
#### Agregar a una persona a Oficina

En el perfil de la persona, pulsa **Agregar a Oficina** y confirma.
<!-- /step -->

<!-- step:human_resources.worker-assignments.office.remove fp:b377459a8a -->
#### Quitar a una persona de Oficina

En el perfil, pulsa **Quitar de Oficina**. Revisa dónde quedó la persona antes de asignarla a otra Obra.
<!-- /step -->

<!-- step:human_resources.daily-attendance.index@reportDeparture fp:d338edf1dc -->
#### Avisar una salida desde Asistencias

En la fila del **Padrón de la Obra**, pulsa **Ya no está en mi Obra…**. Indica **Último día en la Obra** (hoy o anterior) y **Motivo**. Puedes agregar **Nota** de hasta 500 caracteres. Pulsa **Avisar a RH** y comprueba la marca **Salida en RH**.
<!-- /step -->

<!-- step:human_resources.release-requests.store fp:f7293e2d25 -->
#### Avisar una salida desde Mis trabajadores

En **Mis trabajadores** o en el perfil, usa **Ya no está en mi Obra…**. Selecciona al menos una persona, indica el último día (hoy o anterior) y el motivo. La nota es opcional (máximo 500 caracteres). Envía el aviso.
<!-- /step -->

<!-- step:human_resources.release-requests.index fp:bbf22c7098 -->
#### Dar seguimiento a salidas de Obra

Entra a **Recursos Humanos → Salidas de Obra**. Revisa persona, Obra, último día, motivo, nota y quién envió el aviso. Si ves **Cierre** con fecha distinta, hay captura posterior al último día informado.
<!-- /step -->

<!-- step:human_resources.release-requests.resolve fp:bb66d0b9fe -->
#### Resolver un aviso de salida

En **Salidas de Obra**, elige **Reasignar…** (Obra y fecha), **Registrar baja…** (tipo de baja), **Dejar sin asignación** o **Rechazar…** (motivo obligatorio, máximo 500 caracteres). Para resolver varias juntas, usa **Dejar selección sin asignación** o **Rechazar selección…**. Quien reportó recibe el resultado en sus avisos.
<!-- /step -->

### Descansos, vacaciones, HE fuera de plazo y correcciones

<!-- step:human_resources.daily-attendance.index@proposeRest fp:3efccefd6f -->
#### Proponer descansos desde Asistencias

Marca personas y pulsa **Proponer descanso** (el botón indica cuántas personas marcaste). Revisa el último descanso y los días trabajados registrados. Elige una o más fechas distintas, entre hoy y los siguientes 13 días. **Motivo (opcional)** admite hasta 255 caracteres. Pulsa **Enviar propuesta**.
<!-- /step -->

<!-- step:human_resources.daily-attendance.index@requestVacation fp:5cba7ece73 -->
#### Solicitar vacaciones desde Asistencias

Marca personas y pulsa **Solicitar vacaciones** (el botón indica cuántas personas marcaste). Indica **Inicio** (hoy o posterior) y **Fin** (igual o posterior al inicio). **Notas (opcional)** admite hasta 1,000 caracteres. Pulsa **Enviar solicitud**.
<!-- /step -->

<!-- step:human_resources.rest-requests.store fp:dae3ea3be6 -->
#### Proponer descansos desde el listado o perfil de personal

En **Mis trabajadores** o en el perfil, pulsa **Proponer descanso…**. Verifica la Obra y las personas. Elige días distintos a partir de hoy y agrega un motivo si corresponde (máximo 255 caracteres). Envía la propuesta.
<!-- /step -->

<!-- step:human_resources.rest-requests.index fp:bb73083a3a -->
#### Consultar propuestas de descanso

Abre **Recursos Humanos → Descansos**. Revisa **Último descanso (Obra)** y los días trabajados registrados desde entonces; si no hay descanso previo, la pantalla cuenta los días trabajados registrados. Una propuesta sin fechas por aprobar aparece como **Vencido**.
<!-- /step -->

<!-- step:human_resources.rest-requests.resolve fp:814d36f14d -->
#### Aprobar o rechazar descansos

Filtra por **Proyecto** y **Obra**. Marca las propuestas y usa **Aprobar seleccionadas** o la opción de rechazo. El rechazo exige motivo (máximo 500 caracteres). Revisa las fechas omitidas: una fecha pasada no se aprueba. Un descanso rechazado muestra **Rechazado: el día queda como Falta**.
<!-- /step -->

<!-- step:human_resources.worker-vacations.store fp:0fd84939e9 -->
#### Solicitar vacaciones desde Vacaciones o el perfil

Abre **Nueva solicitud de vacaciones** en el perfil o usa la opción de solicitud del listado. Selecciona a la persona si la pantalla lo pide. Indica **Inicio** desde hoy y **Fin** igual o posterior. Añade **Notas** si las necesitas (máximo 1,000 caracteres) y pulsa **Enviar solicitud**.
<!-- /step -->

<!-- step:human_resources.worker-vacations.index fp:1335480396 -->
#### Consultar solicitudes de vacaciones

Abre **Recursos Humanos → Vacaciones**. Consulta las solicitudes visibles para tu rol. En el perfil puedes consultar también los días tomados, programados y pendientes del año.
<!-- /step -->

<!-- step:human_resources.worker-vacations.show fp:496ff335f1 -->
#### Ver el detalle de vacaciones

Abre una solicitud en **Vacaciones**. Revisa a la persona, el rango de días, el estatus y las notas antes de resolverla.
<!-- /step -->

<!-- step:human_resources.worker-vacations.resolve fp:7486876526 -->
#### Resolver vacaciones desde la bandeja

Marca una o varias solicitudes pendientes. Aprueba o rechaza la selección; para rechazar, escribe el motivo obligatorio (máximo 500 caracteres). Revisa los avisos de fechas pasadas o traslapadas y el resumen de aprobadas y omitidas.
<!-- /step -->

<!-- step:human_resources.worker-vacations.approve fp:0133b96a24 -->
#### Aprobar una solicitud desde su detalle o el perfil

Abre una solicitud pendiente. Pulsa **Aprobar** si sus fechas siguen siendo válidas y no se traslapan.
<!-- /step -->

<!-- step:human_resources.worker-vacations.update fp:47f64a0b12 -->
#### Editar una solicitud pendiente

Abre el detalle y pulsa **Editar**. Verifica **Trabajador** y **Fecha de solicitud**, indica el nuevo rango desde hoy y pulsa **Guardar cambios**. **Fin** no puede ser anterior a **Inicio**; **Notas** admite hasta 1,000 caracteres.
<!-- /step -->

<!-- step:human_resources.worker-vacations.cancel fp:1bca5f9268 -->
#### Cancelar vacaciones

Desde el detalle o perfil, usa **Cancelar…** en la solicitud. Escribe el motivo obligatorio (máximo 500 caracteres) y confirma con **Cancelar vacaciones**.
<!-- /step -->

<!-- step:human_resources.worker-vacations.destroy fp:0407c705df -->
#### Eliminar una solicitud de vacaciones

Si el detalle ofrece **Eliminar solicitud**, pulsa el botón y confirma. No uses esta acción para cancelar días ya aprobados.
<!-- /step -->

<!-- step:human_resources.late-overtime-requests.store fp:4bc807063e -->
#### Solicitar horas extra fuera de plazo

Con la captura cerrada, abre la fecha pasada en **Asistencias** y pulsa **HE fuera de plazo…** en la fila trabajada. Captura de 1 a 16 horas y un motivo obligatorio (máximo 500 caracteres). Envía la solicitud. No puedes enviar otra para la misma persona y fecha mientras haya una pendiente.
<!-- /step -->

<!-- step:human_resources.late-overtime-requests.index fp:9cf58a9745 -->
#### Consultar solicitudes de HE fuera de plazo

Abre **Recursos Humanos → HE fuera de plazo**. Revisa persona, Obra, día, horas, motivo y quién solicitó. Si tienes acceso a todas las Obras, usa los filtros de Proyecto u Obra.
<!-- /step -->

<!-- step:human_resources.late-overtime-requests.resolve fp:247e35f9ad -->
#### Aprobar o rechazar horas extra fuera de plazo

En la fila, usa **Aprobar…** o **Rechazar…**. Para varias, marca las casillas y pulsa **Aprobar seleccionadas…** o **Rechazar seleccionadas…**. Escribe el motivo de rechazo (máximo 500 caracteres). Comprueba las aprobadas en **Consulta por Obra** con la marca **fuera de plazo**.
<!-- /step -->

<!-- step:human_resources.attendance-corrections.store fp:f873a29e43 -->
#### Solicitar una corrección de asistencia

En un día cerrado o una fila bloqueada, pulsa **Solicitar corrección…**. Si alguien no estaba en el padrón, pulsa **Registrar día(s) de persona fuera del padrón…** e indica la persona y los días. Elige la incidencia propuesta, captura un motivo obligatorio (máximo 500 caracteres) y envía la solicitud.
<!-- /step -->

<!-- step:human_resources.attendance-corrections.index fp:096544e3b2 -->
#### Consultar correcciones de asistencia

Entra a **Recursos Humanos → Correcciones de asistencia**. Como solicitante, ves tus solicitudes. Si puedes resolverlas, la opción abre **Bandeja de personal → Conflictos**. Revisa la Obra, las fechas, la captura actual, la propuesta y el motivo.
<!-- /step -->

<!-- step:human_resources.attendance-corrections.resolve fp:b0d3e51fb3 -->
#### Resolver correcciones de asistencia

Usa **Aprobar…** o **Rechazar…** en la fila, o resuelve la selección. En ambos casos escribe una nota de hasta 500 caracteres. Si apruebas un cambio que afecta una nómina cerrada, revisa **Ajustes** en el siguiente periodo abierto; la nómina cerrada no se reescribe.
<!-- /step -->

### Trabajadores, altas y bajas

<!-- step:human_resources.workers.index fp:a57ca17fc2 -->
#### Buscar trabajadores

Abre **Recursos Humanos → Trabajadores** o **Recursos Humanos → Mis trabajadores**. Usa los filtros para localizar a la persona. Como Supervisor o Gerente, el listado se limita a tu personal; puedes seleccionar varias filas para acciones disponibles de Obra.
<!-- /step -->

<!-- step:human_resources.workers.show fp:80b5a7258c -->
#### Consultar el perfil de una persona

Abre su nombre en el listado. Revisa el NSS, la CURP, los documentos y **Certificaciones DC3**. El perfil de Obra no muestra sueldos, cuenta bancaria ni recibos. Con acceso a montos, consulta también la forma de pago y los datos de nómina.
<!-- /step -->

<!-- step:human_resources.workers.profile-photo fp:7d0559243f -->
#### Identificar a una persona por su fotografía

Si tiene una **Fotografía de perfil**, puedes verla en su fila del listado y en el encabezado del perfil. No hace falta descargarla.
<!-- /step -->

<!-- step:human_resources.workers.store fp:98e8a2cec8 -->
#### Registrar un trabajador desde RH

En **Trabajadores**, pulsa **Nuevo trabajador**. Captura **Nombre(s)** y **Apellidos** (hasta 255 caracteres cada uno), **No. de empleado (NSS)** (hasta 50 caracteres y sin duplicar un registro), **Fecha de alta**, **Tipo de pago** y, si se muestra, **Sueldo semanal** no negativo. Completa los datos opcionales y guarda. Puedes agregar **Fotografía de perfil** en JPG, JPEG o PNG de hasta 10 MB.
<!-- /step -->

<!-- step:human_resources.workers.update fp:aa1214da5f -->
#### Editar los datos de un trabajador

Abre el perfil y pulsa **Editar**. Corrige los datos y pulsa **Guardar cambios**. Los requisitos son los mismos que al registrar. Si no ves **Sueldo semanal** ni **No. de cuenta bancaria**, guardarlos no es parte de tu edición y se conservan sus valores.
<!-- /step -->

<!-- step:human_resources.workers.pre-register fp:4f4ff48876 -->
#### Marcar un pre-registro

En el perfil, pulsa **Marcar pre-registro** cuando la opción esté disponible. Verifica el estado antes de solicitar o asignar a la persona.
<!-- /step -->

<!-- step:human_resources.workers.activate fp:b643853e09 -->
#### Dar de alta desde el perfil

En un perfil en pre-registro, revisa el expediente. Pulsa **Dar de alta**. Si aparece **Dar de alta sin expediente completo**, esa opción activa el registro sin completar sus documentos.
<!-- /step -->

<!-- step:human_resources.workers.field-registration fp:36d4447096 -->
#### Registrar un alta en Obra

En **Asistencias**, elige la **Obra** y pulsa **Alta en obra…**. Captura **Nombre(s)**, **Apellidos**, **Apodo** (hasta 255 caracteres cada uno), **Cargo**, **Fecha de inicio** entre el inicio del periodo actual y hoy, **Sueldo semanal acordado** no negativo, **NSS** de 11 dígitos y **CURP** de 18 caracteres alfanuméricos. **Cuadrilla** es opcional. Pulsa **Registrar alta en obra**. La persona queda pendiente de revisión de RH; si el día ya estaba liberado, revisa si la captura quedó habilitada por 24 horas.
<!-- /step -->

<!-- step:human_resources.workers.complete-field-registration fp:9436d9d244 -->
#### Completar y activar un alta en Obra

Abre **Bandeja de personal → Altas** y pulsa **Completar y activar**. Si tienes acceso a montos, captura **Sueldo oficial semanal** (obligatorio, no negativo) y, si la tienes, **No. de cuenta bancaria**. Si al activar no hay cuenta ni forma de pago y puedes editarla, se abre **Forma de pago** en el perfil.
<!-- /step -->

<!-- step:human_resources.workers.reject-field-registration fp:7707c57362 -->
#### Rechazar un alta en Obra

En **Altas**, pulsa la opción de rechazo del registro pendiente. Captura **Motivo** (obligatorio, máximo 500 caracteres) y confirma.
<!-- /step -->

<!-- step:human_resources.workers.merge-field-registration fp:d963520ed6 -->
#### Fusionar un alta duplicada

Si en **Altas** aparece **Fusionar**, confirma que el registro existente corresponde a la misma persona. Pulsa **Fusionar** y revisa la confirmación: la fusión no se puede deshacer. La asignación provisional del alta se anula.
<!-- /step -->

<!-- step:human_resources.workers.export fp:8c188128e5 -->
#### Exportar el listado de trabajadores

En **Trabajadores**, pulsa **Exportar** si tienes acceso al listado completo. El archivo omite sueldo y cuenta para quienes no pueden ver montos.
<!-- /step -->

<!-- step:human_resources.workers.import-payroll fp:d3bb74ec05 -->
#### Importar trabajadores

En **Trabajadores**, pulsa **Importar Trabajadores**. Elige un archivo Excel o CSV de hasta 10 MB y pulsa **Importar**. Revisa el resultado antes de repetir la carga.
<!-- /step -->

<!-- step:human_resources.workers.destroy fp:3dad9b22c5 -->
#### Eliminar un trabajador

Si el listado muestra **Eliminar trabajador**, confirma que elegiste a la persona correcta antes de continuar. Para registrar el fin de la relación laboral, usa **Registrar baja** en lugar de eliminar el registro.
<!-- /step -->

<!-- step:human_resources.workers.terminate fp:54a7574fe2 -->
#### Registrar una baja desde el perfil

Pulsa **Registrar baja**. Indica **Tipo** (**Renuncia**, **Despido** o **Descanso**) y **Fecha**, ambos obligatorios. **Motivo** admite hasta 255 caracteres. Confirma con **Registrar baja**. Revisa el cierre de la asignación y la cancelación de descansos y vacaciones posteriores aplicables.
<!-- /step -->

<!-- step:human_resources.worker-terminations.index fp:f51a629fc4 -->
#### Consultar el historial de bajas

Con acceso al menú, abre **Recursos Humanos → Bajas**. Localiza el movimiento antes de abrir el detalle.
<!-- /step -->

<!-- step:human_resources.worker-terminations.show fp:721002a2d3 -->
#### Consultar una baja

Abre el movimiento en **Bajas** y revisa persona, fecha, tipo y motivo. Si necesitas registrar un reingreso o corregir una baja, abre el perfil y elige la acción que corresponda.
<!-- /step -->

<!-- step:human_resources.workers.reactivate fp:d1f61c1903 -->
#### Reactivar después de una baja

En el perfil de baja, captura **Motivo de recontratación** (obligatorio, máximo 1,000 caracteres) y pulsa **Recontratar**. La baja permanece en el historial.
<!-- /step -->

<!-- step:human_resources.workers.cancel-termination fp:c0f0dfb32b -->
#### Cancelar una baja

En el perfil, captura **Motivo de cancelación** (obligatorio, máximo 1,000 caracteres) y pulsa **Cancelar baja (registrada por error)** si la opción está disponible. Usa esta acción para corregir una baja, no para registrar un reingreso.
<!-- /step -->

### Expedientes, certificaciones y catálogos

<!-- step:human_resources.workers.file.show fp:1e96ae1cad -->
#### Consultar el expediente

Desde el perfil, abre el expediente. Revisa qué documentos están disponibles, cuáles faltan y las **Certificaciones DC3**. Comprueba la vigencia antes de usar una constancia.
<!-- /step -->

<!-- step:human_resources.workers.file.update fp:85ea1d646a -->
#### Actualizar documentos del expediente

Con permiso de edición, adjunta los documentos en sus campos. Se aceptan PDF, JPG, JPEG y PNG de hasta 10 MB por archivo. Completa las fechas que correspondan y guarda. Las notas admiten hasta 1,000 caracteres.
<!-- /step -->

<!-- step:human_resources.workers.file.download-all fp:1921d3a6c6 -->
#### Descargar la documentación reunida

Pulsa **Descargar documentación (PDF)** en el expediente o perfil para obtener los documentos disponibles en un solo archivo.
<!-- /step -->

<!-- step:human_resources.workers.file.download fp:516a42b16e -->
#### Descargar un documento del expediente

En el expediente, pulsa el icono de descarga junto al documento que necesitas.
<!-- /step -->

<!-- step:human_resources.workers.file.dc3.download fp:d2c836464c -->
#### Descargar una constancia DC3

En **Certificaciones DC3**, usa el icono de descarga junto al identificador de la constancia.
<!-- /step -->

<!-- step:human_resources.workers.file.dc3.store fp:07a15ce5f4 -->
#### Agregar una certificación DC3

En **Certificaciones DC3**, captura **Identificador** (hasta 100 caracteres) y **Curso** (hasta 255). Adjunta el archivo obligatorio (PDF, JPG, JPEG o PNG de hasta 10 MB). Si indicas el vencimiento, no puede ser anterior a la expedición; si indicas horas, deben ser un entero de al menos 1. Guarda.
<!-- /step -->

<!-- step:human_resources.workers.file.dc3.update fp:5fee5804e5 -->
#### Actualizar una certificación DC3

Abre la edición de la constancia. Conserva o actualiza **Identificador**, revisa las fechas y guarda los cambios. Solo adjunta un archivo si quieres reemplazar la constancia; se aplican los mismos límites de formato y tamaño.
<!-- /step -->

<!-- step:human_resources.workers.file.dc3.destroy fp:1f02f47fab -->
#### Eliminar una certificación DC3

En la fila de la constancia, pulsa el icono de eliminar y confirma.
<!-- /step -->

<!-- step:human_resources.workers.dc3-export.pdf fp:e7924145f5 -->
#### Descargar constancias DC3 en PDF

Aplica los filtros en **Trabajadores** o **Mis trabajadores** y pulsa **DC3 filtradas (PDF)**. Se respeta el alcance del listado.
<!-- /step -->

<!-- step:human_resources.workers.dc3-export.csv fp:6ab9d1ecd1 -->
#### Exportar el listado DC3

Aplica los filtros y pulsa **DC3 filtradas (CSV)** para obtener los datos de las certificaciones del listado filtrado.
<!-- /step -->

<!-- step:human_resources.worker-groups.index fp:39496b80f1 -->
#### Consultar cuadrillas

Entra a **Recursos Humanos → Cuadrillas** si aparece en tu menú, o pulsa **Cuadrillas** en el listado de trabajadores si tienes acceso. Usa **Buscar cuadrilla** o filtra por estatus. Revisa **Integrantes** y **Cobertura DC3**.
<!-- /step -->

<!-- step:human_resources.worker-groups.show fp:0cce30973f -->
#### Consultar integrantes e historial de una cuadrilla

Pulsa el nombre de la cuadrilla o **Ver cuadrilla**. Consulta a los integrantes y el historial de entradas y salidas.
<!-- /step -->

<!-- step:human_resources.worker-groups.store fp:e7b574d6b6 -->
#### Crear una cuadrilla

Pulsa **Nueva cuadrilla**. Captura el nombre (obligatorio, máximo 255 caracteres) y el estatus; puedes incluir notas de hasta 1,000 caracteres. Pulsa **Guardar**.
<!-- /step -->

<!-- step:human_resources.worker-groups.update fp:ac7ba5f530 -->
#### Editar una cuadrilla

Pulsa **Editar**. Actualiza nombre, estatus o notas y pulsa **Guardar cambios**. No necesitas editar la cuadrilla para cambiar la Obra de un integrante.
<!-- /step -->

<!-- step:human_resources.worker-groups.members.search fp:dd9a1ba68b -->
#### Buscar a quién agregar a una cuadrilla

En el detalle de la cuadrilla, busca a la persona y selecciónala en los resultados. Usa **Cambiar** si seleccionaste a otra persona.
<!-- /step -->

<!-- step:human_resources.worker-groups.members.add fp:a07cb12994 -->
#### Agregar a una persona a una cuadrilla

En el detalle de una cuadrilla activa, selecciona a la persona, captura la fecha de ingreso y pulsa **Asignar a cuadrilla**. Revisa el historial si venía de otra cuadrilla.
<!-- /step -->

<!-- step:human_resources.worker-groups.members.remove fp:7d39841fc7 -->
#### Retirar a alguien de una cuadrilla

En la fila de la persona, indica la fecha de salida y pulsa **Remover**. El movimiento queda en el historial.
<!-- /step -->

<!-- step:human_resources.worker-groups.destroy fp:99a62d44d8 -->
#### Eliminar una cuadrilla

En **Cuadrillas**, pulsa **Eliminar cuadrilla** y confirma. No puedes eliminarla mientras tenga integrantes activos.
<!-- /step -->

<!-- step:human_resources.position-categories.index fp:a2e9d39208 -->
#### Consultar las categorías de puesto

Abre **Recursos Humanos → Categorías de puesto**. Consulta las categorías y su estado antes de agregar o editar una.
<!-- /step -->

<!-- step:human_resources.position-categories.store fp:4d61b5dca8 -->
#### Agregar una categoría de puesto

Abre el formulario de alta en **Categorías de puesto**. Captura un nombre no duplicado y selecciona si está activa. Puedes agregar notas de hasta 1,000 caracteres. Guarda.
<!-- /step -->

<!-- step:human_resources.position-categories.update fp:3c15d1bc4f -->
#### Editar una categoría de puesto

Abre la edición de la fila. Corrige el nombre, el estado o las notas y guarda.
<!-- /step -->

<!-- step:human_resources.position-categories.destroy fp:d0edeac03c -->
#### Eliminar una categoría de puesto

Usa la opción de eliminar en la fila y confirma. Si está en uso, conserva el registro y revisa si corresponde desactivarlo.
<!-- /step -->

### Forma de pago, préstamos y caja de ahorro

<!-- step:human_resources.payout-methods.index fp:2609b56655 -->
#### Consultar formas de pago y beneficiarios

Abre **Recursos Humanos → Préstamos y caja de ahorro → Beneficiarios y forma de pago**. Busca a la persona o filtra por forma de pago para localizar registros sin forma asignada. Revisa las cuentas registradas en la misma pantalla.
<!-- /step -->

<!-- step:human_resources.payout-methods.store fp:53fa96b41d -->
#### Cambiar la forma de pago o registrar una cuenta de otra persona

En el listado o perfil, abre **Cambiar forma de pago…**. Elige **Su cuenta**, **Otro trabajador**, **Otra persona** o **Efectivo**. Para **Otro trabajador**, indica a quién se paga; para **Otra persona**, elige una **Cuenta registrada** o **Registrar una cuenta nueva**. La cuenta nueva requiere titular y número de hasta 18 caracteres; banco y parentesco son opcionales. Captura **Motivo** (obligatorio, máximo 1,000 caracteres) y pulsa **Guardar cambio**. También puedes registrar una cuenta desde el listado de beneficiarios sin asignarla en ese momento.
<!-- /step -->

<!-- human:human_resources.payout-methods.store -->
![Ventana Cambiar forma de pago](img/human_resources/forma-de-pago.jpg)

1. **Forma de pago**: define cuáles de los campos siguientes debes llenar.
2. Para **Otro trabajador**: a quién se le paga.
3. Para **Otra persona**: una cuenta registrada o una cuenta nueva.
4. **Motivo** del cambio, obligatorio.
<!-- /human -->

<!-- step:human_resources.payout-methods.payees.deactivate fp:57d5f7c782 -->
#### Desactivar una cuenta de beneficiario

En la lista de cuentas registradas, pulsa **Desactivar** y confirma. La cuenta queda en el historial y ya no se puede seleccionar para cambios nuevos.
<!-- /step -->

<!-- step:human_resources.worker-loans.index fp:4f6c08a008 -->
#### Consultar préstamos

Abre **Recursos Humanos → Préstamos y caja de ahorro**. Busca por persona, concepto o estado. Revisa importe, abono, saldo y a quién se dispersa.
<!-- /step -->

<!-- step:human_resources.worker-loans.store fp:a65b4bad71 -->
#### Registrar un préstamo

Pulsa **Nuevo préstamo** desde el listado o el perfil. Elige **Trabajador** y **Origen**. Indica **Importe** positivo o, para un préstamo anterior al módulo, su saldo inicial. Captura **Abono por periodo** o **Número de periodos**, no ambos. Para préstamos del módulo, elige **Dispersar a** y **Primer periodo de abono (viernes)**. **Concepto** es opcional (máximo 255 caracteres). Pulsa **Registrar préstamo**.
<!-- /step -->

<!-- step:human_resources.worker-loans.show fp:082a66f0e9 -->
#### Consultar movimientos de un préstamo

En el listado, abre **Movimientos**. Revisa entrega, abonos, reversas y saldo. Los abonos de nómina se registran al cerrar el Proyecto.
<!-- /step -->

<!-- step:human_resources.worker-loans.update fp:442e5e7471 -->
#### Cancelar un préstamo

Abre el préstamo y pulsa **Cancelar préstamo** si aún se permite cancelarlo: no debe tener abonos ni una dispersión autorizada. Indica el motivo obligatorio (máximo 500 caracteres) y confirma.
<!-- /step -->

<!-- step:human_resources.standing-deductions.index fp:96d1f576e4 -->
#### Consultar caja de ahorro y descuentos fijos

Abre **Recursos Humanos → Caja de ahorro**. Busca a la persona y revisa acumulado, aportación semanal y movimientos. La devolución de caja se refleja en nómina en el periodo que contiene la fecha anual configurada o al registrar la baja, según corresponda.
<!-- /step -->

<!-- step:human_resources.standing-deductions.store fp:8fc4c18bca -->
#### Cambiar descuentos fijos

En **Descuentos fijos y caja de ahorro** del perfil, abre **Editar…**. Captura los montos semanales de pensión, Infonavit y caja, con hasta dos decimales y sin negativos; usa cero si no aplica. Explica el cambio y pulsa **Guardar cambios**. Consulta el historial para revisar los valores anteriores.
<!-- /step -->

<!-- step:human_resources.standing-deductions.opening.store fp:81bf4681cb -->
#### Registrar saldo inicial de caja

En **Caja de ahorro**, abre la opción de saldo inicial de la persona. Captura un importe positivo con hasta dos decimales y un motivo obligatorio (máximo 500 caracteres). Guarda y revisa el movimiento.
<!-- /step -->

### Configuración y revisión de nómina

<!-- step:human_resources.payroll-settings.index fp:5b4e5e3a0a -->
#### Consultar la configuración de nómina

Abre **Recursos Humanos → Configuración de nómina**. Revisa los porcentajes de libranza, la hora límite de HE, las reglas del domingo y la fecha anual de devolución de caja.
<!-- /step -->

<!-- step:human_resources.payroll-settings.update fp:8e0ccafe76 -->
#### Cambiar las reglas de cálculo

Indica los porcentajes de **Libranza A (%)**, **Libranza B (%)** y **Libranza C (%)** entre 0 y 100; puedes dejarlos por definir. Captura **Hora límite de horas extra**, **Divisor del domingo** (mínimo 1), **Bono del domingo** (no negativo) y **Fecha anual de devolución de caja de ahorro**. Escribe **Motivo del cambio** (hasta 500 caracteres) y guarda. El cambio no modifica nóminas cerradas.
<!-- /step -->

<!-- step:human_resources.payroll-projects.index fp:b14c5e3fc7 -->
#### Consultar incidencias para la revisión semanal

Entra a **Recursos Humanos → Revisión de incidencias**. Selecciona **Periodo** y **Proyecto** y pulsa **Consultar**. Filtra por **Obra**, **Cuadrilla** o **Nombre**. Revisa las incidencias por día, HE capturadas y fuera de plazo e incentivo. Con **Revisor de Nómina** no ves importes.
<!-- /step -->

<!-- human:human_resources.payroll-projects.index -->
![Tabla de incidencias, horas extra e incentivo del periodo](img/human_resources/revision-incidencias.jpg)

1. **HE registradas**: las que se capturaron en campo. En el día aparecen bajo la incidencia (ver la lupa).
2. **HE aprobadas**: las puedes ajustar en esta columna.
3. **Incentivo**: confirma o cambia la letra. En cada día, **A** es Asistencia, **F** Falta y **LA** Libranza A.
<!-- /human -->

<!-- step:human_resources.payroll-projects.show fp:f86bc921f5 -->
#### Abrir el resumen de revisión

Pulsa **Ver resumen** junto al estatus del Proyecto seleccionado. Revisa los datos del periodo y Proyecto.
<!-- /step -->

<!-- step:human_resources.payroll-projects.index@saveOvertime fp:531690b873 -->
#### Ajustar las horas ordinarias aprobadas

En **Incidencias, horas extra e incentivo**, edita las HE ordinarias aprobadas. Puedes usar cero y hasta dos decimales; no excedas las horas ordinarias registradas. Las horas fuera de plazo no se cambian en esta celda.
<!-- /step -->

<!-- step:human_resources.payroll-projects.index@saveIncentive fp:dcfb864693 -->
#### Confirmar o cambiar una letra de incentivo

Revisa el incentivo propuesto de la persona. Si corresponde, cambia la selección en su fila; el cambio se guarda al elegir la letra.
<!-- /step -->

<!-- step:human_resources.payroll-projects.site-reviewed fp:65cf51becf -->
#### Marcar una Obra como revisada

En **Obras del Proyecto**, pulsa **Marcar como revisada** después de revisar sus filas. Si necesitas volver a revisarla, pulsa **Quitar revisión** mientras se permita editar.
<!-- /step -->

<!-- human:human_resources.payroll-projects.site-reviewed -->
![Obras del Proyecto durante la revisión](img/human_resources/revision-obras.jpg)

1. Una Obra ya revisada muestra quién la marcó.
2. Pulsa **Marcar como revisada** en cada Obra pendiente.
3. **Revisar Proyecto** se habilita cuando todas las Obras están marcadas; debajo se indica cuáles faltan.
<!-- /human -->

<!-- step:human_resources.payroll-projects.review fp:fb23bb53bd -->
#### Enviar el Proyecto revisado a RH jefe

Después del cierre de la ventana de HE, revisa las Obras con personal y márcalas. Pulsa **Revisar Proyecto**. Si el botón está deshabilitado, lee qué Obras faltan o qué condición impide la revisión.
<!-- /step -->

<!-- step:human_resources.payroll-projects.export fp:7af6546dd4 -->
#### Exportar la revisión de incidencias

Aplica los filtros y pulsa **Exportar CSV** en **Incidencias, horas extra e incentivo**. Con **Revisor de Nómina**, el archivo también omite importes.
<!-- /step -->

### Nómina de RH jefe

<!-- step:human_resources.payroll-projects.hr fp:8633f3a111 -->
#### Consultar montos y descuentos del Proyecto

Abre **Recursos Humanos → Nómina de RH jefe**. Elige **Periodo** y **Proyecto** y pulsa **Consultar**. Acota con **Obra**, **Cuadrilla** o **Buscar trabajador**. Revisa montos por día, HE, ajustes, reembolsos, descuentos, salario propuesto y final.
<!-- /step -->

<!-- human:human_resources.payroll-projects.hr -->
![Nómina de RH jefe de un Proyecto revisado](img/human_resources/nomina-rh.jpg)

1. **Cerrar Proyecto** congela los importes.
2. **Regresar al Revisor** devuelve el Proyecto a revisión de incidencias.
3. Celda editable de un día (ver la lupa): arriba la incidencia y el importe calculado, abajo la captura manual.
4. Celda editable de **Valor HE**.
<!-- /human -->

<!-- step:human_resources.payroll-projects.hr#columnas fp:8633f3a111 -->
#### Mostrar u ocultar columnas

Abre **Columnas visibles**. Marca o desmarca las columnas que quieres consultar; no modifica los datos.
<!-- /step -->

<!-- step:human_resources.payroll-projects.hr@saveCell fp:09e0125482 -->
#### Editar una celda de nómina

Edita una celda habilitada y sal de ella para guardar. Si quieres recuperar el cálculo automático, borra el valor manual. Cuando la diferencia entre salario final y propuesto supera $50, captura primero el motivo y luego el salario final; borrar el salario final borra también su motivo.
<!-- /step -->

<!-- step:human_resources.payroll-projects.hr@pasteBlock fp:343737bda1 -->
#### Pegar un bloque de valores

Copia un bloque de Excel y pégalo desde la primera celda editable correspondiente. Verifica que el orden de filas y columnas coincida con la pantalla. Revisa los cambios; el bloque genera una sola entrada en la bitácora.
<!-- /step -->

<!-- step:human_resources.payroll-projects.hr@saveIncidentChange fp:9992b44678 -->
#### Cambiar una incidencia después de la revisión

Pulsa el día de la persona para abrir **Cambiar incidencia**. Elige **Incidencia**, captura **Motivo obligatorio** (máximo 500 caracteres) y pulsa **Guardar incidencia**. Verifica el cambio en **Cambios después de la revisión**.
<!-- /step -->

<!-- step:human_resources.payroll-projects.close fp:5f79613ab0 -->
#### Cerrar un Proyecto

Revisa los montos y pulsa **Cerrar Proyecto**. Confirma. La nómina de ese Proyecto queda congelada y se registran los movimientos de préstamos y caja que correspondan.
<!-- /step -->

<!-- step:human_resources.payroll-projects.back-to-reviewer fp:310008cb29 -->
#### Regresar un Proyecto al Revisor

Pulsa **Regresar al Revisor**. Escribe **Motivo obligatorio** (máximo 500 caracteres) y confirma con **Regresar al Revisor**.
<!-- /step -->

<!-- step:human_resources.payroll-projects.reopen fp:3235c77fcb -->
#### Reabrir un Proyecto cerrado que no se ha autorizado

Pulsa **Reabrir Proyecto**. Escribe **Motivo obligatorio** (máximo 500 caracteres) y confirma con **Reabrir Proyecto**. Revisa la nómina recalculada antes de volver a cerrar.
<!-- /step -->

<!-- step:human_resources.payroll-periods.early-cutoff fp:adbcb489d3 -->
#### Programar o quitar un pago anticipado

Elige el periodo en **Nómina de RH jefe** y abre **Pago anticipado…**. En **Pagar hasta**, señala el último día que se incluirá. Debe pertenecer al periodo; si seleccionas una fecha, indica **Motivo** (máximo 500 caracteres). Para volver a la semana completa, borra la fecha o elige el jueves. Pulsa **Guardar corte**. Si el control está bloqueado, revisa la razón que muestra la pantalla.
<!-- /step -->

<!-- step:human_resources.payroll-periods.adjustments.store fp:5735632e35 -->
#### Registrar un ajuste manual

En **Nómina de RH jefe**, abre **Registrar ajuste**. Selecciona a la persona y el periodo de origen. Captura un importe positivo o negativo, distinto de cero y con hasta dos decimales. Indica concepto (máximo 255 caracteres) y motivo (máximo 500), y guarda. Comprueba el importe en **Ajustes** sin modificar la nómina de origen.
<!-- /step -->

<!-- step:human_resources.payroll-periods.mark-paid fp:35b4b91f2f -->
#### Marcar el periodo como pagado

En **Nómina de RH jefe**, selecciona un periodo **Autorizado por Dirección** y pulsa **Marcar como pagada** cuando el pago ya se haya realizado. Comprueba que el periodo quede **Pagado**. Este botón registra el estado; no envía el pago al banco.
<!-- /step -->

### Autorización y comprobantes

<!-- step:human_resources.payroll-periods.authorization fp:33b1c6d193 -->
#### Revisar la dispersión del periodo

Abre **Recursos Humanos → Autorización de dispersión**. Elige **Periodo** y pulsa **Consultar**. Revisa estatus, **Obras revisadas**, **Propuesto**, **Diferencia**, **Total** y el aviso de pago anticipado, si lo hay. Si un Proyecto no está listo, la pantalla muestra por qué no puedes autorizar.
<!-- /step -->

<!-- human:human_resources.payroll-periods.authorization -->
![Autorización de dispersión de un periodo cerrado](img/human_resources/autorizacion.jpg)

1. **Obras revisadas**: revisadas contra el total del Proyecto.
2. **Diferencia** entre lo propuesto y el total final.
3. **Devolver a RH jefe** si algo debe corregirse antes de autorizar.
<!-- /human -->

<!-- step:human_resources.payroll-projects.return-to-hr fp:75d37422f2 -->
#### Devolver un Proyecto a RH jefe

Si el Proyecto está cerrado y el periodo aún no está autorizado ni pagado, pulsa **Devolver a RH jefe**. Escribe **Comentario** (obligatorio, máximo 1,000 caracteres) y confirma con **Devolver Proyecto**. El periodo queda pendiente hasta que RH vuelva a cerrar el Proyecto.
<!-- /step -->

<!-- step:human_resources.payroll-periods.authorize fp:434a110b46 -->
#### Autorizar la dispersión

Verifica que estén cerrados los Proyectos y revisa el total y la distribución de pagos. Pulsa **Autorizar dispersión** y confirma. La dispersión queda congelada y se habilita su descarga.
<!-- /step -->

<!-- step:human_resources.payroll-periods.dispersion fp:bc769bcd49 -->
#### Descargar el Excel de dispersión

En el periodo autorizado o pagado, pulsa **Descargar Excel**. Revisa las cuentas y beneficiarios del archivo. Si hay pagos en efectivo, revisa también la hoja de efectivo.
<!-- /step -->

<!-- step:human_resources.payroll-periods.authorization-summary fp:b8f195f11c -->
#### Exportar el resumen de autorización

Pulsa **Resumen de autorización (CSV)** para obtener el resumen por Proyecto y el total del periodo seleccionado.
<!-- /step -->

<!-- step:human_resources.payroll-periods.fiscal-payroll fp:789bda8eea -->
#### Exportar la prenómina fiscal

En un periodo cerrado, autorizado o pagado, pulsa **Prenómina fiscal (CSV)** para obtener el desglose por persona.
<!-- /step -->

<!-- step:human_resources.workers.payroll-receipts.show fp:1511501572 -->
#### Abrir el recibo de nómina de una persona

En el perfil, busca el periodo autorizado en el historial de nómina y abre el recibo PDF. Solo aparece para quienes tienen acceso a los montos.
<!-- /step -->

### Reportes y bitácora

<!-- step:human_resources.payroll.people fp:f1b1590e22 -->
#### Consultar una nómina por persona

Abre **Recursos Humanos → Por persona**. Elige **Periodo** y combina **Persona**, **Proyecto**, **Obra** y **Cuadrilla**. Revisa días pagados, HE, incentivo, ajustes, reembolsos, devoluciones, descuentos y salario final. Abre el detalle de la persona para ver los días y valores por Proyecto.
<!-- /step -->

<!-- step:human_resources.payroll.people.export fp:7cff5a6a20 -->
#### Exportar nómina por persona

Aplica los filtros y pulsa **Exportar CSV**. El archivo conserva los filtros del reporte.
<!-- /step -->

<!-- step:human_resources.payroll.costs fp:a55fe7f095 -->
#### Consultar costos de mano de obra

Abre **Recursos Humanos → Costos**. Elige el rango de periodos, agrupa por Gerente, Proyecto u Obra y combina los filtros de esos tres niveles. Revisa costo propio, apoyos, HE, incentivo, ajustes, diferencia y total. El costo de mano de obra no incluye reembolsos.
<!-- /step -->

<!-- step:human_resources.payroll.costs@sortBy fp:10cc66bdeb -->
#### Ordenar el reporte de costos

Pulsa un encabezado ordenable para cambiar el orden. Púlsalo de nuevo para invertirlo.
<!-- /step -->

<!-- step:human_resources.payroll.costs.export fp:9145a7d46a -->
#### Exportar los costos

Elige el rango, los filtros y la agrupación. Pulsa **Exportar CSV**.
<!-- /step -->

<!-- step:human_resources.reports.staff-movements fp:f5ef6e7ade -->
#### Comparar altas y bajas

Abre **Recursos Humanos → Altas y bajas**. Elige **Desde** y **Hasta**. Filtra por **Tipo**, **Proyecto**, **Obra**, **Cuadrilla**, **Cargo** y **Motivo**. Usa **Filas por**, **Columnas por** y **Medida** para cambiar el resumen. Comprueba los totales en **Resumen de movimientos** y las filas en **Detalle de movimientos**. El reporte puede contar un alta en Obra todavía pendiente; activar un pre-registro no genera por sí solo otra alta.
<!-- /step -->

<!-- step:human_resources.reports.staff-movements@exportCsv fp:154481f58e -->
#### Exportar altas y bajas

Aplica los filtros y pulsa **Exportar CSV** en **Resumen de movimientos**. El archivo incluye el detalle y el **Estatus actual**.
<!-- /step -->

<!-- step:human_resources.payroll.integrity fp:1c67288b69 -->
#### Verificar la integridad de la nómina

Abre **Recursos Humanos → Integridad** y pulsa **Verificar ahora**. Revisa **Préstamos**, **Caja de ahorro**, **Nómina cerrada** y **Autorizaciones**. Si un bloque muestra **Con diferencias**, revisa los casos listados; la verificación no los corrige.

> ⏳ Pendiente: ¿Quién recibe las diferencias de cada bloque para su seguimiento?
<!-- /step -->

<!-- step:human_resources.audit-log fp:6f1827803e -->
#### Consultar qué cambió y quién lo hizo

Abre **Recursos Humanos → Bitácora de RH**. Usa **Tipo de registro**, **Usuario**, **Desde**, **Hasta** o **Texto**. Revisa la fecha, la persona usuaria, la acción y el detalle disponible. Los movimientos con montos o letras de incentivo solo se muestran a quien puede consultar esos datos.
<!-- /step -->

## Estados

<!-- gen:states -->
| Estado | Qué significa | Puede pasar a |
|---|---|---|
| **Pendiente** (captura) | Falta registrar una incidencia | Una incidencia capturada |
| **Salida en RH** | RH aún no resuelve el aviso de salida | Reasignación, baja, sin asignación o rechazo |
| **En revisión** | El Proyecto espera la revisión de incidencias | **Revisado: con RH jefe** |
| **Revisado: con RH jefe** | RH puede revisar y cerrar los montos del Proyecto | **Cerrado por RH** o **En revisión** |
| **Cerrado por RH** | Los importes del Proyecto están congelados | Puede reabrirse o devolverse antes de autorizar |
| **Cerrado, por autorizar** | El periodo espera autorización de la dispersión | **Autorizado por Dirección** |
| **Autorizado por Dirección** | La dispersión quedó congelada | **Pagado** |
<!-- /gen:states -->

## Mensajes y errores frecuentes

<!-- gen:messages -->
| Mensaje | Qué hacer |
|---|---|
| **Día sin liberar · Solo consulta.** | Comprueba la fecha. Si necesitas cambiar un dato, usa la opción de corrección o pide a RH una habilitación. |
| **Solicitud a RH por aprobar** | Espera la resolución de la solicitud de HE para esa persona y fecha. |
| **Rechazado: el día queda como Falta** | No vuelvas a capturar en bloque para sustituir la falta; usa la corrección si corresponde. |
| **Expediente incompleto** | Revisa qué documentos faltan en el expediente. |
| **Solo la nómina autorizada por Dirección se puede marcar como pagada.** | Comprueba el periodo y su estatus. |
<!-- /gen:messages -->

## Relación con otros módulos

<!-- gen:relations -->
- **Proyectos y Obras**: las Obras determinan qué personal puedes solicitar, consultar y capturar. Los Proyectos agrupan la revisión, el cierre y los costos.
- **Usuarios y avisos**: el acceso depende del rol y, para los equipos de Obra, de las Obras asignadas. Consulta la campana para dar seguimiento a resultados como las salidas de Obra.
<!-- /gen:relations -->
