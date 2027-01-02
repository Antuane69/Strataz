import { Head, Link, router, usePoll } from '@inertiajs/react';
import { Drawer, Modal, Spin, Tooltip } from 'antd';
import { ChevronDown } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { EmptyState, Panel, TeamLogo } from '@/components/nfl-ui';
import OddsHistoryPanel from '@/components/odds-history-panel';
import PostMatchReviewPanel from '@/components/post-match-review-panel';
import {
    AnalysisTab,
    EstimateInfo,
    MatchHero,
    NflPointModelPanel,
    SourceLinks,
    StatRow,
} from '@/components/sports-detail';
import { useFlashToast } from '@/hooks/use-flash-toast';
import { dateTime, marketLabel, selectionLabel } from '@/lib/nfl';
import { home } from '@/routes';
import { index as parlayIndex } from '@/routes/parlays';
import { forceRefresh as forceRefreshRoute } from '@/routes/public/detalle';
import type {
    Analysis,
    GameDetail,
    HistoricalGame,
    NflGame,
    NflWeather,
    Quote,
    PlayerQuote,
    ScoringEvent,
} from '@/types/nfl';
import type { PostMatchReview } from '@/types/post-match-review';

const featuredPlayerMarkets = [
    'Touchdowns por jugadores',
    'Yardas terrestres',
    'Yardas terrestres + yardas de recepción',
    'Acarreos',
    'Recepciones',
    'Yardas de recepción',
] as const;

type Props = {
    game: NflGame;
    detail: GameDetail | null;
    detailStatus: string;
    detailUpdatedAt: string | null;
    analysis: Analysis | null;
    postMatchReview: PostMatchReview | null;
};

const tabs = [
    'Resumen',
    'Estadísticas',
    'H2H',
    'Cuotas',
    'Análisis IA',
    'Análisis posterior',
] as const;
type Tab = (typeof tabs)[number];
const refreshProps = [
    'game',
    'detail',
    'detailStatus',
    'detailUpdatedAt',
    'analysis',
    'postMatchReview',
];

export default function Page({
    game,
    detail,
    detailStatus,
    detailUpdatedAt,
    analysis,
    postMatchReview,
}: Props) {
    useFlashToast();
    const archivedResult = game.archived && ['FT', 'AOT'].includes(game.status);
    const [activeTab, setActiveTab] = useState<Tab>('Resumen');
    const [timeline, setTimeline] = useState(false);
    const [forceRefreshing, setForceRefreshing] = useState(false);
    const forceRefreshAccepted = useRef(false);
    const busy = detailStatus === 'queued' || detailStatus === 'loading';
    const { start, stop } = usePoll(
        5000,
        { only: refreshProps },
        { autoStart: false },
    );
    const { start: startRefresh, stop: stopRefresh } = usePoll(
        300000,
        { only: refreshProps },
        { autoStart: false },
    );

    useEffect(() => {
        if (busy) {
            stopRefresh();
            start();
        } else {
            stop();

            if (game.autoRefresh) {
                startRefresh();
            } else {
                stopRefresh();
            }
        }

        return () => {
            stop();
            stopRefresh();
        };
    }, [busy, game.autoRefresh, start, stop, startRefresh, stopRefresh]);

    useEffect(() => {
        if (forceRefreshing && forceRefreshAccepted.current && !busy) {
            forceRefreshAccepted.current = false;
            setForceRefreshing(false);
        }
    }, [busy, detailUpdatedAt, forceRefreshing]);

    return (
        <>
            <Head title={game.home.name + ' vs ' + game.away.name} />
            <Modal
                open={forceRefreshing}
                centered
                closable={false}
                keyboard={false}
                maskClosable={false}
                footer={null}
                width={360}
                styles={{
                    container: {
                        backgroundColor: 'var(--color-surface)',
                        border: '1px solid color-mix(in srgb, var(--color-white) 8%, transparent)',
                    },
                    body: { color: 'var(--color-white)' },
                }}
            >
                <div className="flex flex-col items-center gap-4 py-4 text-center">
                    <Spin size="large" />
                    <p className="text-sm text-white/75">
                        Actualizando la información del partido…
                    </p>
                </div>
            </Modal>
            <div className="grid grid-cols-1 gap-5 px-5 pt-4 pb-24 lg:px-8 xl:grid-cols-[minmax(0,1fr)_340px]">
                <section className="min-w-0 space-y-5">
                    <div className="flex flex-wrap items-center gap-2 text-xs text-white/55">
                        <Link
                            href={home.url()}
                            className="hover:text-brand-400"
                        >
                            Resumen
                        </Link>
                        <span>›</span>
                        <span>Fútbol americano</span>
                        <span>›</span>
                        <span className="text-brand-400">
                            NFL {game.season}
                        </span>
                    </div>
                    <Hero game={game} scoring={detail?.scoring} />
                    <div className="flex flex-wrap justify-between gap-2 text-xs text-white/50">
                        <span>
                            {game.archived && detailUpdatedAt
                                ? 'Datos finales guardados: ' +
                                  dateTime(detailUpdatedAt)
                                : detailUpdatedAt
                                  ? 'Datos consultados: ' +
                                    dateTime(detailUpdatedAt)
                                  : 'Detalle pendiente de consulta'}
                        </span>
                        <button
                            type="button"
                            disabled={forceRefreshing || busy || game.archived}
                            onClick={() => {
                                forceRefreshAccepted.current = false;
                                setForceRefreshing(true);
                                router.post(
                                    forceRefreshRoute.url({ game: game.id }),
                                    {},
                                    {
                                        preserveScroll: true,
                                        preserveState: true,
                                        onSuccess: (page) => {
                                            forceRefreshAccepted.current = true;
                                            const status = String(
                                                page.props.detailStatus ?? '',
                                            );

                                            if (
                                                status !== 'queued' &&
                                                status !== 'loading'
                                            ) {
                                                forceRefreshAccepted.current = false;
                                                setForceRefreshing(false);
                                            }
                                        },
                                        onError: () => {
                                            forceRefreshAccepted.current = false;
                                            setForceRefreshing(false);
                                        },
                                        onCancel: () => {
                                            forceRefreshAccepted.current = false;
                                            setForceRefreshing(false);
                                        },
                                        onFinish: () => {
                                            if (!forceRefreshAccepted.current) {
                                                setForceRefreshing(false);
                                            }
                                        },
                                    },
                                );
                            }}
                            className="text-brand-400 hover:underline"
                        >
                            {game.archived
                                ? 'Partido archivado'
                                : 'Actualizar vista'}
                        </button>
                        {game.pregame && (
                            <Link
                                href={parlayIndex.url({
                                    query: { league: 'nfl', match: game.id },
                                })}
                                className="font-medium text-brand-400 hover:underline"
                            >
                                Construir parlay
                            </Link>
                        )}
                    </div>
                    {detailStatus === 'error' && (
                        <p className="rounded-xl border border-warning-500/30 bg-warning-500/5 p-4 text-sm text-warning-200">
                            La actualización se interrumpió. Conservamos la
                            información anterior y se volverá a intentar.
                        </p>
                    )}
                    {!game.archived && game.finalSyncStatus === 'partial' && (
                        <p className="rounded-xl border border-warning-500/30 bg-warning-500/5 p-4 text-sm text-warning-200">
                            Los datos finales están incompletos. Se volverán a
                            consultar antes de cerrar el partido.
                        </p>
                    )}
                    <div className="flex overflow-x-auto border-b border-white/10">
                        {tabs
                            .filter(
                                (tab) =>
                                    tab !== 'Análisis posterior' ||
                                    archivedResult,
                            )
                            .map((tab) => (
                                <button
                                    key={tab}
                                    type="button"
                                    onClick={() => setActiveTab(tab)}
                                    className={
                                        'shrink-0 border-b-2 px-4 py-3 text-sm font-semibold transition ' +
                                        (activeTab === tab
                                            ? 'border-brand-500 text-brand-400'
                                            : 'border-transparent text-white/55 hover:text-white')
                                    }
                                >
                                    {tab}
                                </button>
                            ))}
                    </div>
                    {activeTab === 'Resumen' && (
                        <div className="grid grid-cols-1 gap-5 2xl:grid-cols-2">
                            <div className="space-y-5">
                                <RecentForm
                                    game={game}
                                    detail={detail}
                                    analysis={analysis}
                                />
                                <ContextCard analysis={analysis} />
                                <Injuries game={game} detail={detail} />
                            </div>
                            <div className="space-y-5">
                                <H2H
                                    game={game}
                                    rows={detail?.h2h ?? []}
                                    onOpen={() => setTimeline(true)}
                                    brief
                                />
                                <Statistics
                                    game={game}
                                    detail={detail}
                                    analysis={analysis}
                                />
                                {detail?.point_model && (
                                    <NflPointModelPanel
                                        model={detail.point_model}
                                        game={game}
                                    />
                                )}
                            </div>
                        </div>
                    )}
                    {activeTab === 'Estadísticas' && (
                        <div className="space-y-5">
                            <Statistics
                                game={game}
                                detail={detail}
                                analysis={analysis}
                            />
                            {detail?.point_model && (
                                <NflPointModelPanel
                                    model={detail.point_model}
                                    game={game}
                                />
                            )}
                            <RecentForm
                                game={game}
                                detail={detail}
                                analysis={analysis}
                            />
                            <OddsTable game={game} detail={detail} />
                            <Injuries game={game} detail={detail} />
                        </div>
                    )}
                    {activeTab === 'H2H' && (
                        <H2H
                            game={game}
                            rows={detail?.h2h ?? []}
                            onOpen={() => setTimeline(true)}
                        />
                    )}
                    {activeTab === 'Cuotas' && (
                        <OddsHistoryPanel
                            key={game.id}
                            game={game}
                            league="nfl"
                            updatedAt={detailUpdatedAt}
                        />
                    )}
                    {activeTab === 'Análisis IA' && (
                        <AnalysisTab
                            game={game}
                            analysis={analysis}
                            busy={busy}
                        />
                    )}
                    {activeTab === 'Análisis posterior' && archivedResult && (
                        <PostMatchReviewPanel
                            game={game}
                            review={postMatchReview}
                            sport="nfl"
                        />
                    )}
                </section>
                <aside className="space-y-5">
                    <Panel
                        title={
                            analysis?.content.mode === 'retrospective'
                                ? 'Picks retrospectivos'
                                : 'Pronóstico IA'
                        }
                        className="border-brand-500/40"
                    >
                        {analysis ? (
                            <>
                                <p className="text-lg font-bold text-brand-400">
                                    {analysis.content.headline}
                                </p>
                                <p className="mt-2 text-xs text-white/45">
                                    {dateTime(analysis.generated_at)} ·{' '}
                                    {analysis.content.mode === 'retrospective'
                                        ? 'Reconstrucción de selección previa'
                                        : analysis.content.mode ===
                                            'context_only'
                                          ? 'Contexto del encuentro'
                                          : 'Análisis previo'}
                                </p>
                                <ul className="mt-4 space-y-3">
                                    {analysis.content.factors
                                        .slice(0, 3)
                                        .map((factor, index) => (
                                            <li
                                                key={index}
                                                className="flex gap-2 text-sm text-white/70"
                                            >
                                                <span className="text-brand-400">
                                                    ✓
                                                </span>
                                                {factor}
                                            </li>
                                        ))}
                                </ul>
                                <button
                                    type="button"
                                    onClick={() => setActiveTab('Análisis IA')}
                                    className="mt-5 w-full rounded-lg border border-brand-500/40 py-2 text-sm font-semibold text-brand-400"
                                >
                                    Ver análisis completo
                                </button>
                            </>
                        ) : (
                            <EmptyState>
                                {busy
                                    ? 'Investigación en preparación.'
                                    : 'Preparando el análisis del encuentro.'}
                            </EmptyState>
                        )}
                    </Panel>
                    <Panel title="Información del encuentro">
                        <Info label="Estadio" value={game.venue} />
                        <Info label="Ciudad" value={game.city} />
                        <WeatherInfo weather={detail?.weather} />
                        <Info label="Temporada" value={String(game.season)} />
                        <Info label="Fase" value={game.stage} />
                        <Info label="Semana" value={game.week} />
                        <Info
                            label="Horario"
                            value={dateTime(game.kickoff_at)}
                        />
                    </Panel>
                    <Panel
                        title="Cuotas registradas"
                        subtitle="Moneyline · Última fuente disponible"
                    >
                        {game.moneyline.length ? (
                            <div className="space-y-3">
                                {game.moneyline.map((quote) => (
                                    <QuoteRow
                                        key={quote.id}
                                        game={game}
                                        quote={quote}
                                    />
                                ))}
                            </div>
                        ) : (
                            <EmptyState>Cuotas aún no disponibles.</EmptyState>
                        )}
                        <button
                            type="button"
                            onClick={() => setActiveTab('Estadísticas')}
                            className="mt-3 text-sm font-medium text-brand-400 hover:underline"
                        >
                            Ver mercados
                        </button>
                    </Panel>
                </aside>
            </div>
            <Drawer
                title="Historial de enfrentamientos"
                open={timeline}
                onClose={() => setTimeline(false)}
                styles={{
                    body: { background: 'var(--color-surface)', color: 'var(--color-white)' },
                    header: { background: 'var(--color-surface)', color: 'var(--color-white)' },
                }}
                size="large"
            >
                <HistoryRows rows={detail?.h2h ?? []} />
            </Drawer>
        </>
    );
}

function Hero({
    game,
    scoring,
}: {
    game: NflGame;
    scoring: GameDetail['scoring'];
}) {
    return (
        <MatchHero game={game}>
            {scoring && !game.pregame && (
                <div className="mt-6 border-t border-white/5 pt-4">
                    <h3 className="mb-3 text-xs font-semibold tracking-wide text-white/60 uppercase">
                        Anotaciones
                    </h3>
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <ScoringList
                            team={game.home.name}
                            events={scoring.home ?? []}
                        />
                        <ScoringList
                            team={game.away.name}
                            events={scoring.away ?? []}
                        />
                    </div>
                </div>
            )}
        </MatchHero>
    );
}

function ScoringList({
    team,
    events,
}: {
    team: string;
    events: ScoringEvent[];
}) {
    const labels = {
        TD: 'Touchdown',
        FG: 'Gol de campo',
        SAF: 'Safety',
        XP: 'Punto extra',
        '2PT': 'Conversión de dos puntos',
    };
    const quarters: Record<string, string> = {
        First: '1C',
        Second: '2C',
        Third: '3C',
        Fourth: '4C',
        Overtime: 'TE',
    };

    return (
        <div className="rounded-xl border border-white/5 bg-white/[0.025] p-3">
            <h4 className="mb-3 text-sm font-semibold text-white/80">{team}</h4>
            {events.length ? (
                <div className="space-y-3">
                    {events.map((event, index) => (
                        <div
                            key={index}
                            className="flex items-start gap-2 border-b border-white/5 pb-2 last:border-0 last:pb-0"
                        >
                            <span
                                className="shrink-0 rounded-md bg-brand-500/10 px-2 py-1 text-xs font-bold text-brand-400"
                                title={labels[event.type]}
                            >
                                {event.type === 'SAF' ? 'Safety' : event.type}
                            </span>
                            <div className="min-w-0 flex-1">
                                <p className="text-sm font-medium">
                                    {event.player ?? labels[event.type]}
                                </p>
                                <p className="text-xs text-white/45">
                                    {event.quarter
                                        ? (quarters[event.quarter] ??
                                          event.quarter)
                                        : ''}{' '}
                                    {event.minute ?? ''} · {event.comment}
                                </p>
                            </div>
                            <span className="shrink-0 text-xs font-semibold text-brand-400">
                                +{event.points}
                            </span>
                        </div>
                    ))}
                </div>
            ) : (
                <p className="text-xs text-white/45">
                    Sin anotaciones registradas.
                </p>
            )}
        </div>
    );
}

function WeatherInfo({ weather }: { weather?: NflWeather }) {
    const roofs = {
        outdoor: 'Campo al aire libre',
        fixed: 'Techo fijo',
        retractable: 'Techo retráctil · estado por confirmar',
        covered_open_sides: 'Techo fijo · laterales abiertos',
        unknown: 'Por confirmar',
    };
    const forecast = weather?.forecast;
    const code = forecast?.weather_code;
    const conditionsByCode: Record<number, string> = {
        0: 'Despejado',
        1: 'Mayormente despejado',
        2: 'Parcialmente nublado',
        3: 'Cubierto',
        45: 'Niebla',
        48: 'Niebla',
        51: 'Llovizna',
        53: 'Llovizna',
        55: 'Llovizna',
        56: 'Llovizna helada',
        57: 'Llovizna helada',
        61: 'Lluvia',
        63: 'Lluvia',
        65: 'Lluvia intensa',
        66: 'Lluvia helada',
        67: 'Lluvia helada',
        71: 'Nieve',
        73: 'Nieve',
        75: 'Nevada intensa',
        77: 'Cinarra',
        80: 'Chubascos',
        81: 'Chubascos',
        82: 'Chubascos intensos',
        85: 'Chubascos de nieve',
        86: 'Chubascos de nieve',
        95: 'Tormenta',
        96: 'Tormenta con granizo',
        99: 'Tormenta con granizo',
    };
    const conditions = code == null ? null : conditionsByCode[code];
    const directions = ['N', 'NE', 'E', 'SE', 'S', 'SO', 'O', 'NO'];
    const direction =
        forecast?.wind_direction == null
            ? ''
            : ' ' + directions[Math.round(forecast.wind_direction / 45) % 8];

    return (
        <>
            <Info
                label="Cobertura del estadio"
                value={roofs[weather?.roof ?? 'unknown']}
            />
            {forecast ? (
                <>
                    <Info
                        label="Clima exterior previsto"
                        value={[
                            conditions,
                            forecast.temperature_c == null
                                ? null
                                : forecast.temperature_c + ' °C',
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    />
                    <Info
                        label="Viento"
                        value={
                            forecast.wind_kmh == null
                                ? null
                                : forecast.wind_kmh + ' km/h' + direction
                        }
                    />
                    <Info
                        label="Ráfagas"
                        value={
                            forecast.wind_gust_kmh == null
                                ? null
                                : forecast.wind_gust_kmh + ' km/h'
                        }
                    />
                    <Info
                        label="Prob. de precipitación"
                        value={
                            forecast.precipitation_probability == null
                                ? null
                                : forecast.precipitation_probability + '%'
                        }
                    />
                    <p className="mb-2 py-2 text-xs text-white/45">
                        Pronóstico para {dateTime(forecast.time)} ·{' '}
                        <a
                            href="https://open-meteo.com/"
                            target="_blank"
                            rel="noreferrer"
                            className="text-brand-400 hover:underline"
                        >
                            Open-Meteo
                        </a>
                        <br />
                        Actualizado {dateTime(forecast.observed_at)}
                    </p>
                </>
            ) : (
                <Info
                    label="Clima exterior previsto"
                    value="Sin pronóstico registrado"
                />
            )}
        </>
    );
}

function Info({ label, value }: { label: string; value: string | null }) {
    return (
        <div className="flex justify-between gap-3 border-b border-white/5 py-3 text-sm">
            <span className="text-white/45">{label}</span>
            <span className="text-right">{value ?? '—'}</span>
        </div>
    );
}

function RecentForm({
    game,
    detail,
    analysis,
}: {
    game: NflGame;
    detail: GameDetail | null;
    analysis: Analysis | null;
}) {
    return (
        <Panel
            title="Forma reciente"
            subtitle="Hasta cinco encuentros anteriores al partido"
        >
            <div className="space-y-5">
                {(['home', 'away'] as const).map((side) => {
                    const form = detail?.form?.[side];
                    const rows = detail?.recent?.[side] ?? [];
                    const researched =
                        analysis?.content.recent_games.filter(
                            (row) => row.team === side,
                        ) ?? [];

                    return (
                        <div
                            key={side}
                            className="rounded-xl border border-white/5 bg-white/[0.02] p-3"
                        >
                            <div className="flex items-center gap-3">
                                <TeamLogo team={game[side]} size="h-9 w-9" />
                                <p className="font-semibold">
                                    {game[side].name}
                                </p>
                            </div>
                            {form && form.sample > 0 ? (
                                <>
                                    <div className="my-4 flex gap-1.5">
                                        {form.results.map((result, index) => (
                                            <span
                                                key={index}
                                                className={
                                                    'grid h-7 w-7 place-items-center rounded-md text-xs font-bold ' +
                                                    (result === 'W'
                                                        ? 'bg-brand-500/15 text-brand-400'
                                                        : result === 'L'
                                                          ? 'bg-danger-500/15 text-danger-300'
                                                          : 'bg-white/10 text-white/70')
                                                }
                                            >
                                                {result === 'W'
                                                    ? 'V'
                                                    : result === 'L'
                                                      ? 'D'
                                                      : 'E'}
                                            </span>
                                        ))}
                                    </div>
                                    <div className="mb-3 grid grid-cols-2 gap-3 text-sm">
                                        <div>
                                            <p className="text-xs text-white/45">
                                                Puntos a favor
                                            </p>
                                            <p className="text-xl font-bold">
                                                {form.points_for}
                                            </p>
                                        </div>
                                        <div>
                                            <p className="text-xs text-white/45">
                                                Puntos en contra
                                            </p>
                                            <p className="text-xl font-bold">
                                                {form.points_against}
                                            </p>
                                        </div>
                                    </div>
                                    <p className="mb-2 text-xs text-white/45">
                                        Muestra: {form.sample} partidos de
                                        API-Sports.
                                    </p>
                                    <HistoryRows rows={rows} />
                                </>
                            ) : (
                                <EmptyState>
                                    Historial de temporada no disponible en los
                                    datos deportivos.
                                </EmptyState>
                            )}
                            {researched.length > 0 && (
                                <div className="mt-4 space-y-2">
                                    <p className="text-xs font-semibold text-brand-400 uppercase">
                                        Resultados encontrados en fuentes web
                                    </p>
                                    {researched.map((row, index) => (
                                        <div
                                            key={index}
                                            className="border-b border-white/5 pb-2 text-sm"
                                        >
                                            <div className="flex justify-between gap-3">
                                                <span>
                                                    {row.opponent} · {row.date}
                                                </span>
                                                <strong>
                                                    {row.points_for} –{' '}
                                                    {row.points_against}
                                                </strong>
                                            </div>
                                            <SourceLinks
                                                refs={row.source_refs}
                                                sources={
                                                    analysis?.sources ?? []
                                                }
                                            />
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    );
                })}
            </div>
        </Panel>
    );
}

function Statistics({
    game,
    detail,
    analysis,
}: {
    game: NflGame;
    detail: GameDetail | null;
    analysis: Analysis | null;
}) {
    return (
        <Panel title="Estadísticas principales" subtitle="Local / Visitante">
            <div className="mb-3 flex items-center justify-between gap-3 text-xs text-white/60">
                <span>{game.home.name}</span>
                <span className="text-right">{game.away.name}</span>
            </div>
            {detail?.game_stats?.length ? (
                <div className="space-y-3">
                    {detail.game_stats.map((stat) => (
                        <StatRow key={stat.label} stat={stat} />
                    ))}
                </div>
            ) : (
                <EmptyState>
                    Las estadísticas del partido estarán disponibles cuando se
                    registren jugadas.
                </EmptyState>
            )}
            {analysis?.content.comparisons.length ? (
                <div className="mt-5 space-y-3">
                    <p className="text-xs font-semibold text-brand-400 uppercase">
                        Comparativa previa · Fuentes web y datos deportivos
                    </p>
                    {analysis.content.comparisons.map((row, index) => (
                        <div
                            key={index}
                            className="rounded-lg border border-white/5 p-3"
                        >
                            <StatRow stat={row} />
                            <p className="mt-1 text-center text-xs text-white/40">
                                {row.period}
                            </p>
                            <SourceLinks
                                refs={row.source_refs}
                                sources={analysis.sources}
                            />
                        </div>
                    ))}
                </div>
            ) : null}
            {detail?.standings &&
                (detail.standings.home || detail.standings.away) && (
                    <div className="mt-4">
                        <StatRow
                            stat={{
                                label: 'Victorias de temporada',
                                home: detail.standings.home?.won ?? null,
                                away: detail.standings.away?.won ?? null,
                            }}
                        />
                        <StatRow
                            stat={{
                                label: 'Derrotas',
                                home: detail.standings.home?.lost ?? null,
                                away: detail.standings.away?.lost ?? null,
                            }}
                        />
                    </div>
                )}
        </Panel>
    );
}

function H2H({
    game,
    rows,
    onOpen,
    brief = false,
}: {
    game: NflGame;
    rows: HistoricalGame[];
    onOpen: () => void;
    brief?: boolean;
}) {
    const homeWins = rows.filter((row) =>
        row.home_score > row.away_score
            ? row.home_id === game.home.id
            : row.away_score > row.home_score && row.away_id === game.home.id,
    ).length;
    const awayWins = rows.filter((row) =>
        row.home_score > row.away_score
            ? row.home_id === game.away.id
            : row.away_score > row.home_score && row.away_id === game.away.id,
    ).length;

    return (
        <Panel
            title="Enfrentamientos directos"
            subtitle={'H2H · ' + rows.length + ' encuentros disponibles'}
        >
            {rows.length ? (
                <>
                    <div className="mb-5 grid grid-cols-3 gap-3 text-center">
                        <div>
                            <TeamLogo team={game.home} size="mx-auto h-9 w-9" />
                            <p className="mt-2 text-2xl font-bold text-brand-400">
                                {homeWins}
                            </p>
                            <p className="text-xs text-white/50">Victorias</p>
                        </div>
                        <div>
                            <p className="mt-11 text-xl font-bold">
                                {rows.length - homeWins - awayWins}
                            </p>
                            <p className="text-xs text-white/50">Empates</p>
                        </div>
                        <div>
                            <TeamLogo team={game.away} size="mx-auto h-9 w-9" />
                            <p className="mt-2 text-2xl font-bold">
                                {awayWins}
                            </p>
                            <p className="text-xs text-white/50">Victorias</p>
                        </div>
                    </div>
                    <HistoryRows rows={brief ? rows.slice(0, 3) : rows} />
                    <button
                        type="button"
                        onClick={onOpen}
                        className="mt-4 w-full rounded-lg border border-brand-500/30 py-2 text-sm font-semibold text-brand-400"
                    >
                        Ver historial
                    </button>
                </>
            ) : (
                <EmptyState>
                    No hay enfrentamientos disponibles para comparar.
                </EmptyState>
            )}
        </Panel>
    );
}

function HistoryRows({ rows }: { rows: HistoricalGame[] }) {
    return rows.length > 0 ? (
        <div className="divide-y divide-white/5">
            {rows.map((row) => (
                <div key={row.id} className="py-3 text-sm">
                    <div className="mb-1 text-xs text-white/45">
                        {dateTime(row.kickoff_at)}
                    </div>
                    <div className="grid grid-cols-[1fr_auto_1fr] items-center gap-2">
                        <span>{row.home}</span>
                        <strong className="rounded-md bg-white/5 px-2 py-1 text-brand-400">
                            {row.home_score} – {row.away_score}
                        </strong>
                        <span className="text-right">{row.away}</span>
                    </div>
                </div>
            ))}
        </div>
    ) : (
        <EmptyState>Sin resultados disponibles.</EmptyState>
    );
}

function ContextCard({ analysis }: { analysis: Analysis | null }) {
    return (
        <Panel
            title="Contexto del partido"
            subtitle="Clima, descanso, clasificación y motivación"
        >
            {analysis?.content.context.length ? (
                <div className="space-y-4">
                    {analysis.content.context.map((item, index) => (
                        <div key={index}>
                            <h3 className="font-semibold text-brand-400">
                                {item.title}
                            </h3>
                            <p className="mt-1 text-sm leading-6 text-white/70">
                                {item.text}
                            </p>
                            <SourceLinks
                                refs={item.source_refs}
                                sources={analysis.sources}
                            />
                        </div>
                    ))}
                </div>
            ) : (
                <EmptyState>
                    No hay investigación contextual disponible todavía.
                </EmptyState>
            )}
        </Panel>
    );
}

function Injuries({
    game,
    detail,
}: {
    game: NflGame;
    detail: GameDetail | null;
}) {
    return (
        <Panel
            title="Lesiones y disponibilidad"
            subtitle="Reportes de cada equipo"
        >
            <div className="space-y-3">
                {(['home', 'away'] as const).map((side) => {
                    const injuries = detail?.injuries?.[side];

                    return (
                        <details
                            key={side}
                            className="group rounded-xl border border-white/5 bg-white/[0.025]"
                        >
                            <summary className="flex cursor-pointer list-none items-center justify-between gap-3 p-3 [&::-webkit-details-marker]:hidden">
                                <div className="flex items-center gap-2">
                                    <TeamLogo
                                        team={game[side]}
                                        size="h-8 w-8"
                                    />
                                    <span className="font-semibold">
                                        {game[side].name}
                                    </span>
                                </div>
                                <div className="flex items-center gap-2 text-white/50">
                                    <span className="text-xs">
                                        {injuries?.length ?? '—'}
                                    </span>
                                    <ChevronDown className="h-4 w-4 transition-transform group-open:rotate-180" />
                                </div>
                            </summary>
                            <div className="border-t border-white/5 px-3 py-2">
                                {injuries?.length ? (
                                    <div className="divide-y divide-white/5">
                                        {injuries.map((injury, index) => (
                                            <div
                                                key={index}
                                                className="py-2 text-sm"
                                            >
                                                <div className="flex items-start justify-between gap-2">
                                                    <span>{injury.name}</span>
                                                    <Tooltip
                                                        title={injuryMeaning(
                                                            injury.status,
                                                            injury.description,
                                                        )}
                                                        trigger={[
                                                            'hover',
                                                            'focus',
                                                        ]}
                                                    >
                                                        <span
                                                            tabIndex={0}
                                                            className="cursor-help rounded-md bg-warning-500/10 px-2 py-0.5 text-xs font-semibold text-warning-300"
                                                        >
                                                            {injury.status ??
                                                                '—'}
                                                        </span>
                                                    </Tooltip>
                                                </div>
                                                <p className="mt-1 text-xs text-white/45">
                                                    {injury.date} ·{' '}
                                                    {injury.description}
                                                </p>
                                            </div>
                                        ))}
                                    </div>
                                ) : (
                                    <EmptyState>
                                        Sin reportes registrados.
                                    </EmptyState>
                                )}
                            </div>
                        </details>
                    );
                })}
            </div>
        </Panel>
    );
}

function injuryMeaning(
    status: string | null,
    description: string | null,
): string {
    const code = (status ?? '').toUpperCase().replace(/[^A-Z]/g, '');
    const labels: Record<string, string> = {
        IL: 'Lista de jugadores lesionados.',
        IR: 'Reserva de lesionados (Injured Reserve).',
        NFI: 'Lesión o enfermedad ajena a las actividades de fútbol americano (Non-Football Injury/Illness).',
        NFILL: 'Enfermedad ajena a las actividades de fútbol americano.',
        PUP: 'Jugador que no está físicamente capacitado para participar.',
        Q: 'Cuestionable: su participación es incierta.',
        QUESTIONABLE: 'Cuestionable: su participación es incierta.',
        D: 'Dudoso: participación poco probable.',
        DOUBTFUL: 'Dudoso: participación poco probable.',
        O: 'Descartado para jugar.',
        OUT: 'Descartado para jugar.',
        DNP: 'No participó.',
        SUSP: 'Suspendido.',
        FP: 'Participación completa en la práctica.',
        LP: 'Participación limitada en la práctica.',
    };

    return [
        labels[code] ??
            (status
                ? 'Estado del reporte: ' + status
                : 'Reporte de disponibilidad'),
        description,
    ]
        .filter(Boolean)
        .join(' ');
}
function QuoteRow({ game, quote }: { game: NflGame; quote: Quote }) {
    return (
        <div className="flex items-start justify-between gap-2 border-b border-white/5 pb-2">
            <div>
                <p className="text-sm">
                    {selectionLabel(game, quote.selection, quote.line)}
                </p>
                <p className="text-xs text-white/45">
                    {quote.bookmaker} · {dateTime(quote.observed_at)}
                </p>
                {quote.estimate && (
                    <EstimateInfo estimate={quote.estimate} odds={quote.odds} />
                )}
            </div>
            <span className="font-bold text-brand-400">
                {quote.odds.toFixed(2)}
            </span>
        </div>
    );
}

function OddsTable({
    game,
    detail,
}: {
    game: NflGame;
    detail: GameDetail | null;
}) {
    const quotes = detail?.odds?.markets ?? [];
    const players = detail?.odds?.player ?? [];
    const featuredMarkets = new Set<string>(featuredPlayerMarkets);
    const playerMarkets = [
        ...featuredPlayerMarkets,
        ...new Set(
            players
                .map((quote) => quote.market)
                .filter((market) => !featuredMarkets.has(market)),
        ),
    ];

    return (
        <Panel
            title="Mercados y cuotas"
            subtitle="Cuotas de equipos y jugadores con prioridad para picks recomendados por PixelStats"
        >
            <div className="space-y-5">
                {!quotes.length && !players.length && (
                    <EmptyState>
                        Sin cuotas registradas para este partido.
                    </EmptyState>
                )}
                {['moneyline', 'spread', 'total'].map((market) => {
                    const marketQuotes = quotes
                        .filter((quote) => quote.market === market)
                        .slice(0, 3);

                    if (!marketQuotes.length) {
                        return null;
                    }

                    return (
                        <div key={market}>
                            <h3 className="mb-3 text-sm font-bold text-brand-400">
                                {marketLabel(market)}
                            </h3>
                            <div className="space-y-2">
                                {marketQuotes.map((quote, index) => (
                                    <RankedQuote
                                        key={quote.id}
                                        quote={quote}
                                        label={selectionLabel(
                                            game,
                                            quote.selection,
                                            quote.line,
                                        )}
                                        position={index + 1}
                                    />
                                ))}
                            </div>
                        </div>
                    );
                })}
                <div className="space-y-4">
                    <h3 className="font-semibold">Mercados de jugadores</h3>
                    {playerMarkets.map((market) => {
                        const marketQuotes = players
                            .filter((quote) => quote.market === market)
                            .slice(0, 2);

                        return (
                            <div key={market}>
                                <h4 className="mb-2 text-xs font-semibold text-white/70">
                                    {marketLabel(market)}
                                </h4>
                                {marketQuotes.length ? (
                                    <div className="space-y-2">
                                        {marketQuotes.map((quote, index) => (
                                            <RankedQuote
                                                key={
                                                    quote.id ??
                                                    quote.selection + index
                                                }
                                                quote={quote}
                                                label={selectionLabel(
                                                    game,
                                                    quote.selection,
                                                    quote.line ?? null,
                                                    quote,
                                                )}
                                                position={index + 1}
                                            />
                                        ))}
                                    </div>
                                ) : (
                                    <p className="rounded-lg border border-white/5 px-3 py-2 text-xs text-white/40">
                                        El proveedor aún no ha publicado cuotas
                                        identificables para este mercado.
                                    </p>
                                )}
                            </div>
                        );
                    })}
                </div>
            </div>
        </Panel>
    );
}

function RankedQuote({
    quote,
    label,
    position,
}: {
    quote: Quote | PlayerQuote;
    label: string;
    position: number;
}) {
    const rank = quote.ranking;
    const probability = rank?.probability ?? 1 / quote.odds;
    const method =
        rank?.method === 'statistical'
            ? 'Modelo estadístico'
            : rank?.method === 'market'
              ? (quote.market_estimate?.bookmakers ?? 0) > 1
                  ? 'Consenso de mercado'
                  : 'Probabilidad ajustada'
              : 'Probabilidad implícita';
    const estimatedReturn = rank?.expected_return;

    return (
        <div className="flex items-start gap-3 rounded-xl border border-white/5 bg-white/[0.025] p-3">
            <span className="grid h-7 w-7 shrink-0 place-items-center rounded-lg bg-brand-500/15 text-xs font-bold text-brand-400">
                {position}
            </span>
            <div className="min-w-0 flex-1">
                <p className="text-sm font-semibold text-white">{label}</p>
                {quote.recommended && (
                    <span className="mt-1 inline-flex rounded-md border border-brand-500/30 bg-brand-500/10 px-2 py-1 text-xs font-semibold text-brand-400">
                        Pick IA{quote.archived ? ' · cuota registrada' : ''}
                    </span>
                )}
                <p className="mt-1 text-xs text-white/45">
                    {quote.bookmaker} · {dateTime(quote.observed_at)}
                </p>
                <div className="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs">
                    <span className="text-white/60">
                        {method}: {(probability * 100).toFixed(1)}%
                    </span>
                    {estimatedReturn != null && (
                        <span
                            className={
                                estimatedReturn >= 0
                                    ? 'font-semibold text-brand-400'
                                    : 'text-danger-300'
                            }
                        >
                            Retorno estimado: {estimatedReturn > 0 ? '+' : ''}
                            {(estimatedReturn * 100).toFixed(1)}%
                        </span>
                    )}
                </div>
                {quote.estimate && (
                    <EstimateInfo estimate={quote.estimate} odds={quote.odds} />
                )}
                {quote.comparison_estimate?.conditional_win_probability !=
                    null && (
                    <p className="mt-1 text-xs text-white/45">
                        Modelo de cinco partidos ·{' '}
                        {(
                            quote.comparison_estimate
                                .conditional_win_probability * 100
                        ).toFixed(1)}
                        % sin push
                    </p>
                )}
            </div>
            <div className="shrink-0 text-right">
                <p className="text-xs text-white/45">Momio</p>
                <p className="font-bold text-brand-400">
                    {quote.odds.toFixed(2)}
                </p>
            </div>
        </div>
    );
}
