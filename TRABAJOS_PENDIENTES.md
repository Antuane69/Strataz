# Trabajos pendientes de PixelStats

Este archivo reúne las mejoras y correcciones acordadas para futuras sesiones. Agregar aquí los nuevos pendientes cuando el propietario del proyecto lo indique. Consultar también `README.md` y `AGENTS.md` antes de implementar cualquier cambio.

**Estado actual:** las casillas completadas indican funcionalidades implementadas y verificadas; las pendientes corresponden a trabajos futuros o validaciones adicionales.

## 0. Cambio de nombre del proyecto a PixelStats

- [x] Cambiar la marca visible y el nombre canónico del proyecto a **PixelStats** en títulos, metadatos, navegación, autenticación, portafolio y análisis; mantener los alias **Strataz** que requieren las instalaciones existentes.
- [x] Actualizar los logotipos, el favicon, los iconos de la aplicación y las pantallas de autenticación con la nueva identidad visual.
- [x] Centralizar la paleta en `resources/css/theme.css`, con `#45006E` como color principal, colores complementarios y tokens compartidos por Tailwind, CSS y Ant Design.
- [x] Actualizar configuración, variables de entorno, comandos Artisan, tareas programadas, colas y documentación; conservar compatibilidad con nombres, datos y trabajos existentes.
- [x] Verificar las cuentas y los flujos principales con pruebas, y validar lint, TypeScript y la compilación del frontend.

## 1. Registro e inicio de sesión

- [x] Conectar las pantallas de registro e inicio de sesión existentes a Laravel Fortify.
- [x] Permitir el registro, inicio de sesión y cierre de sesión de usuarios.
- [x] Solicitar y validar una contraseña segura durante el registro, incluida su confirmación.
- [x] Implementar la verificación de correo electrónico.
- [x] Mostrar mensajes de validación y estados de envío coherentes con el diseño de PixelStats.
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

### Registro de apuestas desde los picks de PixelStats

- [x] Incorporar un botón **Agregar al portafolio** en cada pick individual y parlay recomendado por PixelStats, tanto en la NFL como en la Premier League.
- [x] Permitir que los usuarios autenticados y verificados accedan directamente al formulario de registro personal desde el pick seleccionado. Si todavía no han iniciado sesión, ofrecer el acceso a su cuenta.
- [x] Precargar el deporte, tipo de apuesta, descripción del partido, mercado, selección y cuota decimal recomendada, permitiendo introducir la fecha, el importe en MXN y la cuota realmente apostada.
- [x] Solicitar la confirmación antes de guardar la apuesta como pendiente en el portafolio personal, mostrarla en el calendario del día correspondiente e incluir su importe en el presupuesto y las estadísticas.
- [x] Vincular la apuesta al pick o parlay original y a su versión correspondiente del análisis IA, conservando las referencias de NFL y Premier League por separado para futuras comparaciones de rendimiento.
- [x] Reutilizar las validaciones del portafolio, proteger la titularidad de los registros y evitar duplicados ocasionados por reenvíos del formulario.
- [x] Permitir consultar, editar y liquidar las apuestas registradas desde las recomendaciones con las mismas opciones disponibles en el portafolio personal.

La apuesta conserva los identificadores y una copia de la recomendación original, incluida su selección y versión de análisis. En el formulario se confirma la fecha, el importe y la cuota efectivamente apostados; si el parlay carece de cuota conjunta observada, el campo queda vacío.

### Liquidación automática de apuestas vinculadas

- [x] Liquidar automáticamente las apuestas personales pendientes al confirmarse los resultados del pick o parlay original de NFL o Premier League.
- [x] Calcular el retorno con el importe y la cuota real del usuario, usando centavos y redondeo monetario. Registrar cero para pérdidas y devolver el importe original en push o anulación.
- [x] Mantener pendientes las apuestas con resultado insuficiente o sin cuota real cuando el pick haya ganado. Reintentar automáticamente al proporcionar la cuota o cuando se confirme el resultado.
- [x] Registrar la fecha de liquidación en la zona horaria de la apuesta, identificar las liquidaciones automáticas y conservar las correcciones manuales o cobros anticipados.
- [x] Comprobar periódicamente las apuestas pendientes vinculadas a resultados ya confirmados, incluyendo apuestas registradas después del cierre, con una operación idempotente y sin consumir cuotas de los proveedores.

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
- [x] Colocar la etiqueta de resultados en la esquina superior derecha de la tarjeta con los textos Todos acertados, Parcial acertado y Sin aciertos.
- [x] Permitir que el parlay se construya de forma independiente a los picks individuales, considerando el valor potencial del conjunto y la compatibilidad de las selecciones.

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
- [x] Incorporar cuotas y liquidación de tiros de esquina, tiros totales y a puerta, tanto del encuentro como por equipo, además de tiros, tiros a puerta y goles de jugadores específicos cuando estén disponibles en API-Football. Utilizar estadísticas oficiales archivadas e identificar como sin liquidar las selecciones cuya evidencia sea insuficiente.

## 8. Modelo estadístico de goles de Premier League

- [x] Revisar e implementar el modelo cuantitativo de goles propuesto para fútbol, considerando la distribución de Poisson, la localía y el rendimiento ofensivo y defensivo de ambos equipos.
- [x] Calibrar y validar las probabilidades de resultado 1X2, total de goles y ambos equipos marcan con suficiente historial de partidos de Premier League.
- [x] Evaluar su precisión con resultados reales antes de integrar sus estimaciones a las recomendaciones de IA, manteniendo las métricas independientes de NFL.

Se importaron 1,140 marcadores de las temporadas 2022/23, 2023/24 y 2024/25 con el plan gratuito. El ajuste cronológico de 2023/24 seleccionó un peso previo de 10 partidos y la temporada 2024/25 se reservó para la evaluación independiente de 380 encuentros. El Brier promedio fue 0.2157 frente a 0.2244 de una referencia Poisson basada únicamente en promedios de liga. Se acertó el 51.1 % de los resultados 1X2 al elegir el resultado más probable.

El modelo genera probabilidades de 1X2, total de 1.5, 2.5 y 3.5 goles y ambos equipos marcan. Las estimaciones quedan versionadas junto al análisis IA y la cuota observada. La muestra se actualiza con los partidos archivados de Premier League. Se mantiene la identificación de estimación experimental y el seguimiento del Brier de picks prepartido cuando existan al menos 20 selecciones con probabilidades Poisson y resultado definitivo. Los análisis publicados antes de incorporar el modelo conservan sus versiones originales.

## 9. Clima y mercados de jugadores de NFL

- [x] Incorporar pronóstico horario de temperatura, condiciones, precipitación, viento y ráfagas mediante Open-Meteo, con sede y hora UTC del encuentro. Identificar cobertura abierta, fija, retráctil o con laterales abiertos y utilizar estos datos en el análisis IA.
- [x] Normalizar las cuotas identificables de touchdowns anotados, acarreos, yardas terrestres, yardas terrestres y de recepción, recepciones y yardas de recepción. Incluirlas como candidatas para picks individuales y parlays. Liquidar los mercados de jugadores con estadísticas y eventos definitivos de API-Sports, incluido el portafolio vinculado.
- [ ] Revisar cobertura de cuotas del proveedor para yardas terrestres, yardas de recepción, yardas combinadas y recepciones. En el partido Cincinnati Bengals–Baltimore Ravens del 31 de diciembre de 2026, API-Sports devolvió cuotas de touchdowns y acarreos, pero las consultas específicas de yardas (236, 266, 271 y 328) no devolvieron resultados. Tampoco existe un mercado explícito de recepciones en el catálogo actual. Se detectaron cuotas de jugadores bajo la etiqueta incorrecta «Home team will score in both halves»; confirmar su significado con el proveedor antes de incorporarlas.

## 10. Centro de picks recomendados (En pausa)

**Estado: en pausa.** Este punto queda excluido de los trabajos pendientes activos. Se conserva para reconsiderarlo en el futuro cuando el propietario del proyecto decida retomarlo.

**Propuesta original (prioridad alta).** Crear una pantalla única para consultar las recomendaciones sin abrir el detalle de cada partido.

- [ ] Mostrar los picks individuales y parlays disponibles de NFL y Premier League, organizados por encuentro y fecha.
- [ ] Incorporar filtros por deporte, mercado, cuota y probabilidad estimada cuando exista un modelo cuantitativo validado.
- [ ] Mostrar indicadores de calidad de la evidencia, fuentes y fecha de actualización de cada recomendación.
- [ ] Permitir abrir el análisis completo y agregar directamente una recomendación al portafolio personal.

## 11. Modelo estadístico avanzado de NFL

**Prioridad alta.** Mejorar el modelo inicial de puntos mediante datos históricos y estadísticas específicas del fútbol americano.

- [x] Incorporar eficiencia ofensiva y defensiva, rendimiento como local y visitante, fortaleza de los rivales y descanso.
- [x] Considerar el clima, el viento y la cobertura del estadio en el modelo de puntos. Utilizar los reportes de lesiones para el contexto IA y la disponibilidad de jugadores en las estimaciones individuales.
- [x] Desarrollar proyecciones de puntos, yardas terrestres, yardas aéreas y touchdowns, además de probabilidades para los mercados compatibles.
- [x] Ajustar, calibrar y validar el modelo con temporadas históricas y una muestra cronológica independiente. Comparar los resultados con el modelo inicial e integrar ambas referencias al análisis IA.
- [ ] Continuar la evaluación prospectiva y estudiar un ajuste cuantitativo de puntos por lesiones con reportes históricos prepartido verificables. Revisar la calibración de moneyline, que mostró mayor error que el modelo inicial en las dos pruebas independientes.

Implementado el modelo `nfl-ridge-v2` con regresión regularizada, Elo, EPA por jugada, localía, descanso y exposición a frío/viento. Se importaron de nflverse ([CC BY 4.0](https://creativecommons.org/licenses/by/4.0/)) 1,379 partidos con estadísticas completas y 30,448 registros individuales de las temporadas 2022 a 2026. Se programó la actualización diaria de la temporada activa. Los registros de entrenamiento se mantienen separados de los partidos, recomendaciones y apuestas de la aplicación.

El ajuste de regularización y calibración se realizó en 2023. En la muestra comparable de 203 partidos de 2024, el Brier promedio del modelo avanzado fue 0.1626 frente a 0.1733 del modelo inicial; el acierto de ganador fue 71.4 % frente a 66.0 %. En los 203 partidos comparables de 2025, el Brier fue 0.1663 frente a 0.1627 y el acierto de ganador fue 60.6 % frente a 68.0 %. El modelo avanzado redujo el error del total de puntos en ambas temporadas. Se mantienen ambas estimaciones como evidencia y se identifica el modelo como experimental. En los backtests, el clima observado es una aproximación al pronóstico prepartido.

También se implementó `nfl-player-empirical-v1`, con hasta 12 encuentros previos del jugador en su equipo y calibración de probabilidades por mercado. En la prueba de 2024 el mercado de 1+ touchdown registró un Brier de 0.1966 sobre 2,581 observaciones de referencia. Las proyecciones individuales están condicionadas a la participación y las cuotas deben provenir del proveedor deportivo. La falta de cuotas identificables de los mercados señalados en el punto 9 sigue pendiente.

## 12. Estadísticas globales de rendimiento de PixelStats

**Prioridad alta.** Crear una sección dedicada a medir y explorar la efectividad de las recomendaciones de la plataforma.

- [x] Mostrar el porcentaje de aciertos, fallos, pushes, anulaciones, rentabilidad histórica simulada y número de picks evaluados por deporte y mercado.
- [x] Comparar el rendimiento de picks individuales y parlays.
- [x] Permitir consultar conjuntamente o por separado los pronósticos prepartido y retrospectivos, identificando el origen de cada recomendación.
- [x] Mostrar la evolución del rendimiento y la calibración de los modelos estadísticos mediante gráficas y filtros temporales.
- [x] Mantener separados los datos y métricas de NFL y Premier League e identificar el tamaño de la muestra.

**Implementación completada.** La página Estadísticas utiliza el historial real de recomendaciones y resultados de la plataforma. Incluye filtros por liga, origen, tipo, mercado, fechas y agrupación temporal, tablas de rendimiento y un registro paginado. El retorno simulado utiliza únicamente cuotas publicadas de recomendaciones liquidadas. La calibración se presenta por versión del modelo y muestra el Brier a partir de 20 picks prepartido individuales comparables. Los pronósticos retrospectivos cuentan en las métricas de efectividad y se identifican como tales.

## 13. Historial y comparación de cuotas

**Prioridad alta.** Registrar la evolución de las cuotas de cada selección desde su publicación hasta el inicio del encuentro.

- [x] Guardar las cuotas, líneas, casas de apuestas y horarios de observación, conservando el historial sin sobrescribir los registros anteriores.
- [x] Mostrar gráficas de movimientos de cuotas y comparar las ofertas de distintas casas cuando los proveedores las entreguen, en la pestaña Cuotas de NFL y Premier League.
- [x] Calcular el Closing Line Value (CLV) de los picks individuales publicados y las apuestas personales individuales vinculadas, con la misma selección, línea y casa cuando exista una referencia de cierre comparable.
- [x] Mostrar la variación prepartido y evaluar la calidad histórica con el CLV promedio, número de comparaciones disponibles y cantidad de CLV positivos en los resúmenes y el portafolio.

**Implementación completada.** Se recuperaron las observaciones de los partidos guardados y las cuotas históricas disponibles de API-Sports. La captura programada respeta las cuotas del proveedor y busca una referencia en los últimos 30 minutos antes del inicio. Los picks muestran un aviso cuando su cuota varía al menos 5%. El cierre observado depende de la frecuencia con la que el proveedor actualiza precios. Los pronósticos retrospectivos y las combinaciones sin cuota conjunta comparable quedan fuera del CLV. El historial y la muestra de CLV seguirán creciendo durante las próximas jornadas.

## 14. Constructor inteligente de parlays

**Prioridad alta.** Permitir que el usuario construya sus propias combinaciones con los mercados disponibles.

- [x] Crear un selector de piernas que permita buscar y agregar picks de los mercados disponibles de NFL y Premier League, con un máximo de ocho selecciones por apuesta personalizada.
- [x] Analizar la compatibilidad, redundancia, correlación y riesgos de las selecciones elegidas mediante reglas verificables y explicaciones locales.
- [x] Estimar la probabilidad conjunta cuando existe evidencia suficiente: escenarios Poisson de goles para Premier League, errores históricos pareados del modelo de puntos para mercados de marcador de NFL y una aproximación de independencia entre encuentros distintos con datos suficientes. Identificar explícitamente combinaciones sin modelo conjunto disponible.
- [x] Permitir introducir la cuota conjunta real, comparar probabilidad y retorno teórico e integrar cada apuesta personalizada y el seguimiento de sus piernas con el portafolio. Liquidar automáticamente los resultados determinables y solicitar la liquidación real de la casa cuando existan devoluciones parciales.

**Implementación completada.** El constructor consulta las cuotas y análisis guardados, reutiliza los modelos existentes y calcula las evaluaciones localmente, sin llamadas adicionales a proveedores ni consumo de tokens. Las cuotas antiguas se identifican y el usuario puede registrar la cuota real. Las probabilidades de jugadores se condicionan a su participación; la estimación conjunta de mercados correlacionados sin suficiente evidencia queda expresamente pendiente de ampliar con futuras validaciones estadísticas.

## 15. Análisis posterior al partido

**Prioridad media.** Generar una evaluación del encuentro una vez confirmados y archivados sus resultados finales.

- [x] Comparar los pronósticos prepartido con el marcador, las estadísticas y los resultados de los picks y parlays, incluyendo el resultado y dato observado de cada pierna.
- [x] Identificar coincidencias y diferencias verificables mediante las selecciones, las proyecciones originales y las estadísticas oficiales del encuentro. Mostrar los factores de contexto citados en el pronóstico como referencia.
- [x] Registrar los resultados, valores reales, proyecciones, errores y probabilidades disponibles como observaciones para futuras evaluaciones de modelos. Distinguir pronósticos prepartido de reconstrucciones retrospectivas.
- [x] Mostrar la evaluación posterior en la pestaña Análisis posterior del detalle de NFL y Premier League, conservando el análisis prepartido original.

**Implementación completada.** La evaluación se genera automáticamente al archivar y liquidar el partido y se actualiza al revisar resultados o recuperar pronósticos. Se procesa localmente con el archivo definitivo, sin llamadas adicionales a APIs. Se generaron las evaluaciones de los 12 encuentros archivados disponibles. La calibración acumulará su muestra a medida que se publiquen y evalúen nuevos pronósticos prepartido.

## 16. Administración de bankroll

**Prioridad media.** Ampliar el portafolio personal con herramientas de seguimiento del capital.

- [ ] Permitir establecer un saldo inicial y registrar depósitos y retiros.
- [ ] Calcular el capital disponible, la exposición en apuestas pendientes y el saldo acumulado después de cada liquidación.
- [ ] Mostrar la evolución del bankroll, las ganancias y pérdidas, y las caídas respecto a su máximo histórico.
- [ ] Integrar el seguimiento de capital con el presupuesto mensual y las estadísticas del portafolio existentes.

## 17. Equipos favoritos y notificaciones

**Prioridad media.** Personalizar la experiencia de cada usuario según sus intereses.

- [ ] Permitir seguir equipos y partidos de los deportes disponibles y acceder a ellos desde una sección de favoritos.
- [ ] Ofrecer notificaciones cuando se publique o actualice un análisis, cambie una cuota relevante o se liquide una apuesta vinculada.
- [ ] Incorporar preferencias de frecuencia y tipos de notificaciones que el usuario pueda activar o desactivar.

## 18. Panel administrativo

**Prioridad media.** Crear una sección privada para supervisar y gestionar la operación de la plataforma.

- [x] Mostrar el consumo de las APIs, límites disponibles, errores, tiempos de actualización y estado de las integraciones.
- [x] Consultar los partidos sincronizados, pendientes de análisis, con información parcial o pendientes de cierre y liquidación.
- [x] Monitorear los análisis IA generados, las tareas en cola y los errores de generación.
- [x] Permitir reintentar de forma controlada las sincronizaciones y los procesos fallidos, respetando las cuotas de los proveedores.
- [x] Restringir el acceso a usuarios administradores autorizados.

Implementado en `/administracion`, con acceso mediante autenticación, correo verificado y el permiso `manage-content`. El panel ofrece un resumen de NFL y Premier League, filtros de partidos, consumo registrado de proveedores, historial de análisis y errores, estado de colas y registro de operaciones. Los reintentos reutilizan los trabajos existentes y respetan sus bloqueos y cuotas. La revisión de partidas archivadas y las liquidaciones del portafolio utilizan los datos finales confirmados, sin consultar nuevamente APIs deportivas ni reemplazar resultados ya evaluados. Cuando falta por completo el análisis de un partido finalizado, se puede generar uno retrospectivo con los datos prepartido guardados, respetando la cuota de Gemini y las versiones previas. El registro operativo empieza a acumular información con la instalación de la nueva tabla y aprovecha los últimos datos históricos guardados cuando están disponibles.

- [x] Habilitar la cuenta administradora inicial verificada del propietario, con su autorización explícita. El permiso de acceso se comprobó en la base de datos existente; el comando de acceso queda disponible para cuentas verificadas.

## 19. Expansión a otros deportes y ligas

**Prioridad futura.** Evaluar la incorporación de nuevas competiciones una vez validados los flujos de NFL y Premier League.

- [ ] Evaluar la incorporación de Liga MX y UEFA Champions League a la sección Fútbol.
- [ ] Reutilizar componentes globales de calendario, detalle, cuotas, picks IA, historial y portafolio para mantener una experiencia visual consistente.
- [ ] Diseñar modelos estadísticos y reglas de liquidación específicos de cada deporte, manteniendo los datos y resultados identificables por liga.
- [ ] Validar cada nueva integración antes de habilitarla para los usuarios.

## 20. Protección del consumo de APIs

**Prioridad alta (1 de 6).** Proteger las rutas de actualización de NFL y Premier League y conservar capacidad de los proveedores para las operaciones prioritarias.

- [x] Limitar las actualizaciones forzadas a cinco solicitudes por minuto y veinte por hora por dirección IP y, para cuentas autenticadas, también por usuario. Aplicar una espera de 30 minutos entre solicitudes manuales del mismo partido y reutilizar las actualizaciones recientes o en curso.
- [x] Aplicar un control compartido a las actualizaciones solicitadas desde el detalle del partido, conservar los datos guardados cuando se alcance el límite y proteger las cuotas mediante contadores atómicos independientes de NFL y Premier League.
- [x] Reservar el 10 % de cada cuota deportiva diaria para el calendario y el 20 % para el cierre de partidos. Limitar las operaciones ordinarias al 70 % de la cuota, respetar el límite por minuto de API-Football y mantener los límites existentes de Gemini y Tavily.
- [x] Verificar que las solicitudes repetidas queden limitadas y que la sincronización programada, los cierres y los reintentos administrativos puedan seguir funcionando dentro de su cuota disponible.

**Implementación completada.** Con el plan de 100 peticiones diarias por proveedor, las operaciones ordinarias pueden consumir hasta 70 peticiones, las sincronizaciones de calendario hasta el consumo acumulado de 80 y los cierres hasta el límite diario de 100. Las solicitudes denegadas por cuota reutilizan los datos persistidos y permiten volver a intentar las operaciones prioritarias o tras la renovación de la cuota. Los partidos antiguos que requieren cierre pueden revisarse desde el panel administrativo. El plazo de actualización manual es configurable mediante `PIXELSTATS_PUBLIC_REFRESH_MINUTES`.

## 21. Estadísticas finales para liquidar parlays personalizados

**Prioridad alta (2 de 6).** La obtención de estadísticas finales de jugadores depende principalmente de las recomendaciones de PixelStats, por lo que puede omitir mercados incluidos exclusivamente en apuestas personalizadas.

- [x] Considerar las selecciones pendientes del constructor inteligente y del portafolio al determinar qué estadísticas finales son necesarias en cada partido de NFL y Premier League.
- [x] Comprobar la disponibilidad de las estadísticas específicas requeridas para liquidar cada selección, distinguir los valores de cero de los datos ausentes y programar reintentos controlados cuando falte información.
- [x] Verificar que los mercados de jugadores de apuestas personalizadas puedan liquidarse automáticamente incluso cuando las recomendaciones de PixelStats correspondan a otros mercados.

**Implementación completada.** El cierre de NFL y Premier League identifica las selecciones personalizadas pendientes y obtiene solo los datos que necesitan: estadísticas de jugadores, anotaciones NFL o estadísticas del partido/equipo de Premier. Los datos recuperados se guardan como evidencia confirmada asociada al partido sin alterar el archivo final original. Un valor `0` explícito se liquida; si el proveedor no devuelve el dato, la selección queda pendiente y se vuelve a intentar hasta seis veces con esperas crecientes. Las estadísticas ausentes nunca se interpretan como cero.

La revisión anterior detectó 19 registros de Premier League con tiros totales ausentes. Si alguno corresponde a una selección personalizada pendiente, se consulta de nuevo su estadística final; mientras no exista un valor confirmado, esa selección permanece sin liquidar.

## 22. Corrección controlada de resultados archivados

**Prioridad alta (3 de 6).** Los partidos archivados conservan el resultado original, por lo que las correcciones oficiales posteriores y las estadísticas finales que falten pueden quedar fuera del historial.

- [x] Incorporar un procedimiento administrativo para recuperar y confirmar correcciones oficiales de marcadores y estadísticas, respetando las cuotas de los proveedores.
- [x] Mantener un historial de las versiones del archivo final y registrar las correcciones efectuadas.
- [x] Reevaluar los picks, parlays y apuestas personales liquidadas automáticamente que se vean afectados, recalculando los balances, estadísticas y análisis posteriores correspondientes.
- [x] Conservar las correcciones manuales de los usuarios y evitar liquidaciones duplicadas al reintentar el proceso.

**Implementación completada.** Desde Administración, en los partidos archivados de NFL y Premier League, la acción **Comprobar archivo** solicita datos finales actualizados a API-Sports con la cuota de cierre y un intervalo de 30 minutos por partido. La corrección exige confirmar el encuentro, su estado final, marcador y datos del cierre. Las respuestas incompletas y los cambios de identidad o de fecha del encuentro requieren una nueva revisión.

Cada cambio confirmado conserva en `match_archive_corrections` el archivo anterior, el corregido, la versión, la fecha de confirmación y el administrador responsable. El panel muestra la versión vigente y el historial de correcciones. El cambio del archivo, la reevaluación de picks y parlays, las liquidaciones personales automáticas y el análisis posterior se aplican en una transacción. Las apuestas que pierdan evidencia suficiente quedan pendientes. Se respetan las liquidaciones manuales y los cobros anticipados, y los reintentos con el mismo resultado confirmado no crean versiones ni liquidaciones adicionales.

## 23. Vigencia de las recomendaciones de Premier League

**Prioridad alta (4 de 6).** Los análisis existentes pueden seguir mostrando recomendaciones basadas en cuotas o mercados que han cambiado desde su publicación.

- [x] Detectar cambios relevantes en las cuotas guardadas, las líneas y la disponibilidad de mercados antes del inicio del encuentro.
- [x] Reevaluar localmente la probabilidad y rentabilidad de las recomendaciones con los datos y modelos existentes, sin consumir tokens ni realizar peticiones adicionales a los proveedores.
- [x] Identificar las recomendaciones desactualizadas y conservar las versiones publicadas para evaluar su rendimiento histórico y mantener las referencias del portafolio.

**Implementación completada.** Antes del inicio, el detalle de Premier League compara cada pick y cada pierna del parlay con la última captura local de cuotas. Marca movimientos relevantes de cuota (5 % o más), cambios de probabilidad de cinco puntos, retorno teórico que cruza cero, líneas o selecciones modificadas y mercados ausentes. Recalcula la probabilidad y el retorno solo para los mercados cubiertos por el modelo Poisson existente; para los demás reporta el movimiento de cuota sin inventar probabilidades. Una captura local de más de tres horas se identifica como insuficiente.

La revisión no llama a API-Sports, Gemini ni Tavily, y no sobrescribe los análisis, picks ni snapshots de recomendaciones del portafolio. Por ello, los resultados históricos y las referencias originales de cada apuesta siguen vinculados a la versión publicada.

## 24. Liquidación de apuestas en partidos reprogramados

**Prioridad alta (5 de 6).** Los picks recomendados y las apuestas personales vinculadas pueden liquidarse automáticamente aunque la fecha del encuentro haya cambiado desde su registro.

- [x] Comparar la fecha y hora originales del encuentro con las definitivas antes de liquidar picks, parlays y apuestas vinculadas de NFL y Premier League.
- [x] Aplicar un criterio coherente con el constructor inteligente cuando existan reprogramaciones, aplazamientos o cambios que puedan afectar la validez de las apuestas.
- [x] Identificar los casos que requieran confirmar las reglas de la casa y mantener pendientes las liquidaciones cuya validez sea incierta.
- [x] Verificar que las métricas de rendimiento y los balances personales reflejen correctamente las liquidaciones confirmadas.

**Implementación completada.** La liquidación compara la hora original del análisis y de la apuesta registrada con la hora definitiva del encuentro, normalizadas a UTC. Cuando cambia la hora, falta la referencia original o el encuentro se aplaza, suspende o abandona, los picks y las apuestas afectadas requieren confirmar las reglas de la casa. Si una pierna de un parlay personalizado necesita esa confirmación, la combinación permanece pendiente. Una cancelación final confirmada se liquida como anulación.

Las apuestas automáticas incorrectas pueden volver a pendientes sin alterar liquidaciones manuales ni cobros anticipados. Las nuevas recomendaciones publicadas para el horario actualizado se evalúan por separado. Los casos sin confirmación quedan fuera de los aciertos, rentabilidad, calibración y CLV, y se identifican en el detalle del partido y el portafolio. El comando local `php artisan pixelstats:review-match-schedules` revisa los archivos y liquidaciones existentes sin consultar APIs. La revisión de la base de datos actual no encontró partidos ni apuestas automáticas que necesitaran corrección.

## 25. Corrección del CLV acumulado y recuperación de cuotas de cierre

**Prioridad media (6 de 6).** El resumen histórico del portafolio omite datos requeridos para calcular el CLV acumulado y una captura vacía puede impedir nuevos intentos de recuperar las cuotas de cierre.

- [x] Incluir en el cálculo histórico del portafolio los campos necesarios para comparar las cuotas realmente apostadas con sus referencias de cierre.
- [x] Permitir nuevos intentos de recuperar cuotas de cierre cuando la captura anterior esté vacía o carezca de observaciones válidas, respetando la ventana temporal y la cuota del proveedor.
- [x] Verificar los recuentos, el CLV promedio y los CLV positivos para los periodos mensual, anual e histórico, utilizando únicamente comparaciones válidas.

**Implementación completada.** Los resúmenes mensual, anual e histórico del portafolio utilizan la cuota real, la fecha de registro, la casa, la selección, la línea y las referencias del encuentro. Se excluyen las comparaciones sin evidencia de cierre comparable, retrospectivas o con una reprogramación que invalide la referencia original.

Una captura vacía, con observaciones antiguas o sin cuotas prepartido válidas ya no impide una captura posterior ni oculta una captura de cierre válida anterior. Los reintentos programados conservan la ventana de dos horas desde el inicio y la recuperación administrativa por consola conserva la ventana de siete días. Se mantienen los límites deportivos diarios y por minuto y la reserva para calendario y cierre de resultados. Las pruebas verifican el recuento, promedio y CLV positivo en los tres periodos, y confirman que las capturas válidas evitan consultas duplicadas.

## Seguimiento

Continuar con las correcciones detectadas en la revisión del proyecto siguiendo el orden de los puntos 21 a 25. Los puntos 21 y 22 tienen precedencia por su impacto en la fiabilidad de las liquidaciones. Los demás pendientes existentes mantienen su estado y prioridad.

**Revisión de integración completada.** Se verificaron los puntos 20 a 25 conjuntamente. Las respuestas temporales por cuota respetan la espera del proveedor y permiten reintentar una vez restablecida la disponibilidad; las solicitudes rechazadas por cuota no agotan los intentos de recuperar estadísticas. Se comprobó la identificación de jugadores y la combinación de estadísticas finales parciales. Las recomendaciones distinguen las líneas alternativas antiguas, las ofertas contradictorias y los cambios de horario. Las capturas y observaciones guardadas conservan la fecha original del encuentro cuando este se reprograma. La base de datos local no presentó archivos finales ni retornos personales inconsistentes. Las pruebas automatizadas, el análisis de PHP y TypeScript, ESLint y la compilación finalizaron correctamente.

Actualizar las casillas cuando los trabajos sean implementados y verificados. Añadir las nuevas ideas o incidencias en secciones independientes conforme se acuerden.
