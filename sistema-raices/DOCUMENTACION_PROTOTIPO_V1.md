# Prototipo del sistema Raíces — versión 1

**Corte de documentación:** 25 de noviembre de 2026  
**Estado:** prototipo funcional en validación; no representa una puesta en producción.

## 1. Propósito

El prototipo centraliza la atención comercial y la preparación de eventos del Centro de Convenciones Raíces. Su primera versión prioriza cotizaciones, fechas y reservas, seguimiento de clientes y coordinación con proveedores y personal, de acuerdo con las entrevistas y requerimientos confirmados.

## 2. Tecnologías y entorno local

- Laravel 13 y PHP 8.5.
- Panel administrativo con Filament.
- MySQL 8.4.13, base local `raices_v1`.
- El panel se ejecuta localmente en `/admin`.
- Para liberar retenciones vencidas durante la demostración, mantener `php artisan schedule:work` en una segunda terminal, además de `php artisan serve`. Sin ese proceso, el comando programado no corre automáticamente.

## 3. Componentes de la primera versión

### Comercial

- **Clientes:** datos de contacto, distrito, DNI y dirección cifrados, tipo de cliente y observaciones.
- **Consultas:** canal de entrada, tipo y fecha del evento, presupuesto de referencia y estado.
- **Cotizaciones:** evento, asistentes, paquete y estado comercial.
- **Versiones y conceptos:** copia los conceptos de la versión anterior; registra motivo, precios internos y ajustes autorizados con responsable.
- **Seguimiento comercial:** historial de interacciones, resultado, observaciones y próxima acción.
- **Impresión:** versión para cliente sin precios unitarios por concepto y versión interna para gerencia. Se imprime o se guarda como PDF desde el navegador; el archivo PDF no se genera ni almacena automáticamente en el servidor.

### Reservas y operación

- **Agenda y calendario:** una reserva activa por fecha; el calendario identifica el estado por color y ofrece vistas mensual, semanal y de lista.
- **Reservas:** conversión de cotización aceptada o registro directo; una retención inicial de 15 días puede ajustarse al crearla.
- **Coordinación por evento:** pedidos a proveedores, personal asignado y tareas se registran dentro de la edición de cada reserva. Proveedores y Personal tienen listas propias para mantener sus datos base.
- **Contratos, pagos, cuotas y devoluciones:** registro asociado al evento. En eventos vinculados a una cotización, la fecha se confirma al completar el adelanto acordado; los pagos parciales se acumulan. En reservas directas, el adelanto registrado confirma la fecha. Cancelar un evento con pagos crea una solicitud de devolución; no la aprueba ni la paga automáticamente.

### Catálogo y configuración

- Servicios, paquetes y tarifas.
- Tipos de evento.
- Cuatro configuraciones del local cargadas a partir de los requerimientos.

### Usuarios y acceso

- El panel requiere autenticación.
- Cada cuenta tiene cargo **Propietario** o **Gerente**, y puede habilitarse o deshabilitarse.
- Una cuenta inactiva no puede entrar al panel; el usuario actual no puede desactivarse a sí mismo desde su formulario.
- La matriz validada asigna a ambos cargos las mismas acciones. Por ello, el prototipo registra el cargo, pero no inventa permisos distintos entre Propietario y Gerente. Si los responsables desean restricciones diferentes, deben definirlas antes de ampliar el control por rol.

## 4. Reglas de negocio aplicadas

- El desglose de adultos y niños se solicita solo para Baby Shower, Fiesta Infantil, Graduación colegio inicial/primaria y Reunión familiar. En esos casos el total se calcula con las cantidades ingresadas; no se presume una proporción 70/30.
- En los demás eventos se ingresa el total de personas.
- El adelanto acordado para esta versión es seleccionable entre 10–30 % del total de la cotización. La reserva vinculada a una cotización se confirma cuando los pagos registrados como adelanto alcanzan ese importe acordado.
- La fecha retenida se libera al vencer el plazo si no se registra el adelanto. El plazo predeterminado es 15 días y puede modificarse al crear la reserva.
- La base de datos evita dos reservas activas en la misma fecha. Canceladas, realizadas y liberadas no bloquean la fecha.
- La promoción de lunes a jueves es opcional, seleccionable entre 20–30 %, y se calcula sobre el total previo de la cotización para eventos cuya fecha sea de lunes a jueves. No se aplican promociones automáticamente.
- Los precios por temporada y los descuentos por cantidad o residencia siguen pendientes de reglas aprobadas; no se automatizan en esta versión.

## 5. Datos cargados al corte

La base local tiene 44 tablas. Se cargaron 69 cotizaciones HTML históricas distintas con 69 versiones y 1,651 conceptos; los PDF históricos no se importaron. También hay 54 clientes, 63 consultas, 97 servicios, 3 paquetes, 13 tipos de evento, 105 tarifas y 4 configuraciones del local.

En la instantánea consultada no había reservas, pagos, contratos, devoluciones, proveedores, personal, asignaciones ni tareas. Por eso, la existencia de esas pantallas no equivale a que ya se hayan usado con eventos reales.

## 6. Validación realizada

Se recorrieron las reglas de negocio con registros temporales dentro de una transacción que se revirtió. Pasaron estas comprobaciones:

1. Cotización general y cálculo de cantidades de menú.
2. Cotización con adultos y niños y cantidades de menú correspondientes.
3. Nueva versión que conserva conceptos y guarda el ajuste y su responsable.
4. Impresiones interna y para cliente; la vista cliente no muestra el precio unitario por concepto.
5. Conversión a reserva con contrato.
6. Rechazo de una segunda reserva activa para la misma fecha.
7. Registro de adelanto y cambio de estado a reservada.
8. Seguimiento con próxima acción.
9. Asignación de proveedor y personal, y creación de tarea en un evento.
10. Cancelación y creación de solicitud de devolución.
11. Liberación de una retención vencida.

Los cuatro CSV de reportes también se consultaron: cotizaciones produjo 69 filas; reservas, eventos y adelantos produjeron cero filas, acorde con la base local vacía para esas tablas. Los archivos usan UTF-8 y separador punto y coma, compatible con hojas de cálculo configuradas en español.

La suite automatizada tiene 23 pruebas y 68 aserciones aprobadas. Incluye comprobaciones repetibles del adelanto parcial, el cálculo y elegibilidad de la promoción entre semana, la restricción de reservas duplicadas, cancelación y devolución, seguimiento con próxima acción, liberación de retenciones, permisos de acceso al panel y las cuatro descargas CSV con filas de prueba. Además, se probó en MySQL que un adelanto parcial mantiene la fecha pendiente y que la suma acordada la reserva; la transacción se revirtió y el número de reservas quedó en cero antes y después. Esto no sustituye la aceptación de los usuarios en la computadora de demostración.

## 7. Pendiente para cerrar la primera versión

- Confirmar visualmente el calendario en el navegador y revisar sus colores en la pantalla real.
- Descargar los cuatro reportes desde el panel y validar que abran correctamente en la computadora de la gerente.
- Hacer una aceptación manual con Propietario y Gerente usando cuentas separadas, incluida una cuenta deshabilitada.
- Revisar los flujos con registros de demostración visibles para las usuarias y retirarlos al terminar la aceptación.
- Iniciar `php artisan schedule:work` en la computadora de demostración y comprobar que libera una retención vencida.
- Definir las temporadas, la variación de precio por cantidad de asistentes y los posibles descuentos por residencia; no hay rangos ni porcentajes aprobados para estas reglas.
- Definir destino y retención de copias de seguridad; todavía no hay respaldo automatizado configurado.
- Acordar el umbral de respuesta de búsquedas y cotizaciones, que el requerimiento RNF04 deja pendiente.
- Aceptar el panel desde celular y realizar la evaluación de facilidad de uso con Propietario y Gerente.

## 8. Funciones expresamente posteriores

Inventario de bienes e insumos, turnos, control horario, pagos y adelantos al personal quedan fuera de esta primera versión. El personal solo se asigna a eventos. Las reglas automáticas de temporada y otros descuentos también quedan pendientes de definición.
