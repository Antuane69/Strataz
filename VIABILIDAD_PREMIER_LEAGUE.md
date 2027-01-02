# Viabilidad de la Premier League en PixelStats

**Investigación realizada el 29 de diciembre de 2026.** Alcance propuesto para una nueva sección **Fútbol**, limitada a la Premier League inglesa, con los mismos flujos de resumen, detalle, análisis previo, archivo y evaluación histórica que PixelStats ofrece para NFL.

## 1. Dictamen

La integración es técnicamente viable con Laravel, Inertia y React. API-Football, de API-Sports, ofrece la competición con ID `39`. Hay dos niveles de producto posibles.

| Modalidad | Viabilidad | Resultado esperado |
| --- | --- | --- |
| Prototipo con el plan gratuito actual | Alta para una experiencia acotada | Partidos de hoy y mañana, resultados archivados progresivamente, cuotas y lesiones por encuentro, detalle deportivo e historial de temporadas permitidas. |
| Experiencia equivalente a NFL con calendario y contexto de temporada actual completos | Alta con un plan que desbloquee esos datos | Próximos siete días desde el inicio, clasificación y estadísticas de la temporada vigente, carga histórica más eficiente, análisis de cada partido y seguimiento. |

La limitación principal del plan gratuito es el acceso a temporadas y fechas, además de la cuota. Las pruebas realizadas con la cuenta de PixelStats confirman que disponer de un endpoint y que la liga tenga cobertura no implica que el plan actual autorice todas sus consultas.

La Premier League tiene 20 clubes, 380 encuentros por temporada y un calendario que se desarrolla normalmente de agosto a mayo. Es una liga suficientemente delimitada para iniciar la expansión a fútbol sin ampliar el alcance a copas nacionales, Champions League u otras ligas. [Formato y calendario oficial 2026/27](https://www.premierleague.com/en/news/4324541/how-the-premier-league-fixture-list-is-compiled).

## 2. Cobertura y pruebas de la cuenta actual

La URL de API-Football es `https://v3.football.api-sports.io`, con autenticación `x-apisports-key`. La misma credencial que ya tiene configurada PixelStats para API-Sports respondió en ambos productos. `/status` confirmó un plan Free de 100 peticiones diarias en cada API y mostró contadores de consumo distintos para fútbol y NFL. [Información oficial de API-Football](https://api-sports.io/sports/football).

La consulta `/leagues?id=39` devolvió la temporada vigente `2026` (2026/27) y declaró cobertura para eventos, alineaciones, estadísticas de encuentros y jugadores, clasificación, lesiones, predicciones y cuotas. Las temporadas anteriores consultadas tenían cobertura de resultados y estadísticas, pero el indicador de cuotas estaba desactivado.

En los siguientes ejemplos se filtraron los partidos por `league.id = 39` cuando la API devolvió varias competiciones. La clasificación de resultados corresponde a lo observado durante la consulta y la disponibilidad de nuevos datos puede variar.

| Dato | Endpoint | Resultado en el plan Free actual |
| --- | --- | --- |
| Calendario del día | `fixtures?date=2026-12-29` | Disponible. Devolvió 3 partidos de Premier League. |
| Calendario de ayer y mañana | `fixtures?date=2026-12-28` y `fixtures?date=2026-12-30` | Disponibles. Ayer devolvió 0 partidos de esta liga y mañana 7. |
| Calendario de otros días | `fixtures?date=2026-12-27`, `2026-12-31` y `2027-01-05` | Restringido por el plan. La ventana comprobada es ayer, hoy y mañana en UTC. |
| Próximos partidos de temporada | `fixtures?league=39&season=2026&next=10` | Restringido por el plan. Añadir `league=39` sin `season` a la consulta por fecha también produjo un error. |
| Resultados, marcador, estadios y equipos por ID | `fixtures?id=1557542` | Disponible para un partido programado de 2026/27. La respuesta incluía los bloques de eventos, alineaciones, estadísticas y jugadores. |
| Detalle de un partido finalizado | `fixtures?id=1208021` | Verificado en un partido histórico. Devolvió el resultado 1–0, 16 eventos, dos alineaciones y estadísticas de los dos equipos y sus jugadores. |
| Detalle de varios partidos a la vez | `fixtures?ids=...` | Restringido por el plan tanto para un ID actual como para IDs históricos. |
| Clasificación de temporada | `standings?league=39&season=2026` | Restringida por el plan. |
| Estadísticas acumuladas del equipo | `teams/statistics?league=39&season=2026&team=...` | Restringidas por el plan. |
| Enfrentamientos directos recientes | `fixtures/headtohead?h2h=...&last=10` | Restringidos con los parámetros probados. |
| Lesiones y bajas por encuentro | `injuries?fixture=1557542` | Disponible. Se devolvieron 15 registros. |
| Cuotas previas | `odds?fixture=1557542` | Disponible. Se devolvieron 10 casas de apuestas y mercados como resultado del partido, ambos marcan y doble oportunidad, entre otros. |
| Historial de temporada | `fixtures?league=39&season=2024` | Disponible. Devolvió los 380 partidos finalizados de la temporada 2024/25. La variante con el parámetro `last` fue rechazada. |

Las pruebas confirman el acceso operativo al calendario cercano y al detalle individual. La respuesta del partido programado todavía no podía aportar estadísticas ni alineaciones definitivas. No se confirmó el cierre de un partido real de la temporada 2026/27 durante esta investigación, porque los encuentros accesibles de ayer no incluían Premier League y los de hoy aún estaban programados. Esa comprobación queda como criterio de aceptación del piloto.

La documentación del proveedor indica que el acceso gratuito por temporada en 2026 comprende los años iniciales 2022, 2023 y 2024. El histórico de 2024/25 fue probado directamente. Con una cuenta que permita la temporada vigente, se puede obtener el calendario completo por liga y temporada y, si admite `ids`, recuperar el detalle de hasta 20 partidos por petición. [Guía oficial de extracción por liga](https://www.api-football.com/news/post/how-to-get-all-data-from-a-league-with-api-football) y [consulta por lotes de encuentros](https://www.api-football.com/news/post/how-to-get-all-fixtures-data-from-one-league).

Las alineaciones suelen publicarse cerca del inicio del encuentro (aproximadamente 20 a 40 minutos antes). Las lesiones se actualizan cada cuatro horas y las cuotas previas aproximadamente cada tres horas, con una ventana de disponibilidad que depende de la competición y la casa de apuestas. El proveedor conserva cuotas previas durante siete días, por lo que PixelStats necesita persistir sus observaciones desde el momento en que las recibe. La cobertura anunciada no sustituye la validación de respuestas incompletas. [Documentación API-Football v3](https://www.api-football.com/documentation-v3).

## 3. Cuota y costos

Precios mensuales publicados en dólares estadounidenses, consultados el 29/12/2026, antes de IVA u otros impuestos aplicables.

| Plan de API-Football | Peticiones/día | Peticiones/minuto | USD/mes |
| --- | ---: | ---: | ---: |
| Free | 100 | 10 | $0 |
| Pro | 7,500 | 300 | $16 |
| Ultra | 75,000 | 450 | $26 |
| Mega | 150,000 | 900 | $36 |

La cuota deportiva se renueva a las 00:00 UTC. Los valores de pago se tomaron de la página comercial vigente, dado que algunos tutoriales anteriores del proveedor indican precios distintos. Se puede mantener el plan Free de NFL independientemente del de Football. [Precios oficiales](https://www.api-football.com/pricing), [límites por minuto](https://www.api-football.com/news/post/how-ratelimit-works) y [reinicio de cuota](https://api-sports.io/sports/football).

### Estimación del consumo de Football

Supuestos para un piloto gratuito, con caché compartida por todos los visitantes, ventana de tres días permitida y actualizaciones generales cada 15 minutos solamente mientras haya partidos activos.

| Operación | Peticiones previstas |
| --- | ---: |
| Calendario de ayer, hoy y mañana, dos consultas de cada fecha al día | 6 al día |
| Dos consultas de cuotas, una de lesiones, un detalle previo y una actualización final por partido | 5 por partido |
| Seguimiento general mediante consulta por fecha durante 3–6 horas | 12–24 al día |
| Reserva para errores, cambios e información adicional | 8–10 al día |

| Escenario | Cálculo ilustrativo | Peticiones/día |
| --- | --- | ---: |
| Sin encuentros activos | Calendario + margen para incidencias | 6–14 |
| Día con 3 encuentros | 6 + 15 + 12 + 8 | 41 |
| Día intenso con 10 encuentros | 6 + 50 + 24 + 10 | 90 |

Estas cifras son estimaciones de peticiones al proveedor, no mediciones de carga. Excluyen consultas individuales continuas durante el partido y una importación inicial masiva. Si se refresca cada uno de 10 partidos independientemente cada cinco minutos durante dos horas, se añaden 240 peticiones. La cuota gratuita requiere concentrar el seguimiento en una consulta general y priorizar cuotas previas y cierres; las visitas al resumen y a los archivos deben leer directamente la base de datos.

La importación del calendario histórico de una temporada requiere una petición. Con el plan Free, recuperar los detalles individuales de los 380 partidos requeriría hasta 380 peticiones adicionales y al menos cuatro días dedicando toda la cuota a esa tarea. Si el plan elegido habilita lotes de 20 partidos, el mismo trabajo necesita aproximadamente 19 consultas de detalle más la del calendario. Deben mantenerse márgenes para peticiones fallidas y trabajo ordinario. [Estrategia oficial de optimización](https://www.api-football.com/news/post/how-to-optimize-api-sports-calls-and-quota-usage).

El plan Pro cubre sobradamente el volumen estimado para esta única liga, además de resolver la restricción de la temporada vigente. Ultra y Mega resultarían innecesarios para el alcance inicial estimado.

### Gemini y Tavily

PixelStats limita actualmente Gemini a 30 solicitudes diarias y Tavily a 1,000 mensuales. El servicio NFL realiza tres búsquedas básicas de Tavily por análisis sin considerar reutilización de consultas cacheadas y una generación de Gemini, por lo que se puede usar la misma proporción como hipótesis inicial para fútbol.

| Escenario | Gemini | Tavily |
| --- | ---: | ---: |
| 10 partidos de fútbol, una generación por partido | 10 solicitudes | 30 créditos |
| 10 partidos, dos generaciones por partido | 20 solicitudes | 60 créditos |
| 380 partidos, una generación por partido durante la temporada | 380 solicitudes | 1,140 créditos repartidos durante la temporada |
| Un mes hipotético con 60 partidos, dos generaciones por partido | 120 solicitudes | 360 créditos |

Gemini y Tavily seguirían siendo compartidos con NFL. Conviene establecer un presupuesto por deporte, limitar las regeneraciones a cambios de evidencia significativos y reutilizar fuentes por equipo o jornada. No se necesita contratar otra suscripción de IA para el piloto si el consumo conjunto permanece dentro de los límites disponibles. Google aplica límites dependientes de proyecto y modelo; los 30 diarios citados son el límite configurado en PixelStats y no una garantía de capacidad de Google. [Límites de Gemini](https://ai.google.dev/gemini-api/docs/rate-limits). Tavily mantiene 1,000 créditos gratuitos mensuales y cobra un crédito por búsqueda básica; su opción de pago por uso publicada es $0.008 por crédito. [Créditos y precios de Tavily](https://docs.tavily.com/documentation/api-credits).

## 4. Arquitectura propuesta

La implementación actual está especializada en NFL. `NflDataService`, `MatchAnalysisService`, `MarketEstimateService`, `PickSettlementService`, las tablas `nfl_games`, `game_analyses` y `game_picks`, y los trabajos de preparación y cierre conocen estados, marcadores y mercados de fútbol americano. La incorporación de la Premier League puede aprovechar el flujo existente con persistencia y reglas propias del nuevo deporte.

### Persistencia y separación

| Elemento propuesto | Responsabilidad |
| --- | --- |
| `football_teams` | Equipos, identificador externo y datos de presentación. Claves únicas en el ámbito del proveedor. |
| `football_fixtures` | Partido, liga 39, temporada, ambos equipos, hora UTC, estado, árbitro y sede, marcador por periodos, detalle, estado de sincronización y archivo final. |
| `football_odds_snapshots` | Observaciones de mercado, selección, línea, casa, cuota decimal y hora de observación; conservar cotizaciones anteriores al inicio. |
| `football_analyses` | Versiones de análisis, modelo, fuentes, instante de generación y datos exactos usados, asociados al partido de fútbol. |
| `football_picks` | Picks individuales y combinados, selecciones, cuotas referenciadas, resultado y fecha de liquidación. Referencia exclusiva a la versión de análisis de fútbol. |

La clave del calendario debe incorporar el identificador externo y el ámbito de proveedor y competición. Las importaciones, las consultas públicas, las tareas de cierre y las búsquedas de forma e historial deben filtrar siempre `league_id = 39`. Incluso las respuestas de H2H pueden incluir partidos de copas, por lo que se deben filtrar antes de utilizarlas. Los identificadores externos de NFL y Football pertenecen a espacios independientes.

### Backend y sincronización

- Extraer de `ProviderClient` el transporte HTTP, caché, manejo de errores y control de cuotas compartidos. Configurar adaptadores `nfl` y `football` con base URL, límites, caché, bloqueo y contadores independientes. Conservar la interfaz de NFL para evitar regresiones. Respetar los encabezados de límite diario y por minuto y manejar respuestas HTTP 200 con errores de plan.
- Crear `FootballDataService`, un controlador de fútbol y un comando `pixelstats:sync-football`. Usar trabajos de cola específicos para preparar, refrescar y cerrar partidos con nombres de bloqueos propios del deporte. Programarlos independientemente cada 15 minutos y considerar una cola `pixelstats-football` para que el trabajo de ambas ligas pueda administrarse por separado.
- En Free, consultar solo las fechas autorizadas en UTC y filtrar la Premier League al guardar. En un plan que permita la temporada actual, cargar el calendario de la liga para la ventana necesaria y refrescarlo con caché. Calcular ventanas locales usando la zona horaria de sesión incorporada en el punto 6 y almacenar fechas en UTC.
- Cargar clasificación y forma reciente desde estadísticas verificadas. En Free, calcular forma y clasificación provisional únicamente si el conjunto local de resultados es suficiente; presentar la muestra disponible y su fecha. Complementar el contexto con búsquedas identificadas de Tavily. Una clasificación incompleta no debe presentarse como tabla oficial de la temporada.
- Cerca del inicio, actualizar cuotas, bajas y alineaciones según disponibilidad. Mantener versiones de cuotas y evitar que una actualización posterior al inicio altere las selecciones previamente publicadas.
- Al recibir estado `FT`, confirmar el marcador a tiempo reglamentario, los eventos y las estadísticas por ID. Archivar la información y liquidar los picks en una transacción, usando el patrón de `FinalizeNflGame`. Reintentar cierres parciales o fallidos sin evaluarlos antes de tener evidencia suficiente. Separar partidos pospuestos, interrumpidos, cancelados o adjudicados y aplicar las reglas de liquidación correspondientes; el tiempo transcurrido no acredita un resultado final.

### Interfaz y navegación

- Conservar la sección NFL en `/` y añadir **Fútbol** en la navegación lateral, con una ruta `/futbol` y detalles `/futbol/partidos/{fixture}`. Incorporar también acceso móvil porque el sidebar actual se oculta en pantallas pequeñas.
- Crear páginas Inertia en `resources/js/pages/public/futbol/*`, reutilizar el `PublicLayout` y `DashboardLayout` existentes y usar rutas nombradas de Wayfinder. Tomar en cuenta la selección de layout en `resources/js/app.tsx` para mostrar un único encabezado.
- Mantener las secciones de hoy, anteriores y próximos, así como el diseño de tarjetas. Introducir componentes de marcador de goles y estado por mitades, clasificación, estadísticas de disparos, posesión, córners y pases, goles, tarjetas, sustituciones, formaciones, jugadores y bajas cuando exista información. No reutilizar métricas de yardas ni cuartos de NFL.
- Mostrar el rendimiento histórico de picks de Premier League por separado. Compartir los componentes generales (logo, panel, estado vacío, fecha local) con NFL.

### Predicción, mercados y evaluación

La estimación actual de NFL usa una distribución normal de puntos, y su moneyline admite solo local y visitante, mientras que en fútbol el empate es un tercer resultado posible. Se propone comenzar con un modelo de goles Poisson, con localía, ataque, defensa y validación cronológica del histórico. Las estimaciones deben identificarse como modelo experimental, calibrarse y distinguirse del consenso de cuotas. [Estudio sobre modelos para resultados de fútbol](https://link.springer.com/article/10.1007/s10994-018-5741-1).

| Mercado inicial | Regla de liquidación propuesta |
| --- | --- |
| Resultado final 1X2 | Local, empate o visitante según el marcador de tiempo reglamentario. |
| Total de goles | Más/menos de una línea de medio gol, por ejemplo 2.5, según el total final. |
| Ambos equipos marcan | Sí cuando los dos anotan al menos un gol; no en cualquier otro marcador. |
| Doble oportunidad (ampliación) | Combinar dos de los tres posibles resultados, por ejemplo local o empate. |

El alcance inicial puede recomendar hasta tres picks de 1X2, total de goles y ambos marcan. Se requiere adaptar el ranking a mercados completos de tres selecciones, eliminar margen de la casa de apuestas y validar las líneas y las cuotas recibidas. Incorporar un prompt específico sobre fútbol y evidencias anteriores al inicio: goles, forma, localía, descanso, ausencias, rival, calendario y clasificación. La IA seleccionará únicamente mercados respaldados por observaciones previas válidas.

El parlay del mismo partido solo debería publicarse cuando haya selecciones compatibles y evidencia suficiente. Su cuota conjunta depende de la casa de apuestas y de la correlación. El producto de cuotas individuales no constituye una cuota conjunta verificada. Para hándicap asiático, líneas de cuarto de gol, córners, tarjetas y props de jugadores se requerirían reglas adicionales de evaluación, por lo que son ampliaciones posteriores al MVP. Las versiones retrospectivas seguirían excluidas del cálculo de efectividad.

## 5. Estimación de esfuerzo

Estimación orientativa para una persona desarrolladora familiarizada con PixelStats, con acceso a los datos requeridos. Las horas incluyen integración, pruebas automáticas y revisión, con base en la estructura actual del repositorio.

| Fase | Trabajo | Horas |
| --- | --- | ---: |
| 1. Bases, cliente, calendario y cierre | Separación de proveedores, migraciones, ruta, resumen, sincronización, archivo y pruebas de fechas | 24–32 |
| 2. Detalle y navegación | Comparativas, eventos, alineaciones, bajas, estadísticas y cuotas, escritorio/móvil | 24–32 |
| 3. Análisis y picks | Modelo inicial, mercados 1X2, total, ambos marcan, validación IA, liquidación, métricas e historial | 32–48 |
| 4. Verificación | Pruebas de errores, cuotas, concurrencia, regresión NFL y pilotaje de una jornada | 16–24 |
| **Total** | **MVP integrado** | **96–136** |

Equivale aproximadamente a 12–17 días de desarrollo a ocho horas diarias. Una primera entrega de calendario y detalle básico sin análisis avanzado sería viable en unas 3–5 jornadas. El tiempo de validación del rendimiento predictivo necesita varias jornadas reales adicionales por el calendario de la competición. La estimación presupone que existe cobertura y autorización de los datos requeridos; no incluye adquisición de derechos ni desarrollo de mercados complejos.

### Criterios de aceptación del piloto

1. Confirmar una jornada de partidos actuales y su cierre por ID, con marcador definitivo, estadísticas y eventos registrados.
2. Verificar calendarios y cortes de fecha en la zona horaria de sesión, incluidos encuentros pospuestos.
3. Comprobar que los datos y la cuota de NFL, su navegación y sus estadísticas de picks mantienen sus propios registros.
4. Probar mercados 1X2, total y ambos marcan con partidos ganados por local, visitante, empatados y resultados incompletos.
5. Medir el consumo real de API-Sports, Gemini y Tavily durante un día intenso y comprobar los reintentos y la caché.

## 6. Recomendación

Comenzar con el plan gratuito como piloto de varias jornadas. Ya permite obtener partidos actuales, cuotas y bajas, probar el detalle y desarrollar sus reglas de cierre y de picks con temporadas históricas. Mantener a NFL y Football operativamente independientes permite desplegar el segundo deporte por fases.

Para ofrecer un resumen de siete días futuros, clasificación y estadísticas de la temporada vigente y un análisis comparable al de NFL desde el primer día, el plan Pro de API-Football es la opción de referencia. El costo deportivo incremental publicado es **$16 USD mensuales antes de impuestos**, manteniendo el resto de los servicios en sus planes vigentes. La decisión de contratar quedaría en manos del propietario de PixelStats después del piloto.

Antes de una publicación comercial, confirmar los derechos de uso de datos y escudos de la competición. Las condiciones de API-Sports permiten crear aplicaciones con sus datos, pero restringen su reventa directa y establecen que las licencias de publicación o de uso comercial que correspondan deben obtenerse de los titulares. El precio de la API debe considerarse por separado del costo de tales derechos. [Condiciones de API-Sports](https://api-sports.io/terms).

Esta investigación incluye pruebas de lectura con la credencial existente y revisión de la arquitectura local. No se contrató ningún plan ni se realizó la implementación de la sección.
