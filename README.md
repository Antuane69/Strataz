# Strataz

Strataz es una plataforma de análisis deportivo orientada a personas que quieren tomar decisiones informadas sobre sus apuestas. Combina datos deportivos verificables, estadísticas comparativas e investigación contextual mediante inteligencia artificial.

El proyecto comienza con la NFL (fútbol americano). Cuando el flujo de datos, los análisis y la evaluación de los pronósticos estén bien probados durante varias jornadas, se podrá ampliar a otros deportes, especialmente fútbol.

## 1. Visión del producto

La idea nace de un proceso de investigación que hoy se realiza manualmente antes de apostar. El usuario consulta los partidos del día, compara equipos, revisa lesiones, forma reciente, estadísticas y circunstancias del encuentro, y recibe una opinión fundamentada sobre los mercados disponibles. Con esta información decide por su cuenta qué apostar en su casa de apuestas habitual.

Strataz debe facilitar ese proceso desde un solo lugar y servir tanto a quienes prefieren interpretar los datos por su cuenta como a quienes quieren consultar recomendaciones de IA.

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

Conservar la identidad visual oscura, los acentos verdes y la estructura de las pantallas existentes. Comentar las opciones de navegación, filtros de otros deportes y secciones que se aplazan. Sus implementaciones se conservan para futuras fases.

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

`php artisan strataz:sync-football` sincroniza el calendario y programa las actualizaciones y cierres de fútbol en la cola `strataz-football`. Las pantallas de NFL y Fútbol comparten el resumen, las tarjetas, los componentes de marcador y análisis. Consultar [la investigación de viabilidad](VIABILIDAD_PREMIER_LEAGUE.md) para conocer las restricciones comprobadas del plan y el alcance de las ampliaciones.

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

Las solicitudes externas deben realizarse exclusivamente desde Laravel. Mantener las claves fuera de React, de las variables `VITE_*`, de los logs y del control de versiones. No publicar claves, cuotas de consumo ni detalles internos de las cuentas en las props de Inertia.

### Cuentas de usuario y correo electrónico

Strataz utiliza Laravel Fortify para el registro, inicio y cierre de sesión, verificación de correo y recuperación de contraseña. Las rutas `/iniciar_sesion` y `/registrarme` redirigen a las pantallas reales de autenticación. El registro y restablecimiento exigen al menos 12 caracteres, mayúsculas, minúsculas, números y símbolos. Los enlaces de recuperación y verificación caducan en 60 minutos. Las preferencias de cuenta pertenecen al usuario autenticado.

En desarrollo, `MAIL_MAILER=log` permite comprobar los mensajes y sus enlaces en el registro de Laravel sin enviar correos externos. Para la entrega real, completar la configuración SMTP en `.env` con el servidor, puerto, esquema, usuario, contraseña y remitente proporcionados por el servicio de correo. Configurar `APP_URL` con el dominio público de Strataz para que los enlaces apunten a la instalación correcta. Mantener las credenciales fuera del repositorio. La validación de entrega a una bandeja de entrada queda pendiente hasta configurar dicho proveedor.

### Portafolio de apuestas

El portafolio privado (`/portafolio`) permite a las cuentas verificadas registrar apuestas personales de cualquier deporte en MXN, consultarlas por fecha, editarlas, liquidarlas o eliminarlas. Las nuevas apuestas pueden registrarse en cualquier fecha del año en curso según la zona horaria del usuario. Los registros de años anteriores conservan su historial y pueden actualizarse.

El calendario y las estadísticas agrupan las apuestas por su fecha de registro. El balance liquidado es el retorno bruto menos el importe apostado, y el ROI divide ese balance entre el importe de las apuestas liquidadas. Los aciertos consideran las apuestas ganadas y perdidas; las pendientes, anuladas y cobradas anticipadamente poseen sus propios recuentos. El presupuesto mensual opcional compara su límite con el total apostado del mes. Los importes se guardan en centavos y los registros pertenecen exclusivamente a su usuario.

La creación inicial es manual. La vinculación de apuestas personales con recomendaciones y versiones de análisis de Strataz queda como ampliación futura.

En instalaciones de PHP que carezcan de un almacén de certificados HTTPS configurado, `STRATAZ_CA_BUNDLE` permite indicar la ruta absoluta a un archivo CA de confianza. En la instalación local actual se configuró el almacén de certificados de Git para Windows. En otras instalaciones, dejarlo vacío si PHP cuenta con certificados correctamente configurados.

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

El resumen mantiene la URL `/`. El navegador comunica su zona horaria mediante la cabecera `X-Strataz-Timezone` cuando difiere de la que usa Laravel, que valida el identificador y lo conserva en la sesión. Los enlaces antiguos con `?timezone=...` se redirigen al resumen limpio.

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
- Considerar la correlación entre selecciones del parlay y las reglas de liquidación. Validar su disponibilidad y cuota conjunta con la fuente del mercado si existe.
- Cuando cambien una cuota, línea o lesión relevante, actualizar el análisis o marcar la recomendación como desactualizada, conservando la versión original.

### Estimaciones cuantitativas y selección de mercados

El modelo inicial de puntos utiliza cinco resultados deportivos verificables de la misma temporada por equipo. Estima los puntos de cada lado promediando su producción ofensiva reciente y los puntos permitidos por la defensa rival. A partir de la varianza muestral, usa una aproximación normal para calcular probabilidades de ganar, perder o recibir un push en moneyline, spread y total de puntos. La probabilidad condicional de ganar frente a una cuota excluye los pushes, y el retorno esperado por unidad utiliza `P(ganar) × (cuota − 1) − P(perder)`.

Es una estimación inicial sin calibrar, con una muestra pequeña y una aproximación de independencia entre los puntos de los equipos. Se muestra junto con el tamaño de muestra y la cuota observada. Si el plan deportivo u otra limitación impide obtener cinco resultados válidos por equipo, la estimación queda vacía. Gemini recibe este cálculo cuando está disponible y lo interpreta junto con los factores contextuales, sin convertir su opinión en un porcentaje de confianza.

El detalle público muestra un moneyline, hasta tres líneas de spread y total del mismo sentido y hasta dos jugadores distintos por mercado de jugadores. Cuando hay cuotas de resultados complementarios de varias casas, se normalizan las probabilidades implícitas para reducir el margen y se utiliza su mediana como consenso. Ese consenso ordena primero los mercados y su retorno estimado sirve como desempate; la estimación estadística de puntos se conserva aparte y no desplaza el consenso. Cuando no hay consenso, se usa la probabilidad y el retorno del modelo estadístico si cuenta con muestra suficiente, y en su ausencia la probabilidad implícita. En moneyline se muestra el lado de mayor probabilidad de consenso. Para spread y total, el pick individual de IA registrado encabeza la lista y las alternativas cercanas conservan el mismo sentido. No se presentan ambos lados de un mercado como picks principales.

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
php artisan strataz:football-history 2022 2023 2024
php artisan strataz:football-backtest
```

## 8. Evaluación histórica

Registrar cada recomendación, prepartido o retrospectiva, con su fecha, versión de análisis, mercado, selección, línea y cuota observada. Al finalizar, liquidar el resultado de cada pick y parlay con las reglas aplicables y los datos disponibles (ganado, perdido, nulo, push o pendiente de resolución).

Medir el porcentaje de aciertos, el retorno simulado con una unidad por selección, el rendimiento por tipo de mercado y el rendimiento de los parlays incluyendo ambos tipos de recomendaciones durante el desarrollo. Mostrar los resultados ganados, perdidos, push, anulados y pendientes y los recuentos de recomendaciones prepartido y retrospectivas en cada deporte. Una misma selección o combinación se contabiliza una sola vez por partido mediante su huella digital. Registrar además las estimaciones publicadas y calcular el Brier score de las probabilidades condicionales una vez alcanzadas 20 recomendaciones prepartido individuales evaluadas con estimación y resultado definitivo de victoria o derrota.

El historial completo permitirá detectar errores, mejorar la metodología y verificar la evolución del análisis. Conservar los pronósticos publicados, incluidos los erróneos. Diferenciar los resultados prospectivos de las pruebas con datos históricos y evitar el uso de información que todavía no existía cuando se emitió una predicción.

## 9. Arquitectura y convenciones del repositorio

El stack existente es Laravel 13, PHP 8.3, Inertia 3, React 19, TypeScript, Tailwind CSS 4, Ant Design, Fortify y Wayfinder. Laravel Boost está incluido como dependencia de desarrollo. Las nuevas integraciones aprovecharán las capacidades del framework y las convenciones de `AGENTS.md`.

| Archivo o carpeta | Responsabilidad actual |
| --- | --- |
| `routes/web.php` | Rutas del resumen, detalle y otras pantallas públicas. |
| `resources/js/pages/welcome.tsx` | Resumen NFL de hoy, semana anterior y próximos siete días, tarjetas y rendimiento histórico. |
| `resources/js/pages/public/detalle/page.tsx` | Detalle NFL con resumen, comparativas, H2H, cuotas, análisis e historial. |
| `resources/js/components/layout/DashboardLayout.tsx` | Layout visual compartido de Strataz. |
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
| `config/strataz.php` | Configuración de proveedores, cuotas y frecuencias. |

Usar controladores y consultas Eloquent para construir las props de Inertia, servicios de Laravel para integrar proveedores y trabajos en cola para tareas costosas. Mantener los endpoints, credenciales y estrategia de refresco en configuración del backend. Usar Wayfinder para enlaces a rutas nombradas y evitar editar manualmente sus archivos generados.

Para preparar un clon nuevo del repositorio, el script `composer run setup` instala las dependencias, prepara la configuración de Laravel, ejecuta las migraciones y compila el frontend. Se deberán completar las credenciales de la sección 4 en el `.env` resultante.

### Sincronización y trabajos en segundo plano

```bash
php artisan migrate
php artisan strataz:sync
php artisan strataz:sync --season=2024
```

La sincronización normal consulta las fechas cercanas y programa la actualización de partidos ya solicitados. La importación de una temporada histórica es opcional y utiliza las temporadas accesibles del plan. Para preparar un encuentro concreto, `php artisan strataz:sync --game=ID` recibe el identificador interno de `nfl_games`.

Las consultas de detalle utilizan las colas de base de datos `strataz` para NFL y `strataz-football` para fútbol. Durante el desarrollo, `composer run dev` incluye Vite, Laravel, el worker y el scheduler. Si el entorno web ya está disponible por otra vía, `composer run strataz:work` inicia únicamente el worker y el scheduler. En producción, mantener activos los workers para ambas colas, por ejemplo `php artisan queue:work strataz --queue=strataz,strataz-football --timeout=300`, y las ejecuciones periódicas del scheduler mediante `php artisan schedule:run`.

Para procesar únicamente los trabajos encolados y salir, se puede ejecutar `php artisan queue:work strataz --queue=strataz --stop-when-empty --timeout=300`, sin levantar ningún servidor web.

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
