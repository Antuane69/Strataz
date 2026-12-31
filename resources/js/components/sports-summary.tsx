import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import DashboardLayout from '@/components/layout/DashboardLayout';
import {
    EmptyState,
    Panel,
    PickOutcomeTag,
    TeamLogo,
} from '@/components/nfl-ui';
import { signedPercent } from '@/components/price-comparison';
import {
    dateLabel,
    dateTime,
    marketLabel,
    matchTime,
    statusLabel,
} from '@/lib/nfl';
import { home } from '@/routes';
import {
    index as footballIndex,
    show as footballShow,
} from '@/routes/football';
import { detalle } from '@/routes/public';
import type { SportsGame, PerformanceHistory } from '@/types/nfl';

export type SportsSummaryProps = {
    matches: SportsGame[];
    previousMatches: SportsGame[];
    upcoming: SportsGame[];
    today: string;
    timezone: string;
    performance: PerformanceHistory;
    calendarUpdatedAt: string | null;
};

export default function SportsSummary({
    sport,
    matches,
    previousMatches,
    upcoming,
    today,
    timezone,
    performance,
    calendarUpdatedAt,
}: SportsSummaryProps & { sport: 'nfl' | 'football' }) {
    const football = sport === 'football';
    const league = football ? 'Premier League' : 'NFL';
    const summaryUrl = football ? footballIndex.url() : home.url();
    const requestedTimezone = useRef<string | null>(null);

    useEffect(() => {
        const localZone = Intl.DateTimeFormat().resolvedOptions().timeZone;

        if (localZone === timezone) {
            requestedTimezone.current = null;
        } else if (localZone && requestedTimezone.current !== localZone) {
            requestedTimezone.current = localZone;
            router.get(
                summaryUrl,
                {},
                {
                    headers: { 'X-Strataz-Timezone': localZone },
                    replace: true,
                    preserveScroll: true,
                    preserveState: true,
                },
            );
        }
    }, [timezone, summaryUrl]);

    return (
        <>
            <Head title={'Resumen ' + league} />
            <DashboardLayout sportsCount={matches.length}>
                <div className="grid grid-cols-1 gap-5 px-5 pt-5 pb-24 xl:grid-cols-[minmax(0,1fr)_340px]">
                    <section className="min-w-0 space-y-5">
                        <div className="flex flex-wrap items-end justify-between gap-4">
                            <div>
                                <p className="mb-1 text-sm font-semibold text-green-400">
                                    {football
                                        ? 'Premier League · Fútbol'
                                        : 'NFL · Fútbol americano'}
                                </p>
                                <h1 className="text-2xl font-bold">Resumen</h1>
                                <p className="mt-1 text-sm text-white/55">
                                    {dateLabel(today)}
                                </p>
                            </div>
                        </div>
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="flex items-center gap-3 font-bold tracking-wide uppercase">
                                <span className="h-5 w-1 rounded-full bg-green-500" />{' '}
                                Partidos del día{' '}
                                <span className="text-sm font-normal text-white/45">
                                    ({matches.length})
                                </span>
                            </h2>
                            {calendarUpdatedAt && (
                                <p className="text-xs text-white/45">
                                    Consulta:{' '}
                                    {dateTime(calendarUpdatedAt, timezone)}
                                </p>
                            )}
                        </div>
                        {matches.length > 0 ? (
                            <div className="grid grid-cols-1 gap-4 md:grid-cols-2 2xl:grid-cols-3">
                                {matches.map((match) => (
                                    <MatchCard
                                        key={match.id}
                                        game={match}
                                        sport={sport}
                                        timezone={timezone}
                                    />
                                ))}
                            </div>
                        ) : (
                            <EmptyState>
                                No hay encuentros disponibles para hoy.
                            </EmptyState>
                        )}
                        <section className="space-y-5">
                            <h2 className="flex items-center gap-3 font-bold tracking-wide uppercase">
                                <span className="h-5 w-1 shrink-0 rounded-full bg-green-500" />
                                Partidos de la semana anterior{' '}
                                <span className="text-sm font-normal text-white/45">
                                    ({previousMatches.length})
                                </span>
                            </h2>
                            {previousMatches.length > 0 ? (
                                <div className="grid grid-cols-1 gap-4 md:grid-cols-2 2xl:grid-cols-3">
                                    {previousMatches.map((match) => (
                                        <MatchCard
                                            key={match.id}
                                            game={match}
                                            sport={sport}
                                            timezone={timezone}
                                            historical
                                        />
                                    ))}
                                </div>
                            ) : (
                                <Panel title="Sin partidos anteriores">
                                    <EmptyState>
                                        No hay partidos finalizados archivados
                                        en este período.
                                    </EmptyState>
                                </Panel>
                            )}
                        </section>
                        <Panel
                            title="Próximos encuentros"
                            subtitle={
                                football ? 'Mañana' : 'Próximos siete días'
                            }
                        >
                            {upcoming.length ? (
                                <div className="divide-y divide-white/5">
                                    {upcoming.map((match) => (
                                        <Link
                                            key={match.id}
                                            href={
                                                football
                                                    ? footballShow.url(match.id)
                                                    : detalle.url(match.id)
                                            }
                                            className="flex items-center gap-3 py-3 text-white/85 hover:text-green-400"
                                        >
                                            <TeamLogo
                                                team={match.home}
                                                sport={sport}
                                                size="h-9 w-9"
                                            />
                                            <TeamLogo
                                                team={match.away}
                                                sport={sport}
                                                size="h-9 w-9"
                                            />
                                            <div className="min-w-0 flex-1">
                                                <p className="font-semibold">
                                                    {match.home.name} vs{' '}
                                                    {match.away.name}
                                                </p>
                                                <p className="text-xs text-white/45">
                                                    {match.week} ·{' '}
                                                    {match.venue ??
                                                        'Sede por confirmar'}
                                                </p>
                                            </div>
                                            <span className="text-right text-xs text-green-400">
                                                {dateTime(
                                                    match.kickoff_at,
                                                    timezone,
                                                )}
                                            </span>
                                        </Link>
                                    ))}
                                </div>
                            ) : (
                                <EmptyState>
                                    No hay próximos encuentros disponibles.
                                </EmptyState>
                            )}
                        </Panel>
                    </section>
                    <aside className="space-y-5">
                        <Panel
                            title="Picks IA"
                            subtitle="Historial de recomendaciones · desarrollo"
                            className="border-green-500/40"
                        >
                            <div className="grid grid-cols-2 gap-3">
                                <Metric
                                    label="Aciertos"
                                    value={
                                        performance.all.accuracy === null
                                            ? '—'
                                            : performance.all.accuracy + '%'
                                    }
                                />
                                <Metric
                                    label="Evaluados"
                                    value={String(
                                        performance.all.won +
                                            performance.all.lost +
                                            performance.all.push +
                                            performance.all.void,
                                    )}
                                />
                                <Metric
                                    label="ROI simulado"
                                    value={
                                        performance.all.roi === null
                                            ? '—'
                                            : performance.all.roi + '%'
                                    }
                                />
                                <Metric
                                    label="Pendientes"
                                    value={String(performance.all.pending)}
                                />
                                <Metric
                                    label="Ganados"
                                    value={String(performance.all.won)}
                                />
                                <Metric
                                    label="Perdidos"
                                    value={String(performance.all.lost)}
                                    color="text-red-400"
                                />
                                <Metric
                                    label="Push"
                                    value={String(performance.all.push)}
                                    color="text-white/80"
                                />
                                <Metric
                                    label="Anulados"
                                    value={String(performance.all.void)}
                                    color="text-white/65"
                                />
                            </div>
                            <p className="mt-4 text-xs leading-5 text-white/60">
                                {performance.all.pregame} prepartido ·{' '}
                                {performance.all.retrospective} retrospectivos ·{' '}
                                {performance.all.total} en total.
                            </p>
                            <p className="mt-4 text-xs leading-5 text-white/45">
                                Incluye resultados retrospectivos. Cada
                                selección o combinación única cuenta una vez por
                                partido. Retorno de una unidad por recomendación
                                con cuota registrada. {performance.all.quoted}{' '}
                                con cuota liquidada.
                            </p>
                            <p className="mt-3 rounded-lg border border-white/10 p-3 text-xs text-white/65">
                                CLV promedio{' '}
                                <strong className="text-white">
                                    {performance.all.clv_average == null
                                        ? '—'
                                        : signedPercent(
                                              performance.all.clv_average,
                                          )}
                                </strong>
                                <br />
                                {performance.all.clv_positive} positivos de{' '}
                                {performance.all.clv_count} picks con cierre
                                comparable.
                            </p>
                            {performance.all.calibration_count > 0 && (
                                <p className="mt-2 text-xs text-white/45">
                                    Pronósticos cuantitativos prepartido
                                    evaluados:{' '}
                                    {performance.all.calibration_count}.{' '}
                                    {performance.all.brier !== null
                                        ? 'Brier: ' + performance.all.brier
                                        : 'Muestra de calibración en formación.'}
                                </p>
                            )}
                            {performance.from && performance.to && (
                                <p className="mt-2 text-xs text-white/45">
                                    {dateTime(performance.from, timezone)} –{' '}
                                    {dateTime(performance.to, timezone)}
                                </p>
                            )}
                        </Panel>
                        <Panel title="Rendimiento por mercado">
                            {Object.keys(performance.markets).length ? (
                                <div className="space-y-4">
                                    {Object.entries(performance.markets).map(
                                        ([market, stats]) => (
                                            <div
                                                key={market}
                                                className="flex items-start justify-between gap-3 border-b border-white/5 pb-3 text-sm"
                                            >
                                                <div>
                                                    <p className="font-medium">
                                                        {marketLabel(market)}
                                                    </p>
                                                    <p className="text-xs text-white/45">
                                                        {stats.won} ganados ·{' '}
                                                        {stats.lost} perdidos ·{' '}
                                                        {stats.push} push ·{' '}
                                                        {stats.void} anulados ·{' '}
                                                        {stats.pending}{' '}
                                                        pendientes
                                                    </p>
                                                    {stats.clv_average !==
                                                        null && (
                                                        <p className="mt-1 text-xs text-white/65">
                                                            CLV{' '}
                                                            {signedPercent(
                                                                stats.clv_average,
                                                            )}{' '}
                                                            · {stats.clv_count}{' '}
                                                            comparables
                                                        </p>
                                                    )}
                                                </div>
                                                <span className="font-bold text-green-400">
                                                    {stats.accuracy === null
                                                        ? '—'
                                                        : stats.accuracy + '%'}
                                                </span>
                                            </div>
                                        ),
                                    )}
                                </div>
                            ) : (
                                <EmptyState>
                                    Los resultados se mostrarán al liquidar los
                                    primeros picks.
                                </EmptyState>
                            )}
                        </Panel>
                        {/* Secciones de seguimiento en vivo, tendencias y picks de comunidad quedan aplazadas. */}
                    </aside>
                </div>
            </DashboardLayout>
        </>
    );
}

function MatchCard({
    game,
    timezone,
    historical = false,
    sport,
}: {
    game: SportsGame;
    timezone: string;
    historical?: boolean;
    sport: 'nfl' | 'football';
}) {
    const homeOdds = game.moneyline.find((quote) => quote.selection === 'home');
    const awayOdds = game.moneyline.find((quote) => quote.selection === 'away');
    const drawOdds = game.moneyline.find((quote) => quote.selection === 'draw');
    const football = sport === 'football';
    const quotes = football
        ? [homeOdds, drawOdds, awayOdds]
        : [homeOdds, awayOdds];

    return (
        <Link
            href={football ? footballShow.url(game.id) : detalle.url(game.id)}
            className={
                'relative block overflow-hidden rounded-2xl border border-white/5 bg-[#111820] p-4 text-white shadow-xl shadow-black/20 transition hover:border-green-500/45 hover:text-white ' +
                (historical && game.pickOutcome ? 'pt-12' : '')
            }
        >
            {historical && game.pickOutcome && (
                <div className="absolute top-0 right-0">
                    <PickOutcomeTag outcome={game.pickOutcome} corner />
                </div>
            )}
            <div className="mb-5 flex items-start justify-between gap-3 text-xs text-white/55">
                <span>
                    {football ? 'Premier League' : 'NFL'} ·{' '}
                    {game.week ?? game.season}
                </span>
                <span className="text-right">
                    {historical
                        ? dateTime(game.kickoff_at, timezone)
                        : matchTime(game.kickoff_at, timezone)}
                    <br />
                    <span className="text-green-400">{statusLabel(game)}</span>
                </span>
            </div>
            <div className="grid grid-cols-[1fr_auto_1fr] items-center gap-3">
                <TeamPreview team={game.home} side="Local" sport={sport} />
                <span className="font-bold text-green-400">
                    {game.scores?.home?.total != null &&
                    game.scores.away?.total != null &&
                    !game.pregame
                        ? game.scores.home.total +
                          ' – ' +
                          game.scores.away.total
                        : historical
                          ? '—'
                          : 'VS'}
                </span>
                <TeamPreview team={game.away} side="Visitante" sport={sport} />
            </div>
            <p className="mt-5 text-center text-xs text-white/55">
                {quotes.some(Boolean)
                    ? football
                        ? 'Cuotas registradas · 1X2'
                        : 'Cuotas registradas · Moneyline'
                    : historical
                      ? 'Sin cuotas registradas'
                      : 'Cuotas disponibles en detalle'}
            </p>
            <div
                className={
                    'mt-2 grid gap-2 ' +
                    (football ? 'grid-cols-3' : 'grid-cols-2')
                }
            >
                {quotes.map((quote, index) => (
                    <span
                        key={index}
                        className="rounded-lg border border-green-500/10 bg-green-500/[0.03] py-2 text-center text-lg font-semibold text-green-400"
                    >
                        {football && (
                            <span className="block text-xs font-normal text-white/50">
                                {['Local', 'Empate', 'Visitante'][index]}
                            </span>
                        )}
                        {quote ? quote.odds.toFixed(2) : '—'}
                    </span>
                ))}
            </div>
            <div className="mt-4 border-t border-white/5 pt-3">
                <p className="truncate text-xs text-white/45">
                    {game.venue ?? 'Estadio por confirmar'}
                </p>
                <p className="mt-2 font-semibold text-green-400">
                    {game.analysisAvailable
                        ? 'Ver análisis IA →'
                        : 'Ver detalle →'}
                </p>
            </div>
        </Link>
    );
}

function TeamPreview({
    team,
    side,
    sport,
}: {
    team: SportsGame['home'];
    side: string;
    sport: 'nfl' | 'football';
}) {
    return (
        <div className="flex min-w-0 flex-col items-center text-center">
            <TeamLogo team={team} sport={sport} />
            <p className="mt-3 text-sm leading-5 font-semibold">{team.name}</p>
            <p className="text-xs text-white/40">{side}</p>
        </div>
    );
}

function Metric({
    label,
    value,
    color = 'text-green-400',
}: {
    label: string;
    value: string;
    color?: string;
}) {
    return (
        <div className="rounded-xl border border-white/5 bg-white/[0.03] p-3">
            <p className="text-xs text-white/45">{label}</p>
            <p className={'mt-1 text-xl font-bold ' + color}>{value}</p>
        </div>
    );
}
