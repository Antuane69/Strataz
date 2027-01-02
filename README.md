# PixelStats

PixelStats es una plataforma de análisis deportivo orientada a personas que quieren tomar decisiones informadas sobre sus apuestas. Combina datos deportivos verificables, estadísticas comparativas e investigación contextual mediante inteligencia artificial.

El proyecto comienza con la NFL (fútbol americano). Cuando el flujo de datos, los análisis y la evaluación de los pronósticos estén bien probados durante varias jornadas, se podrá ampliar a otros deportes, especialmente fútbol.

## 1. Visión del producto

La idea nace de un proceso de investigación que hoy se realiza manualmente antes de apostar. El usuario consulta los partidos del día, compara equipos, revisa lesiones, forma reciente, estadísticas y circunstancias del encuentro, y recibe una opinión fundamentada sobre los mercados disponibles. Con esta información decide por su cuenta qué apostar en su casa de apuestas habitual.

PixelStats debe facilitar ese proceso desde un solo lugar y servir tanto a quienes prefieren interpretar los datos por su cuenta como a quienes quieren consultar recomendaciones de IA.

- Presentar estadísticas deportivas reales, comparables y relevantes para cada partido.
- Investigar factores recientes que puedan cambiar el pronóstico.
- Ofrecer picks justificados, con sus riesgos y fuentes.
- Permitir consultar la fecha de actualización de la información y de cada análisis.
- Medir la efectividad histórica de las recomendaciones para mejorar su calidad.

El alcance se centra en el análisis previo al partido. Las actualizaciones de resultados y estadísticas sirven para aportar contexto y evaluar los pronósticos. La decisión de apostar y la gestión del dinero corresponden al usuario. Los pronósticos son estimaciones sujetas a incertidumbre.

## 2. Alcance de la primera versión

- NFL, incluida su temporada regular y playoffs, con acceso a datos históricos cuando la API los ofrezca, y piloto de Premier League inglesa con el plan gratuito.
- Menú superior con la opción **Resumen** y filtros laterales **Fútbol americano** y **Fútbol**.
- Partidos del día actual, partidos archivados de hoy y los siete días anteriores, y próximos encuentros hasta siete días después en NFL y hasta mañana en el piloto de fútbol, con los horarios en la zona horaria del usuario. Los resúmenes tienen ventanas fijas y no admiten consultas arbitrarias de fechas.
- Tarjetas de partidos con equipos, logotipos, hora, estado y cuotas disponibles.
- Detalle individual de cada partido, basado en el diseño actual de `/detalle`.
- Análisis de IA con hasta tres picks individuales y un parlay del mismo partido, cuando exista evidencia suficiente.
- Almacenamiento y actualización centralizados de los datos y análisis.
- Evaluación posterior de las recomendaciones con resultados reales.

Conservar la identidad visual oscura y la estructura de las pantallas existentes. La marca PixelStats utiliza el púrpura `#45006E`, acentos lavanda y colores complementarios menta, ámbar y coral para destacar información y distinguir los resultados. La paleta global se encuentra en `resources/css/theme.css`. Las utilidades de Tailwind (`bg-brand-500`, `text-brand-400`, `text-success-400`, `bg-surface`) y las variables CSS (`var(--color-brand-primary)`) reutilizan los mismos valores. Los componentes de Ant Design y las gráficas reutilizan esa paleta mediante `resources/js/lib/theme.ts` y las variables globales.

## 3. Información del detalle de cada partido

| Sección | Información prevista |
| --- | --- |
| Resumen | Equipos, fecha, sede, estado, semana, temporada, clima, clasificación y contexto competitivo. |
| Estadísticas | Puntos anotados y recibidos, yardas aéreas y terrestres, pérdidas de balón, eficiencia ofensiva y defensiva, tercer down y zona roja, según cobertura. |
| Enfrentamientos directos (H2H) | Resultados anteriores, tendencias, contexto y relevancia de cada encuentro. |
| Forma reciente | Últimos cinco partidos de cada equipo, rendimiento local/visitante, fortaleza de los rivales y descanso. |
| Lesiones y disponibilidad | Jugadores descartados o cuestionables, cambios de titulares, fuentes y fecha de confirmación. |
| Contexto | Motivación competitiva sustentada en la clasificación, escenarios de playoffs, rotaciones y condiciones de juego. |
| Cuotas | Moneyline, spread, total de puntos (over/under) y mercados de jugadores cuando estén disponibles, con fuente y hora de consulta. |
| Análisis IA | Resumen razonado, factores decisivos, incertidumbre, riesgos, picks individuales, parlay y fuentes consultadas. |

Tomar en cuenta el estadio, si es cubierto o abierto, viento, lluvia, nieve, temperatura, viajes, días de descanso, lesiones y la interacción entre la ofensiva de un equipo y la defensa del rival. Los factores de motivación y rotaciones se deben distinguir entre hechos confirmados e hipótesis razonadas.

Las estadísticas deben indicar su periodo de referencia y su disponibilidad. Cuando falte un dato, mostrarlo como no disponible. Las comparaciones deben considerar el tamaño de la muestra, los cambios de jugadores y las diferencias entre temporadas.

## 4. Fuentes de información y credenciales

### API-Sports (API-NFL & NCAA)

Proveedor deportivo elegido para comenzar. Ofrece calendario, equipos, resultados históricos, estadísticas, clasificaciones, lesiones y cuotas según su cobertura. Se utilizará exclusivamente la liga NFL en esta fase.

- [Panel de API-Sports](https://dashboard.api-football.com/)
- [Información de la API de fútbol americano y planes](https://api-sports.io/sports/nfl)
- [Documentación oficial de API-NFL](https://api-sports.io/documentation/nfl/v1)
- URL base `https://v1.american-football.api-sports.io`.
- Autenticación mediante la cabecera `x-apisports-key`.

El plan gratuito ofrece 100 peticiones por día y reinicia la cuota a las 00:00 UTC. Las pruebas con la cuenta real confirmaron que el calendario por fecha funciona en una ventana de ayer, hoy y mañana (UTC), sin enviar el parámetro `season`. También funcionan las cuotas por partido, estadísticas del encuentro, anotaciones por jugador, enfrentamientos directos y reportes actuales de lesiones por equipo. Las consultas de calendario y clasificación por temporada están limitadas a 2022–2024. Para complementar la forma reciente y clasificación actual se usa la investigación web, con sus fuentes y periodos identificados. El resumen presenta los partidos guardados dentro de los próximos siete días y actualiza únicamente las fechas admitidas por el proveedor. `API_SPORTS_DATE_WINDOW` controla esa cobertura y debe ampliarse únicamente si el plan lo permite.

### API-Sports (API-Football)

La sección `/futbol` utiliza API-Football v3 con la misma credencial configurada para API-Sports, o `API_FOOTBALL_KEY` si se proporciona una distinta. Tiene su propio control de cuota y caché, con un máximo de 100 solicitudes diarias y 10 por minuto para el plan gratuito. Solo importa partidos de Premier League (ID 39) mediante consultas de ayer, hoy y mañana en UTC. Las tablas `football_teams`, `football_fixtures`, `football_analyses` y `football_picks` conservan sus propios datos, versiones de análisis y resultados. Los picks de 1X2, total de goles y ambos marcan utilizan cuotas observadas y pesquisa previa; la forma reciente y H2H se construyen a partir de resultados locales disponibles.

`php artisan pixelstats:sync-football` sincroniza el calendario y programa las actualizaciones y cierres de fútbol en la cola `pixelstats-football`. Las pantallas de NFL y Fútbol comparten el resumen, las tarjetas, los componentes de marcador y análisis. Consultar [la investigación de viabilidad](VIABILIDAD_PREMIER_LEAGUE.md) para conocer las restricciones comprobadas del plan y el alcance de las ampliaciones.

### Gemini

Gemini recibirá las estadísticas deportivas, el contexto obtenido mediante Tavily y las referencias correspondientes para elaborar el análisis. La respuesta deberá ajustarse a una estructura validada por Laravel y guardar los factores decisivos, riesgos, picks y fuentes utilizadas.

- [Crear API key en Google AI Studio](https://aistudio.google.com/apikey)
- [Documentación de Gemini API](https://ai.google.dev/gemini-api/docs)
- [Modelos, precios y disponibilidad del plan gratuito](https://ai.google.dev/gemini-api/docs/pricing)

Comenzaremos con un modelo disponible en el plan gratuito, como Gemini 3.5 Flash-Lite, y verificaremos sus límites, calidad y latencia con la cuenta real. La búsqueda web se realizará mediante Tavily, manteniendo el proyecto de Gemini en el plan gratuito y sin activar facturación de pago. Mantener independiente el servicio de análisis para facilitar futuros cambios de modelo o proveedor. El plan gratuito de Gemini permite que Google utilice el contenido para mejorar sus productos, por lo que se enviará únicamente la información deportiva necesaria para el análisis.

### Tavily

Tavily realizará búsquedas web sobre los partidos, lesiones, clima, cambios de última hora y contexto competitivo. Laravel recopilará los resultados relevantes con sus enlaces y fechas de consulta, y los proporcionará a Gemini junto con los datos de API-Sports. Se priorizarán fuentes oficiales de la NFL, equipos, partes de lesiones, pronósticos meteorológicos y medios deportivos fiables.

- [Crear una cuenta y API key de Tavily](https://app.tavily.com/)
- [Documentación de Tavily Search](https://docs.tavily.com/documentation/api-reference/endpoint/search)
- [Plan gratuito y límites](https://www.tavily.com/pricing)

El plan gratuito ofrece 1,000 créditos mensuales sin tarjeta de crédito. Una búsqueda básica consume un crédito y una búsqueda avanzada consume dos. Mantener el plan gratuito, agrupar las consultas por partido y reutilizar resultados recientes para optimizar la cuota.

### Configuración local

Colocar las tres claves en el archivo `.env` local de Laravel. En `.env.example` están las variables vacías que sirven de plantilla.

```dotenv
API_SPORTS_KEY=
GEMINI_API_KEY=
TAVILY_API_KEY=
GEMINI_MODEL=gemini-3.5-flash-lite
```

Las solicitudes externas deben realizarse exclusivamente desde Laravel. Mantener las claves fuera de React, de las variables `VITE_*`, de los logs y del control de versiones. No publicar claves ni detalles internos de las cuentas en las props de Inertia. Los contadores de consumo agregados se muestran exclusivamente en el panel administrativo autorizado.

### Cuentas de usuario y correo electrónico

PixelStats utiliza Laravel Fortify para el registro, inicio y cierre de sesión, verificación de correo y recuperación de contraseña. Las rutas `/iniciar_sesion` y `/registrarme` redirigen a las pantallas reales de autenticación. El registro y restablecimiento exigen al menos 12 caracteres, mayúsculas, minúsculas, números y símbolos. Los enlaces de recuperación y verificación caducan en 60 minutos. Las preferencias de cuenta pertenecen al usuario autenticado.

En desarrollo, `MAIL_MAILER=log` permite comprobar los mensajes y sus enlaces en el registro de Laravel sin enviar correos externos. Para la entrega real, completar la configuración SMTP en `.env` con el servidor, puerto, esquema, usuario, contraseña y remitente proporcionados por el servicio de correo. Configurar `APP_URL` con el dominio público de PixelStats para que los enlaces apunten a la instalación correcta. Mantener las credenciales fuera del repositorio. La validación de entrega a una bandeja de entrada queda pendiente hasta configurar dicho proveedor.

### Administración

El panel privado `/administracion` está protegido por autenticación, correo electrónico verificado y el permiso `manage-content`. El menú se muestra únicamente a las cuentas autorizadas. Para conceder o revocar el acceso de una cuenta existente desde la consola del propietario, usar su ID:

```bash
php artisan pixelstats:admin-access 1
php artisan pixelstats:admin-access 1 --revoke
```

El panel incluye el resumen de partidos por deporte, cuotas diarias o mensuales registradas para API-Sports, API-Football, Gemini y Tavily, y el estado de Open-Meteo y nflverse. El registro `platform_operation_events` almacena resultados y duración de las operaciones, errores de generación, ejecuciones de calendario y acciones administrativas sin credenciales ni payloads de las colas. El estado histórico se obtiene de los datos guardados del proyecto; los nuevos eventos se registran conforme se ejecutan los procesos.

Desde el panel pueden solicitarse reintentos individuales de partidos, sincronizaciones de calendario y revisión de liquidaciones pendientes. Las acciones utilizan las colas deportivas existentes, aplican un intervalo mínimo por operación y conservan los límites de consumo de los proveedores. Las revisiones de partidos archivados liquidan únicamente resultados pendientes a partir del archivo final confirmado. Si un encuentro finalizado carece de análisis, el panel puede solicitar un análisis retrospectivo utilizando los datos prepartido guardados y liquidar los nuevos picks con el resultado definitivo. Los administradores consultan las tareas fallidas y solicitan un nuevo trabajo apropiado para el partido o proceso. Los payloads serializados y las excepciones originales quedan en el backend.

### Portafolio de apuestas

El portafolio privado (`/portafolio`) permite a las cuentas verificadas registrar apuestas personales de cualquier deporte en MXN, consultarlas por fecha, editarlas, liquidarlas o eliminarlas. Las nuevas apuestas pueden registrarse en cualquier fecha del año en curso según la zona horaria del usuario. Los registros de años anteriores conservan su historial y pueden actualizarse.

El calendario y las estadísticas agrupan las apuestas por su fecha de registro. El balance liquidado es el retorno bruto menos el importe apostado, y el ROI divide ese balance entre el importe de las apuestas liquidadas. Los aciertos consideran las apuestas ganadas y perdidas; las pendientes, anuladas y cobradas anticipadamente poseen sus propios recuentos. El presupuesto mensual opcional compara su límite con el total apostado del mes. Los importes se guardan en centavos y los registros pertenecen exclusivamente a su usuario.

Además del registro manual, cada pick individual y parlay de NFL y Premier League dispone del botón **Agregar al portafolio**. El formulario privado precarga el deporte, tipo, partido, selecciones y cuota observada disponible. El usuario confirma la fecha, importe y cuota real antes de registrar la apuesta. Cuando el parlay carece de una cuota conjunta observada, se ofrece el campo vacío para introducirla. Cada apuesta vinculada conserva su referencia al pick de la liga correspondiente y una copia de la recomendación, incluida su versión de análisis.

Cuando el partido queda archivado y el pick de PixelStats tiene un resultado definitivo, las apuestas personales vinculadas pendientes se liquidan automáticamente. El retorno de una ganada se calcula multiplicando el importe apostado por la cuota decimal real, en centavos con redondeo al centavo más cercano. Las perdidas tienen retorno cero y las anuladas o push devuelven el importe apostado. Si falta la cuota real de una apuesta ganada o el resultado permanece sin resolver, la apuesta sigue pendiente y puede completarse desde su formulario. La fecha de liquidación usa la zona horaria registrada con la apuesta (UTC para registros anteriores sin zona), respetando la fecha de registro personal. Las liquidaciones automáticas se identifican en el calendario. Se conservan las liquidaciones manuales y los cobros anticipados, y el usuario puede corregir el retorno realmente recibido.

El cierre de ambos deportes ejecuta la liquidación personal y el programador comprueba los pendientes cada 15 minutos mediante `php artisan pixelstats:settle-personal-bets`, con resultados guardados en la base de datos. También se comprueba una apuesta al registrarla o editarla si el partido ya está cerrado.

En instalaciones de PHP que carezcan de un almacén de certificados HTTPS configurado, `PIXELSTATS_CA_BUNDLE` permite indicar la ruta absoluta a un archivo CA de confianza. En la instalación local actual se configuró el almacén de certificados de Git para Windows. En otras instalaciones, dejarlo vacío si PHP cuenta con certificados correctamente configurados.

## 5. Flujo de datos previsto

1. Cuando se consulta el resumen, Laravel busca el calendario correspondiente en la base de datos.
2. Si hace falta cargarlo o actualizarlo, consulta API-Sports y registra los equipos, identificadores externos, fechas y estados mediante operaciones idempotentes.
3. El usuario selecciona un partido y Laravel carga su detalle por identificador único, mediante una ruta como `/detalle/{partido}`.
4. Si existe un análisis válido y actualizado, lo entrega en las props de Inertia junto con los datos del partido.
5. Cuando faltan datos o el análisis ha caducado, los trabajos en cola recopilan las estadísticas de API-Sports y realizan búsquedas contextuales mediante Tavily. Laravel reúne ambas fuentes y las envía a Gemini para formular el análisis y los picks.
6. Laravel valida la respuesta de Gemini y sus referencias, y guarda una nueva versión del análisis con sus fuentes, mercados, cuotas y fecha de generación.
7. Mientras se prepara el detalle, mostrar los datos que ya estén disponibles y un estado de carga para el resto. Si un proveedor falla, mostrar la última información válida con su fecha o un estado de indisponibilidad.
8. Cuando termina un partido, registrar el resultado y evaluar los picks publicados antes del comienzo.

Compartir el calendario, las estadísticas por equipo y los análisis entre todos los visitantes. Utilizar bloqueos y trabajos únicos para que las consultas simultáneas no multipliquen innecesariamente el consumo de las APIs.

## 6. Persistencia y actualizaciones

La base de datos será la fuente principal de datos para la interfaz. El esquema se concretará con las respuestas reales de API-Sports y deberá contemplar, como mínimo, equipos, partidos, estadísticas e históricos, registros de cuotas y lesiones relevantes, versiones de análisis, fuentes y picks con resultados.

Identificar los registros externos de forma única y conservar las fechas del evento, de la fuente y de la última actualización. Almacenar fechas en UTC y convertirlas en la presentación para que el calendario diario sea coherente.

El resumen mantiene la URL `/`. El navegador comunica su zona horaria mediante la cabecera `X-PixelStats-Timezone` cuando difiere de la que usa Laravel, que valida el identificador y lo conserva en la sesión. Los enlaces antiguos con `?timezone=...` se redirigen al resumen limpio.

### Frecuencias iniciales

| Datos | Intervalo configurable |
| --- | --- |
| Calendario de partidos | Cada 6 horas. |
| Estadísticas e históricos | Cada 6-12 horas. |
| Lesiones y cuotas cerca del encuentro | Cada 1-2 horas. |
| Análisis IA previo | Cada 6 horas o ante cambios relevantes. |
| Partidos iniciados fuera de una vista abierta | Cada 15-30 minutos si hace falta, según cuota disponible. |
| Partidos finalizados | Al confirmar resultados y estadísticas definitivas. |

Estos son puntos de partida ajustables según la cercanía de los encuentros, el estado del partido, la cobertura y los límites de los planes gratuitos. Usar Laravel Scheduler, colas y caché. Priorizar la información previa al partido, reutilizar los datos de equipo y temporada, controlar el límite diario de API-Sports, el consumo de créditos de Tavily y las cuotas de Gemini. Espaciar reintentos ante fallos o límites y conservar la última versión válida. Si se agota una cuota, posponer las nuevas consultas hasta que vuelva a estar disponible. Cualquier cambio a un plan de pago se decidirá después de evaluar la primera versión.

Al comenzar el partido, conservar el análisis y los picks previos como registro histórico. Las estadísticas y el marcador podrán actualizarse de forma independiente. Esto permite evaluar el pronóstico sin alterar retroactivamente la información utilizada para generarlo.

Si la primera visita sucede durante el encuentro y no existe un pronóstico previo, se genera una reconstrucción retrospectiva con los mercados observados antes del inicio y la evidencia anterior disponible. Se excluyen del análisis el marcador y las anotaciones del encuentro actual. Hasta tres selecciones y un parlay se identifican como ilustrativos, conservando la fecha real de generación. Sus resultados se incluyen en las estadísticas de desarrollo de Picks IA. Las visitas posteriores reutilizan el análisis guardado.

El programador detecta partidos finalizados o con más de ocho horas desde su inicio y programa `FinalizeNflGame`, incluso si nadie abrió su detalle. El trabajo confirma el partido por ID en API-Sports, solicita estadísticas y eventos finales, compara las anotaciones con el marcador oficial y registra la fecha y el estado de la consulta. Si falta información definitiva, reintenta a los 30 minutos. Una vez confirmados los datos, guarda la copia histórica en `nfl_games.final_snapshot` y liquida los picks publicados antes del inicio en la misma transacción. Los encuentros archivados pasan a la sección de partidos anteriores, incluso si finalizaron hoy, y sus vistas se sirven desde el registro guardado. Los resultados ya liquidados se conservan y los parlays que requieren reglas adicionales de la casa de apuestas permanecen sin liquidar.

Las anotaciones de touchdown, gol de campo, safety y conversiones proceden de `games/events` de API-Sports. Se almacenan junto con el detalle y se consultan en el intervalo de actualización deportiva, en una petición adicional por partido cuando corresponde. Durante un partido, el marcador mostrado usa la puntuación acumulada confirmada por las anotaciones cuando su consulta es más reciente que la del calendario y muestra un avance de marcador. Si el marcador oficial cambia mientras las anotaciones aún corresponden a la consulta anterior, se programa una comprobación de eventos para la nueva versión del calendario. Los resultados finales utilizados en la liquidación proceden del marcador oficial.

La vista abierta consulta a Laravel cada cinco minutos mientras el partido siga activo o tenga actualizaciones pendientes. Durante la preparación inicial, consulta cada cinco segundos. Si el detalle deportivo venció, una tarea exclusiva actualiza el calendario y marcador, las estadísticas del encuentro y sus anotaciones; conserva el resultado en la caché de API-Sports y en `nfl_games.detail`. Esta tarea no llama a Gemini ni Tavily y no modifica análisis, picks, noticias, lesiones o cuotas. Las solicitudes de varios usuarios comparten el caché y el trabajo del partido.

El botón **Actualizar vista** fuerza una consulta de API-Sports para partidos todavía sin archivar. La vista muestra un modal de carga hasta que la tarea termina y vuelve a recibir las props guardadas. El resultado se conserva en caché y base de datos. La acción manual tampoco regenera el análisis ni llama a Gemini o Tavily. El programador de Laravel sigue comprobando cada 15 minutos los trabajos de fondo.

## 7. Criterios para los picks y el parlay

- Cada pick incluirá mercado, selección, línea cuando corresponda, cuota observada (si está disponible), razonamiento, factores adversos y referencias.
- Se buscarán hasta tres mercados individuales y un parlay con selecciones razonadas. Podrán ofrecerse menos recomendaciones o ninguna si faltan datos o evidencia suficiente.
- Evaluar la probabilidad frente a la cuota disponible. La probabilidad implícita bruta de una cuota decimal es `1 / cuota`; para comparaciones más precisas se debe considerar el margen de la casa.
- Presentar porcentajes de probabilidad o confianza únicamente cuando exista una metodología cuantitativa documentada. Una apreciación cualitativa de la IA no debe presentarse como una probabilidad calibrada.
- Diferenciar la fiabilidad de los datos, la probabilidad estimada del resultado y el valor potencial del mercado.
- Considerar la correlación entre selecciones del parlay y las reglas de liquidación. Seleccionar la combinación por su valor potencial entre los candidatos disponibles de forma independiente de los picks individuales, pudiendo reutilizar algunos o ninguno. Validar su disponibilidad y cuota conjunta con la fuente del mercado si existe.
- Cuando cambien una cuota, línea o lesión relevante, actualizar el análisis o marcar la recomendación como desactualizada, conservando la versión original.

### Estimaciones cuantitativas y selección de mercados

El modelo inicial de puntos utiliza cinco resultados deportivos verificables de la misma temporada por equipo. Estima los puntos de cada lado promediando su producción ofensiva reciente y los puntos permitidos por la defensa rival. A partir de la varianza muestral, usa una aproximación normal para calcular probabilidades de ganar, perder o recibir un push en moneyline, spread y total de puntos. La probabilidad condicional de ganar frente a una cuota excluye los pushes, y el retorno esperado por unidad utiliza `P(ganar) × (cuota − 1) − P(perder)`.

Es una estimación inicial sin calibrar, con una muestra pequeña y una aproximación de independencia entre los puntos de los equipos. Se conserva como referencia comparativa y como alternativa cuando falta el histórico necesario para el modelo avanzado. Gemini interpreta ambas estimaciones junto con los factores contextuales, sin convertir su opinión en un porcentaje de confianza.

### Modelo avanzado de NFL

El modelo `nfl-ridge-v2` usa una regresión regularizada con características prepartido de producción y EPA ofensivo y defensivo, ratings Elo, localía, descanso, yardas y exposición al viento o frío. Se proyectan puntos, yardas aéreas netas, terrestres y touchdowns ofensivos por equipo. Las probabilidades de moneyline, spread y total emplean desviaciones del margen y del total calibradas con partidos anteriores. Los resultados de cada análisis se conservan con su versión. Los reportes de lesiones se consideran en el contexto y la elegibilidad de proyecciones individuales; el ajuste numérico de puntos por lesión requiere evidencia histórica adicional.

La fuente complementaria es [nflverse](https://nflverse.com/data.html), con datos abiertos [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/). Se guardan los partidos y estadísticas de entrenamiento en `nfl_model_games` y `nfl_model_player_games`, independientes del calendario API-Sports y del archivo de partidos públicos. Las estadísticas se usan con un margen conservador de ocho horas desde el inicio del partido anterior. La tarea diaria actualiza la temporada activa, sin consumir la cuota de API-Sports.

Para importar y validar:

```bash
php artisan pixelstats:nfl-model-history 2022 2023 2024 2025 2026
php artisan pixelstats:nfl-backtest --validation=2023 --test=2024
php artisan pixelstats:nfl-backtest --validation=2023 --test=2025
```

La importación inicial reunió 1,379 resultados con estadísticas de ambos equipos y 30,448 registros individuales. El ajuste utiliza 2023 y las pruebas independientes de 2024 y 2025 comparan ambos modelos sobre los mismos 203 encuentros elegibles de cada temporada. El Brier promedio (tres resultados por mercado, incluido push) fue 0.1626 frente a 0.1733 en 2024 y 0.1663 frente a 0.1627 en 2025. Los aciertos de ganador fueron 71.4 % frente a 66.0 % y 60.6 % frente a 68.0 %, respectivamente. El modelo avanzado redujo el MAE del total en ambos periodos. El modelo inicial fue superior en el Brier promedio de 2025 y la calibración de moneyline. Se conserva la comparación y se muestra el modelo avanzado como experimental. El clima histórico observado se usa como aproximación al pronóstico.

El modelo `nfl-player-empirical-v1` proyecta el rendimiento de cada jugador a partir de hasta 12 encuentros previos en su equipo, con ponderación temporal y calibración de nueve mercados de más/menos y touchdown anotado. El ajuste usa 2023 y las pruebas de 2024 y 2025 verifican probabilidades bajo líneas de referencia derivadas del historial. Las probabilidades individuales se condicionan a que el jugador participe; se omiten estimaciones ante una disponibilidad dudosa o datos insuficientes. Los mercados de juego y de jugadores se incorporan a los candidatos de IA con sus estimaciones, fuentes y cuotas realmente observadas.

El detalle público muestra un moneyline, hasta tres líneas de spread y total del mismo sentido y hasta dos jugadores distintos por mercado de jugadores. Cuando hay cuotas de resultados complementarios de varias casas, se normalizan las probabilidades implícitas para reducir el margen y se utiliza su mediana como consenso. El consenso ordena primero los mercados y su retorno estimado sirve como desempate. El análisis IA recibe, además, candidatos de valor teórico positivo según el modelo calibrado, cuando existe. Cuando falta consenso, se usa la probabilidad y el retorno del modelo estadístico si cuenta con muestra suficiente, y en su ausencia la probabilidad implícita. El pick individual de IA registrado encabeza su mercado; en su ausencia moneyline muestra el lado de mayor probabilidad de consenso. Las alternativas de spread y total conservan el mismo sentido de la selección principal.

El prompt editable de Gemini está en `app/Services/MatchAnalysisService.php`, dentro de `generate()`, en el bloque fijo `$instructions`. Se envía junto con un JSON dinámico de estadísticas, contexto web y mercados preseleccionados y un esquema estructurado de respuesta. Se conservan internamente las versiones de análisis y sus picks para evaluación histórica. El parlay muestra un momio decimal aproximado calculado como producto de los momios individuales; la cuota conjunta real depende de las correlaciones y condiciones de la casa, por lo que la aproximación no se utiliza en el cálculo de rentabilidad histórica.

### Modelo de goles de Premier League

El servicio `FootballGoalModel` calcula dos distribuciones Poisson independientes para los goles de local y visitante. Usa marcadores finales de Premier League de los tres años anteriores al instante del análisis, ponderados por antigüedad con una vida media de 365 días. Los datos históricos están en `football_goal_results`; los partidos recientes se incorporan automáticamente cuando existe un archivo final confirmado. En la simulación histórica, cada marcador se considera disponible desde el día UTC siguiente a su inicio; las observaciones recientes utilizan su fecha real de archivo. Para cada predicción se excluyen el partido objetivo y todos los resultados aún indisponibles.

Los promedios de liga separan goles de local y visitante. La producción ofensiva y los goles permitidos por los equipos en su localía respectiva se suavizan hacia dichos promedios con un peso previo de diez partidos. Los goles esperados de cada equipo son el producto de su tasa ofensiva y la tasa defensiva rival, dividido entre el promedio de liga correspondiente. Se necesita una muestra mínima de 100 partidos de liga; cuando hay pocos datos de un equipo, aumenta la influencia del promedio general. El modelo calcula 1X2, líneas de total de 1.5, 2.5 y 3.5 y ambos equipos marcan. Se transmite la estimación con las cuotas válidas a Gemini y se conserva en el análisis y las selecciones de fútbol.

El histórico inicial procede de tres temporadas completas obtenidas con el plan gratuito de API-Football (1,140 partidos). Se comprobaron cinco pesos previos sobre 380 partidos de 2023/24 y se eligió el de menor Brier promedio. En 2024/25 se evaluaron otros 380 partidos, avanzando cronológicamente y actualizando la muestra solo con resultados previos.

| Mercado | Brier Poisson por equipo | Brier Poisson de liga |
| --- | ---: | ---: |
| Resultado 1X2 | 0.1993 | 0.2184 |
| Total de goles (promedio de tres líneas) | 0.2057 | 0.2083 |
| Ambos equipos marcan | 0.2420 | 0.2464 |
| Promedio | 0.2157 | 0.2244 |

El Brier de 1X2 es el promedio del error cuadrático de los tres resultados posibles. La referencia usa solo los goles medios de liga y el mismo corte cronológico. En la prueba reservada el resultado más probable acertó el 51.1 % de los partidos. Los errores de calibración por grupos de probabilidad fueron 0.0103 para 1X2, 0.0190 para total de 2.5 goles y 0.0197 para ambos marcan.

El modelo sigue siendo experimental. La temporada 2025/26 no está en el histórico inicial y los últimos encuentros se incorporarán conforme se archiven. La validación histórica de probabilidades y el Brier de las selecciones prepartido se conservan para medir el modelo. El historial de desarrollo de Picks IA incluye también los resultados y el retorno simulado de selecciones retrospectivas. No se regeneran versiones de análisis publicadas antes de incorporar este modelo.

Para importar temporadas accesibles y repetir el ajuste y la evaluación:

```bash
php artisan pixelstats:football-history 2022 2023 2024
php artisan pixelstats:football-backtest
```

### Mercados adicionales de Premier League

PixelStats contempla resultado 1X2, goles y ambos marcan, además de tiros de esquina, tiros totales y tiros a puerta del encuentro y por equipo, y tiros, tiros a puerta y goles de jugadores específicos. Se incorporan las cuotas prepartido con una línea y condición de victoria verificables. Las apuestas de jugador conservan el nombre y, cuando puede identificarse mediante alineaciones, su identificador oficial. Los resultados se liquidan usando el marcador y las estadísticas de equipos y jugadores del archivo definitivo. Si un encuentro requiere estadísticas individuales y estas faltan, se consulta el endpoint de jugadores del partido para completar el archivo. Los datos ausentes, la identidad ambigua o las reglas de liquidación insuficientes dejan la selección sin resolver.

Los análisis reciben el historial previo de los mercados disponibles de los equipos y sus jugadores, junto con la investigación contextual. El modelo Poisson de goles solo aporta probabilidades a sus mercados compatibles; los demás requieren evidencia deportiva específica. Las combinaciones pueden usar selecciones diferentes de los picks individuales. Se comprueba la compatibilidad de las selecciones y se explica la correlación y el valor potencial, sujeto a la cuota conjunta real.

## 8. Evaluación histórica

Registrar cada recomendación, prepartido o retrospectiva, con su fecha, versión de análisis, mercado, selección, línea y cuota observada. Al finalizar, liquidar el resultado de cada pick y parlay con las reglas aplicables y los datos disponibles (ganado, perdido, nulo, push o pendiente de resolución).

Medir el porcentaje de aciertos, el retorno simulado con una unidad por selección, el rendimiento por tipo de mercado y el rendimiento de los parlays incluyendo ambos tipos de recomendaciones durante el desarrollo. Mostrar los resultados ganados, perdidos, push, anulados y pendientes y los recuentos de recomendaciones prepartido y retrospectivas en cada deporte. Una misma selección o combinación se contabiliza una sola vez por partido mediante su huella digital. Registrar además las estimaciones publicadas y calcular el Brier score de las probabilidades condicionales una vez alcanzadas 20 recomendaciones prepartido individuales evaluadas con estimación y resultado definitivo de victoria o derrota.

La pantalla de **Estadísticas de rendimiento** (`/estadisticas`) comparte el servicio de evaluación de los resúmenes NFL y Premier League. Permite consultar las ligas por separado o en una misma pantalla con sus métricas independientes, y filtrar por origen, tipo de recomendación, mercado y fecha de inicio del encuentro en la zona horaria del usuario. El registro paginado conserva la primera publicación de cada selección o combinación única. Las gráficas agrupan el historial por día, semana o mes y muestran los aciertos acumulados, la muestra evaluada y el beneficio en unidades. El ROI simulado considera una unidad por recomendación liquidada con cuota decimal válida, con resultado neto cero en push y anulaciones.

La calibración se desglosa por versión del modelo mediante intervalos de probabilidad esperada, tasa observada y tamaño de muestra. El Brier acumulado se muestra al alcanzar 20 picks individuales prepartido con probabilidades condicionales válidas y resultado de victoria o derrota dentro del periodo consultado. El informe consulta las recomendaciones guardadas localmente y actualiza sus métricas conforme se liquidan los encuentros.

El historial completo permitirá detectar errores, mejorar la metodología y verificar la evolución del análisis. Conservar los pronósticos publicados, incluidos los erróneos. Diferenciar los resultados prospectivos de las pruebas con datos históricos y evitar el uso de información que todavía no existía cuando se emitió una predicción.

### Constructor inteligente de parlays

El constructor (`/parlays`) permite elegir entre una y ocho selecciones de mercados prepartido de NFL y Premier League. El catálogo y la evaluación utilizan únicamente las cuotas, pronósticos y datos almacenados. Cuando existen capturas del proveedor más recientes que el detalle guardado, el constructor utiliza esas observaciones locales y reutiliza las estimaciones comparables. La evaluación se ejecuta en Laravel, sin consultas adicionales a API-Sports, Tavily o Gemini.

Las reglas de compatibilidad detectan contradicciones, selecciones duplicadas y líneas redundantes. Para los mercados de marcador de fútbol, se enumeran escenarios del modelo Poisson. Para NFL, se simulan marcadores utilizando la proyección de puntos y pares de errores históricos fuera de muestra del modelo avanzado, con un mínimo de 100 encuentros de validación. Las estimaciones de selecciones individuales utilizan las probabilidades guardadas; las proyecciones de jugadores están condicionadas a que participen. Entre encuentros distintos se utiliza la independencia como aproximación cuando hay estimaciones suficientes y los equipos son distintos. Si falta evidencia conjunta, el constructor lo comunica y presenta límites matemáticos cuando se conocen las probabilidades individuales.

El retorno esperado usa la cuota real introducida y las probabilidades de acierto, pérdida y devolución. Las combinaciones con posibles reembolsos parciales muestran un rango teórico bajo los escenarios de devolución de la inversión y pago completo, sujeto a las reglas reales de la casa. Las cuotas individuales siguen siendo referencias de mercado.

Las apuestas personalizadas quedan guardadas en el portafolio con su evaluación original y selecciones vinculadas a los encuentros correspondientes. Los partidos de una misma liga mantienen su categoría deportiva y las combinaciones de ambas ligas usan Multideporte. La liquidación automática actualiza los resultados de cada pierna a partir de los archivos finales, incluyendo los partidos pendientes de una combinación ya perdida. Se liquida una pérdida, un acierto completo con cuota real o una devolución total. Las devoluciones parciales requieren el resultado y retorno confirmados por la casa de apuestas.

## 9. Arquitectura y convenciones del repositorio

El stack existente es Laravel 13, PHP 8.3, Inertia 3, React 19, TypeScript, Tailwind CSS 4, Ant Design, Fortify y Wayfinder. Laravel Boost está incluido como dependencia de desarrollo. Las nuevas integraciones aprovecharán las capacidades del framework y las convenciones de `AGENTS.md`.

| Archivo o carpeta | Responsabilidad actual |
| --- | --- |
| `routes/web.php` | Rutas del resumen, detalle y otras pantallas públicas. |
| `resources/js/pages/welcome.tsx` | Resumen NFL de hoy, semana anterior y próximos siete días, tarjetas y rendimiento histórico. |
| `resources/js/pages/public/detalle/page.tsx` | Detalle NFL con resumen, comparativas, H2H, cuotas, análisis e historial. |
| `resources/js/components/layout/DashboardLayout.tsx` | Layout visual compartido de PixelStats. |
| `resources/js/components/layout/DashboardHeader.tsx` | Navegación superior de la plataforma. |
| `resources/js/components/layout/DashboardSiderbar.tsx` | Filtro y navegación lateral de deportes. |
| `resources/js/services/datosMock.tsx` | Datos simulados conservados para las pantallas deportivas aplazadas. |
| `resources/js/app.tsx` | Selección de layouts de Inertia. |
| `app/Http/Controllers`, `app/Models`, `database/migrations` | Controladores, modelos y persistencia de Laravel. |
| `app/Services/ProviderClient.php` | Clientes externos, caché y control de cuotas. |
| `app/Services/NflDataService.php` | Importación, normalización y recuperación de información de la NFL. |
| `app/Services/MatchAnalysisService.php` | Investigación web, Gemini y validación de recomendaciones contra las cuotas disponibles. |
| `app/Services/MarketEstimateService.php` | Modelo cuantitativo inicial de puntos, probabilidades y retorno teórico. |
| `app/Services/MarketRankingService.php` | Consenso de momios y clasificación de una selección breve por mercado. |
| `app/Services/PickSettlementService.php` | Liquidación de moneyline, spread, totales y parlays, y estadísticas históricas. |
| `app/Jobs/PrepareNflGame.php` | Trabajo único de preparación completa y análisis inicial del detalle. |
| `app/Jobs/RefreshViewedNflGameData.php` | Refresco deportivo del detalle abierto, sin regenerar el análisis ni los picks. |
| `app/Jobs/ForceRefreshNflGameData.php` | Consulta manual de API-Sports que omite el caché vigente y guarda los datos deportivos nuevos. |
| `config/pixelstats.php` | Configuración de proveedores, cuotas y frecuencias. |

Usar controladores y consultas Eloquent para construir las props de Inertia, servicios de Laravel para integrar proveedores y trabajos en cola para tareas costosas. Mantener los endpoints, credenciales y estrategia de refresco en configuración del backend. Usar Wayfinder para enlaces a rutas nombradas y evitar editar manualmente sus archivos generados.

Para preparar un clon nuevo del repositorio, el script `composer run setup` instala las dependencias, prepara la configuración de Laravel, ejecuta las migraciones y compila el frontend. Se deberán completar las credenciales de la sección 4 en el `.env` resultante.

### Sincronización y trabajos en segundo plano

```bash
php artisan migrate
php artisan pixelstats:sync
php artisan pixelstats:sync --season=2024
```

La sincronización normal consulta las fechas cercanas y programa la actualización de partidos ya solicitados. La importación de una temporada histórica es opcional y utiliza las temporadas accesibles del plan. Para preparar un encuentro concreto, `php artisan pixelstats:sync --game=ID` recibe el identificador interno de `nfl_games`.

Las consultas de detalle utilizan las colas de base de datos `pixelstats` para NFL y `pixelstats-football` para fútbol. Durante el desarrollo, `composer run dev` incluye Vite, Laravel, el worker y el scheduler. Si el entorno web ya está disponible por otra vía, `composer run pixelstats:work` inicia únicamente el worker y el scheduler. En producción, mantener activos los workers de ambas colas y de las colas anteriores mientras existan trabajos pendientes, por ejemplo `php artisan queue:work pixelstats --queue=pixelstats,pixelstats-football,strataz,strataz-football --timeout=300`, y las ejecuciones periódicas del scheduler mediante `php artisan schedule:run`.

Las instalaciones existentes conservan su base de datos y credenciales, sus sesiones, contadores de cuota y trabajos en espera. Los comandos `strataz:*`, el script `composer run strataz:work`, el encabezado de zona horaria anterior y las variables `STRATAZ_*` siguen disponibles como alias de compatibilidad. Al actualizar una instalación cuyo `APP_NAME` era `Strataz`, conservar el nombre de su base de datos y fijar los valores anteriores de `CACHE_PREFIX`, `SESSION_COOKIE` y `REDIS_PREFIX` si dependían del nombre de la aplicación. Configurar `PIXELSTATS_CACHE_NAMESPACE=strataz` conserva las claves de caché y contadores existentes. Las instalaciones nuevas usan `pixelstats` por defecto. Reiniciar los workers existentes con el comando actualizado para consumir los trabajos nuevos y anteriores.

### Historial de cuotas y CLV

La pestaña **Cuotas** del detalle de NFL y Premier League compara el historial por mercado, selección, línea y casa. Se conserva cada captura con la hora de consulta y la hora de actualización indicada por el proveedor. Las capturas idénticas se deduplican y las cuotas de las diferentes casas se conservan junto con los datos de los mercados vigentes.

El scheduler ejecuta `pixelstats:odds-history` cada 15 minutos y programa las consultas según las frecuencias del proveedor (seis horas para NFL y tres para fútbol), el inicio del encuentro y la cuota disponible. Busca una captura en los últimos 30 minutos y, cuando falta una referencia reciente, intenta recuperar las cuotas prepartido después del inicio.

El CLV se expresa como `(cuota registrada / cuota de cierre observada - 1) × 100`. Solo se compara el mismo encuentro, selección, línea y casa. Se necesita una captura cercana al inicio (hasta 45 minutos antes) o una recuperación histórica prepartido del proveedor dentro de siete días, con una actualización de hasta seis horas antes del inicio en NFL y tres horas en fútbol. El portafolio usa la cuota personal registrada antes del inicio y permite especificar la casa de apuestas. Si queda vacía, indica que la comparación usa la casa de referencia del pick. Los picks retrospectivos y los parlays sin precio conjunto comparable se excluyen del cálculo.

Para importar observaciones locales de nuevo, ejecutar `php artisan pixelstats:odds-history --backfill`. La opción `--recover` consulta el historial disponible de los encuentros de los últimos siete días respetando el límite de llamadas. Se puede limitar cualquiera de los procesos con `--league=nfl` o `--league=football`.

### Análisis posterior al partido

Los detalles archivados de NFL y Premier League incluyen la pestaña **Análisis posterior**. La evaluación se genera con el marcador confirmado y las estadísticas del archivo definitivo, después de liquidar las recomendaciones. Prioriza la última versión prepartido con picks y, cuando solo existen reconstrucciones retrospectivas, las identifica como ilustrativas. Compara los resultados individuales y de cada pierna del parlay, las proyecciones cuantitativas originales y los promedios recientes que estaban disponibles, y registra las estadísticas finales relevantes.

La evaluación se almacena en `post_match_review` con la versión del método, el identificador del pronóstico original, las observaciones verificables y las diferencias entre proyección y resultado. Solo las selecciones individuales prepartido con un resultado binario verificable y una probabilidad del modelo contribuyen al registro de calibración Brier. La revisión no realiza nuevas consultas externas ni ajusta automáticamente los modelos.

Para generar las evaluaciones de encuentros ya archivados, ejecutar `php artisan pixelstats:post-match-review`. La opción `--league=nfl` o `--league=football` filtra la liga. El comando `pixelstats:post-match-review --recent` se ejecuta cada hora y revisa los partidos recientes y los archivos sin evaluación. Si los datos de entrada son idénticos, se conserva la fecha de la revisión anterior.

Para procesar únicamente los trabajos encolados y salir, se puede ejecutar `php artisan queue:work pixelstats --queue=pixelstats,pixelstats-football,strataz,strataz-football --stop-when-empty --timeout=300`, sin levantar ningún servidor web.

### Verificación del proyecto

```bash
composer lint
php artisan test --compact
npm run lint:check
npm run types:check
npm run build
```

Seguir `AGENTS.md`. Durante el trabajo de los agentes, realizar pruebas y compilaciones sin levantar el servidor local ni Vite en modo servidor. Las pruebas automáticas de integraciones deben simular las respuestas externas para evitar gastar cuota y cubrir los casos de carga, caché, reintentos, errores y actualización concurrente.

## 10. Estado actual y hoja de ruta

**Estado de la primera implementación:** el resumen y detalle NFL utilizan datos persistidos de API-Sports. Están implementadas las integraciones con Gemini y Tavily, la preparación en cola, las versiones de análisis, la liquidación de mercados principales y el historial de efectividad. Las pruebas con las credenciales reales permitieron obtener encuentros actuales, cuotas, H2H, lesiones, estadísticas, anotaciones por jugador y una reconstrucción retrospectiva con tres picks y un parlay de un encuentro iniciado. El flujo previo al partido y la liquidación se prueban de forma automática con respuestas simuladas. Queda validar el historial durante varias jornadas reales, ajustar la metodología de predicción y ampliar mercados de jugadores y la evaluación de parlays conforme haya cuotas conjuntas y reglas de liquidación disponibles.

1. **Integración deportiva.** Verificar las credenciales y cobertura de API-Sports. Crear la persistencia del calendario y los equipos, la sincronización y el resumen de encuentros NFL. Acotar la navegación a la primera versión.
2. **Detalle real del partido.** Adaptar el diseño actual a la NFL, incorporar estadísticas, históricos, lesiones, contexto, cuotas y estados de carga.
3. **Investigación y análisis IA.** Integrar Tavily para investigación web y Gemini para el análisis estructurado a partir de los datos recopilados. Validar y guardar las fuentes y las versiones de las recomendaciones.
4. **Automatización y eficiencia.** Completar los trabajos programados, la caché, los bloqueos, el control de cuotas y el manejo de fallos.
5. **Medición y mejora.** Liquidar picks, consultar el historial y evaluar estadísticas reales durante varias jornadas de NFL.
6. **Expansión futura.** Tras validar la experiencia inicial, reevaluar fútbol, otros deportes, favoritos, estadísticas globales, calendario, noticias y otras posibilidades. Antes de una publicación comercial, revisar las condiciones de uso y redistribución de datos de los proveedores.

Para nuevos chats, leer primero este README y `AGENTS.md`, verificar el estado real del repositorio y continuar desde la fase que corresponda. Actualizar la hoja de ruta conforme se completen las funcionalidades.
