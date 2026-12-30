# Trabajos pendientes de Strataz

Este archivo reúne las mejoras y correcciones acordadas para futuras sesiones. Agregar aquí los nuevos pendientes cuando el propietario del proyecto lo indique. Consultar también `README.md` y `AGENTS.md` antes de implementar cualquier cambio.

**Estado actual:** las casillas completadas indican funcionalidades implementadas y verificadas; las pendientes corresponden a trabajos futuros o validaciones adicionales.

## 1. Registro e inicio de sesión

- [x] Conectar las pantallas de registro e inicio de sesión existentes a Laravel Fortify.
- [x] Permitir el registro, inicio de sesión y cierre de sesión de usuarios.
- [x] Solicitar y validar una contraseña segura durante el registro, incluida su confirmación.
- [x] Implementar la verificación de correo electrónico.
- [x] Mostrar mensajes de validación y estados de envío coherentes con el diseño de Strataz.
- [x] Proteger las funcionalidades privadas mediante autenticación y verificar que cada usuario acceda únicamente a sus propios datos.
- [x] Integrar la navegación del usuario autenticado con el resumen y su cuenta.
- [x] Incorporar el acceso al Portafolio de apuestas desde la navegación del usuario autenticado.

## 2. Recuperación y restablecimiento de contraseña

- [x] Conectar la opción de recuperación de contraseña a Laravel Fortify.
- [x] Configurar el flujo de correo de Laravel mediante el transporte local de registro (`MAIL_MAILER=log`).
- [x] Generar y enviar al transporte configurado un enlace seguro de restablecimiento con caducidad de 60 minutos.
- [x] Crear o adaptar la pantalla accesible desde el enlace, donde el usuario pueda introducir y confirmar su nueva contraseña.
- [x] Aplicar las mismas reglas de seguridad de contraseña que en el registro.
- [x] Validar el token de recuperación, mostrar los errores correspondientes y permitir iniciar sesión con la nueva contraseña.
- [x] Probar el flujo de correo con el transporte de pruebas, los tokens válidos y vencidos, y el restablecimiento exitoso.
- [ ] Configurar las credenciales SMTP de un proveedor y comprobar la llegada efectiva de los correos de verificación y recuperación a una bandeja de entrada. El propietario decidió completar esta configuración posteriormente.

## 3. Portafolio de apuestas personal

### Objetivo

Ofrecer una pantalla privada llamada **Portafolio de apuestas** para que cada usuario pueda registrar sus propias apuestas y conocer su rendimiento económico real. El registro inicial será manual y utilizará pesos mexicanos (MXN).

### Calendario

- [x] Crear un calendario mensual basado en la zona horaria actual del usuario.
- [x] Permitir navegar entre los meses y visualizar una celda por día, con su fecha y balance neto.
- [x] Mostrar ganancias en verde, pérdidas en rojo y apuestas pendientes en un tono neutro (gris).
- [x] Permitir seleccionar cualquier día del año en curso para registrar nuevas apuestas y actualizar sus resultados cuando se resuelvan.
- [x] Conservar el historial de años anteriores y permitir consultarlo. La creación de nuevas apuestas se limitará al año en curso.
- [x] Permitir registrar varias apuestas en una misma fecha, consultar sus detalles y calcular el total del día automáticamente.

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

- [x] Manejar los estados **Pendiente**, **Ganada**, **Perdida**, **Anulada** y **Cobro anticipado**.
- [x] Registrar la fecha de liquidación cuando se conozca el resultado.
- [x] Calcular la ganancia neta como retorno total cobrado menos el importe apostado. El retorno total incluye la parte recuperada de la apuesta inicial.
- [x] Ejemplo de pérdida. Una apuesta de $50 MXN sin retorno produce un balance de −$50 MXN. Una apuesta anulada con devolución completa produce un balance de $0 MXN.
- [x] Identificar el dinero comprometido en apuestas pendientes por separado del rendimiento de las apuestas ya liquidadas.
- [x] Permitir consultar, corregir y organizar los registros personales sin duplicar importes.
- [x] Validar todos los importes en el backend y calcular los balances con precisión monetaria.

### Estadísticas y rendimiento

- [x] Total apostado y total recuperado.
- [x] Ganancia o pérdida neta acumulada.
- [x] Rentabilidad (ROI) de las apuestas liquidadas.
- [x] Porcentaje de aciertos y número de apuestas evaluadas.
- [x] Promedio apostado y promedio de retorno por apuesta.
- [x] Balance por día, mes y año.
- [x] Balance y rentabilidad por deporte.
- [x] Comparación de rendimiento entre apuestas individuales y parlays.
- [x] Mejor y peor mes en términos de balance neto.
- [x] Filtros por deporte, mes, año y tipo de apuesta.
- [x] Presupuesto mensual opcional, establecido por el propio usuario, con seguimiento del importe apostado respecto al límite.

Ejemplo de rentabilidad mensual. Si el usuario apuesta $1,000 MXN en apuestas liquidadas y recupera $1,300 MXN, obtiene una ganancia neta de $300 MXN y un ROI del 30 %. Las métricas deben indicar su periodo de referencia y mantener las apuestas pendientes identificadas.

Implementado en /portafolio para cuentas autenticadas y verificadas. Los balances se atribuyen a la fecha de apuesta, con importes enteros en centavos de MXN y ROI sobre el importe liquidado. El porcentaje de aciertos considera ganadas y perdidas; los cobros anticipados y anulaciones se contabilizan aparte. El presupuesto mensual incluye todo el importe apostado del mes, aunque se apliquen filtros deportivos.

### Ampliación futura: registrar apuestas desde los picks de Strataz

- [ ] Incorporar un botón **Agregar al portafolio** en cada pick individual y parlay recomendado por Strataz, tanto en la NFL como en la Premier League.
- [ ] Permitir que los usuarios autenticados y verificados accedan directamente al formulario de registro personal desde el pick seleccionado. Si todavía no han iniciado sesión, ofrecer el acceso a su cuenta.
- [ ] Precargar el deporte, tipo de apuesta, descripción del partido, mercado, selección y cuota decimal recomendada, permitiendo introducir la fecha, el importe en MXN y la cuota realmente apostada.
- [ ] Solicitar la confirmación antes de guardar la apuesta como pendiente en el portafolio personal, mostrarla en el calendario del día correspondiente e incluir su importe en el presupuesto y las estadísticas.
- [ ] Vincular la apuesta al pick o parlay original y a su versión correspondiente del análisis IA, conservando las referencias de NFL y Premier League por separado para futuras comparaciones de rendimiento.
- [ ] Reutilizar las validaciones del portafolio, proteger la titularidad de los registros y evitar duplicados ocasionados por reenvíos del formulario.
- [ ] Permitir consultar, editar y liquidar las apuestas registradas desde las recomendaciones con las mismas opciones disponibles en el portafolio personal.

## 4. Resumen: partidos de la semana anterior

- [x] Debajo de **Partidos del día**, agregar una sección llamada **Partidos de la semana anterior**.
- [x] Mostrar las cards de los partidos jugados desde el día actual hacia atrás durante una semana, usando la zona horaria del usuario para definir el rango de fechas.
- [x] Cargar los partidos y sus datos directamente desde la base de datos existente y conservar el diseño de las cards actuales.
- [x] No llamar a API-Sports, Gemini, Tavily ni a ninguna otra API para construir o mostrar esta sección.

## 5. Cierre de partidos y evaluación histórica de picks

- [x] Verificar que la petición de actualización del partido se haya ejecutado y registrar si terminó correctamente o con datos parciales/error.
- [x] Detectar cuándo un partido ya terminó o venció y moverlo de **Partidos del día** a **Partidos de la semana anterior** según su fecha y la zona horaria aplicable.
- [x] Antes de mostrarlo como partido anterior, solicitar una actualización final a API-Sports para recuperar el marcador, anotadores, estadísticas y demás información disponible del partido.
- [x] Guardar en la base de datos una copia histórica completa del partido con los datos finales obtenidos, de modo que la card de la semana anterior use ese registro sin volver a consultar APIs.
- [x] Resolver y guardar el resultado de cada pick individual recomendado para ese partido y del parlay recomendado, vinculándolos con la versión del análisis que se mostró al usuario.
- [x] Conservar los resultados de picks como historial inmutable o versionado para calcular estadísticas propias de aciertos, fallos, anulaciones y rendimiento de parlays.
- [x] Manejar respuestas incompletas o fallidas de la API sin marcar picks como evaluados hasta contar con información suficiente para liquidarlos.
- [x] Contabilizar en PICKS IA de ambos deportes los resultados de picks y parlays prepartido y retrospectivos durante el desarrollo, con sus recuentos de origen y estados, evitando duplicar recomendaciones idénticas de un partido.
- [x] Identificar visualmente los partidos archivados en ambos deportes mediante una etiqueta verde cuando se aciertan todas las recomendaciones, amarilla cuando se acierta alguna y roja cuando se pierden todas. Evaluar los picks y el parlay de la versión de análisis mostrada y esperar a su liquidación; los pushes y las anulaciones son resultados neutros.

## 6. Mantener limpia la URL del resumen

- [x] Evitar que la zona horaria aparezca como parámetro en la URL del resumen, por ejemplo `/?timezone=America%2FMexico_City`.
- [x] Mantener la URL pública limpia (`/`) y obtener la zona horaria del usuario de forma interna, sin perder el cálculo correcto de las fechas y los partidos mostrados.

## 7. Investigar viabilidad de Premier League

- [x] Investigar qué tan viable es agregar únicamente partidos de la Premier League en una nueva sección **Fútbol**, manteniendo NFL en su sección actual.
- [x] Revisar cobertura de API-Sports para calendario, resultados, estadísticas, alineaciones, lesiones, cuotas y datos históricos de Premier League, además de límites de cuota y costos aplicables.
- [x] Documentar la arquitectura y los cambios necesarios para separar el nuevo deporte y liga sin mezclar sus partidos, análisis o picks con NFL.
- [x] Presentar una estimación de cobertura, consumo de API, limitaciones y esfuerzo antes de implementar la sección.

La investigación y las pruebas con la cuenta actual se encuentran en [VIABILIDAD_PREMIER_LEAGUE.md](VIABILIDAD_PREMIER_LEAGUE.md). El propietario autorizó el piloto gratuito, con una ventana de ayer, hoy y mañana. Ya se incorporaron la sección Fútbol, el detalle, las reglas de picks de Premier League y su persistencia y sincronización independientes.

- [x] Validar el cierre real de partidos del 29 y 30 de diciembre de 2026. Los 10 encuentros registrados tienen estado FT, marcador oficial consistente con el archivo final, estadísticas y alineaciones de ambos equipos y eventos de gol compatibles con sus marcadores. Se verificaron 20 recomendaciones prepartido liquidadas y otras 20 retrospectivas liquidadas. Los 40 resultados coincidieron con el marcador y las reglas de liquidación.

## 8. Modelo estadístico de goles de Premier League

- [x] Revisar e implementar el modelo cuantitativo de goles propuesto para fútbol, considerando la distribución de Poisson, la localía y el rendimiento ofensivo y defensivo de ambos equipos.
- [x] Calibrar y validar las probabilidades de resultado 1X2, total de goles y ambos equipos marcan con suficiente historial de partidos de Premier League.
- [x] Evaluar su precisión con resultados reales antes de integrar sus estimaciones a las recomendaciones de IA, manteniendo las métricas independientes de NFL.

Se importaron 1,140 marcadores de las temporadas 2022/23, 2023/24 y 2024/25 con el plan gratuito. El ajuste cronológico de 2023/24 seleccionó un peso previo de 10 partidos y la temporada 2024/25 se reservó para la evaluación independiente de 380 encuentros. El Brier promedio fue 0.2157 frente a 0.2244 de una referencia Poisson basada únicamente en promedios de liga. Se acertó el 51.1 % de los resultados 1X2 al elegir el resultado más probable.

El modelo genera probabilidades de 1X2, total de 1.5, 2.5 y 3.5 goles y ambos equipos marcan. Las estimaciones quedan versionadas junto al análisis IA y la cuota observada. La muestra se actualiza con los partidos archivados de Premier League. Se mantiene la identificación de estimación experimental y el seguimiento del Brier de picks prepartido cuando existan al menos 20 selecciones con probabilidades Poisson y resultado definitivo. Los análisis publicados antes de incorporar el modelo conservan sus versiones originales.

## Seguimiento

Actualizar las casillas cuando los trabajos sean implementados y verificados. Añadir las nuevas ideas o incidencias en secciones independientes conforme se acuerden.
