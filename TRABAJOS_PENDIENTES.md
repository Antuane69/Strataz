# Trabajos pendientes de Strataz

Este archivo reúne las mejoras y correcciones acordadas para futuras sesiones. Agregar aquí los nuevos pendientes cuando el propietario del proyecto lo indique. Consultar también `README.md` y `AGENTS.md` antes de implementar cualquier cambio.

**Estado actual:** los siguientes trabajos están pendientes de autorización para su implementación. Primero se probará la integración de las APIs y la base de datos de la NFL.

## 1. Registro e inicio de sesión

- [ ] Conectar las pantallas de registro e inicio de sesión existentes a Laravel Fortify.
- [ ] Permitir el registro, inicio de sesión y cierre de sesión de usuarios.
- [ ] Solicitar y validar una contraseña segura durante el registro, incluida su confirmación.
- [ ] Implementar la verificación de correo electrónico.
- [ ] Mostrar mensajes de validación y estados de envío coherentes con el diseño de Strataz.
- [ ] Proteger las funcionalidades privadas mediante autenticación y verificar que cada usuario acceda únicamente a sus propios datos.
- [ ] Integrar la navegación del usuario autenticado con el resumen y su futuro Portafolio de apuestas.

## 2. Recuperación y restablecimiento de contraseña

- [ ] Conectar la opción de recuperación de contraseña a Laravel Fortify.
- [ ] Configurar el envío de correos electrónicos desde Laravel.
- [ ] Enviar al correo del usuario un enlace seguro de restablecimiento con caducidad.
- [ ] Crear o adaptar la pantalla accesible desde el enlace, donde el usuario pueda introducir y confirmar su nueva contraseña.
- [ ] Aplicar las mismas reglas de seguridad de contraseña que en el registro.
- [ ] Validar el token de recuperación, mostrar los errores correspondientes y permitir iniciar sesión con la nueva contraseña.
- [ ] Probar el flujo de correo, los tokens válidos y vencidos, y el restablecimiento exitoso.

## 3. Portafolio de apuestas personal

### Objetivo

Ofrecer una pantalla privada llamada **Portafolio de apuestas** para que cada usuario pueda registrar sus propias apuestas y conocer su rendimiento económico real. El registro inicial será manual y utilizará pesos mexicanos (MXN).

### Calendario

- [ ] Crear un calendario mensual basado en la zona horaria actual del usuario.
- [ ] Permitir navegar entre los meses y visualizar una celda por día, con su fecha y balance neto.
- [ ] Mostrar ganancias en verde, pérdidas en rojo y apuestas pendientes en un tono neutro (gris).
- [ ] Permitir seleccionar cualquier día del año en curso para registrar nuevas apuestas y actualizar sus resultados cuando se resuelvan.
- [ ] Conservar el historial de años anteriores y permitir consultarlo. La creación de nuevas apuestas se limitará al año en curso.
- [ ] Permitir registrar varias apuestas en una misma fecha, consultar sus detalles y calcular el total del día automáticamente.

### Registro de apuestas

Cada apuesta deberá contemplar, como mínimo, los siguientes datos.

| Campo | Ejemplo |
| --- | --- |
| Fecha de apuesta | Día seleccionado en el calendario |
| Deporte | Fútbol americano |
| Tipo de apuesta | Individual o parlay |
| Descripción | Partido o mercado seleccionado |
| Cantidad apostada | $50 MXN |
| Cuota decimal (opcional) | 6.00 |
| Retorno total cobrado | $300 MXN |
| Estado | Ganada |
| Ganancia neta calculada | +$250 MXN |

- [ ] Manejar los estados **Pendiente**, **Ganada**, **Perdida**, **Anulada** y **Cobro anticipado**.
- [ ] Registrar la fecha de liquidación cuando se conozca el resultado.
- [ ] Calcular la ganancia neta como retorno total cobrado menos el importe apostado. El retorno total incluye la parte recuperada de la apuesta inicial.
- [ ] Ejemplo de pérdida. Una apuesta de $50 MXN sin retorno produce un balance de −$50 MXN. Una apuesta anulada con devolución completa produce un balance de $0 MXN.
- [ ] Identificar el dinero comprometido en apuestas pendientes por separado del rendimiento de las apuestas ya liquidadas.
- [ ] Permitir consultar, corregir y organizar los registros personales sin duplicar importes.
- [ ] Validar todos los importes en el backend y calcular los balances con precisión monetaria.

### Estadísticas y rendimiento

- [ ] Total apostado y total recuperado.
- [ ] Ganancia o pérdida neta acumulada.
- [ ] Rentabilidad (ROI) de las apuestas liquidadas.
- [ ] Porcentaje de aciertos y número de apuestas evaluadas.
- [ ] Promedio apostado y promedio de retorno por apuesta.
- [ ] Balance por día, mes y año.
- [ ] Balance y rentabilidad por deporte.
- [ ] Comparación de rendimiento entre apuestas individuales y parlays.
- [ ] Mejor y peor mes en términos de balance neto.
- [ ] Filtros por deporte, mes, año y tipo de apuesta.
- [ ] Presupuesto mensual opcional, establecido por el propio usuario, con seguimiento del importe apostado respecto al límite.

Ejemplo de rentabilidad mensual. Si el usuario apuesta $1,000 MXN en apuestas liquidadas y recupera $1,300 MXN, obtiene una ganancia neta de $300 MXN y un ROI del 30 %. Las métricas deben indicar su periodo de referencia y mantener las apuestas pendientes identificadas.

### Ampliación futura

- [ ] Permitir registrar una apuesta personal directamente desde un pick individual o parlay recomendado por Strataz, conservando la opción de introducir manualmente la cuota y cantidad realmente apostadas.
- [ ] Vincular esa apuesta a la versión correspondiente del análisis IA para comparar, con el tiempo, las recomendaciones de Strataz y los resultados personales del usuario.

## 4. Resumen: partidos de la semana anterior

- [ ] Debajo de **Partidos del día**, agregar una sección llamada **Partidos de la semana anterior**.
- [ ] Mostrar las cards de los partidos jugados desde el día actual hacia atrás durante una semana, usando la zona horaria del usuario para definir el rango de fechas.
- [ ] Cargar los partidos y sus datos directamente desde la base de datos existente y conservar el diseño de las cards actuales.
- [ ] No llamar a API-Sports, Gemini, Tavily ni a ninguna otra API para construir o mostrar esta sección.

## 5. Cierre de partidos y evaluación histórica de picks

- [ ] Verificar que la petición de actualización del partido se haya ejecutado y registrar si terminó correctamente o con datos parciales/error.
- [ ] Detectar cuándo un partido ya terminó o venció y moverlo de **Partidos del día** a **Partidos de la semana anterior** según su fecha y la zona horaria aplicable.
- [ ] Antes de mostrarlo como partido anterior, solicitar una actualización final a API-Sports para recuperar el marcador, anotadores, estadísticas y demás información disponible del partido.
- [ ] Guardar en la base de datos una copia histórica completa del partido con los datos finales obtenidos, de modo que la card de la semana anterior use ese registro sin volver a consultar APIs.
- [ ] Resolver y guardar el resultado de cada pick individual recomendado para ese partido y del parlay recomendado, vinculándolos con la versión del análisis que se mostró al usuario.
- [ ] Conservar los resultados de picks como historial inmutable o versionado para calcular estadísticas propias de aciertos, fallos, anulaciones y rendimiento de parlays.
- [ ] Manejar respuestas incompletas o fallidas de la API sin marcar picks como evaluados hasta contar con información suficiente para liquidarlos.

## 6. Mantener limpia la URL del resumen

- [ ] Evitar que la zona horaria aparezca como parámetro en la URL del resumen, por ejemplo `/?timezone=America%2FMexico_City`.
- [ ] Mantener la URL pública limpia (`/`) y obtener la zona horaria del usuario de forma interna, sin perder el cálculo correcto de las fechas y los partidos mostrados.

## 7. Investigar viabilidad de Premier League

- [ ] Investigar qué tan viable es agregar únicamente partidos de la Premier League en una nueva sección **Fútbol**, manteniendo NFL en su sección actual.
- [ ] Revisar cobertura de API-Sports para calendario, resultados, estadísticas, alineaciones, lesiones, cuotas y datos históricos de Premier League, además de límites de cuota y costos aplicables.
- [ ] Documentar la arquitectura y los cambios necesarios para separar el nuevo deporte y liga sin mezclar sus partidos, análisis o picks con NFL.
- [ ] Presentar una estimación de cobertura, consumo de API, limitaciones y esfuerzo antes de implementar la sección.

## Seguimiento

Actualizar las casillas cuando los trabajos sean implementados y verificados. Añadir las nuevas ideas o incidencias en secciones independientes conforme se acuerden.
