import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import DashboardLayout from '@/components/layout/DashboardLayout';
import { EmptyState, Panel, TeamLogo } from '@/components/nfl-ui';
import {
    dateLabel,
    dateTime,
    marketLabel,
    matchTime,
    statusLabel,
} from '@/lib/nfl';
import { home } from '@/routes';
import { detalle } from '@/routes/public';
import type { NflGame, PerformanceHistory } from '@/types/nfl';

type Props = {
    matches: NflGame[];
    upcoming: NflGame[];
    today: string;
    timezone: string;
    performance: PerformanceHistory;
    calendarUpdatedAt: string | null;
};

export default function Welcome({
    matches,
    upcoming,
    today,
    timezone,
    performance,
    calendarUpdatedAt,
}: Props) {
    const { url } = usePage();

    useEffect(() => {
        const localZone = Intl.DateTimeFormat().resolvedOptions().timeZone;

        if (localZone && localZone !== timezone && !url.includes('timezone=')) {
            router.get(
                home.url(),
                {
                    timezone: localZone,
                },
                { replace: true, preserveScroll: true },
            );
        }
    }, [timezone, url]);

    return (
        <>
            <Head title="Resumen NFL" />
            <DashboardLayout sportsCount={matches.length}>
                <div className="grid grid-cols-1 gap-5 px-5 pt-5 pb-24 xl:grid-cols-[minmax(0,1fr)_340px]">
                    <section className="min-w-0 space-y-5">
                        <div className="flex flex-wrap items-end justify-between gap-4">
                            <div>
                                <p className="mb-1 text-sm font-semibold text-green-400">
                                    NFL · Fútbol americano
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
                                        timezone={timezone}
                                    />
                                ))}
                            </div>
                        ) : (
                            <Panel title="Sin partidos disponibles">
                                <EmptyState>
                                    No hay encuentros disponibles para hoy.
                                </EmptyState>
                            </Panel>
                        )}
                        <Panel
                            title="Próximos encuentros"
                            subtitle="Próximos siete días"
                        >
                            {upcoming.length ? (
                                <div className="divide-y divide-white/5">
                                    {upcoming.map((match) => (
                                        <Link
                                            key={match.id}
                                            href={detalle.url({
                                                game: match.id,
                                            })}
                                            className="flex items-center gap-3 py-3 text-white/85 hover:text-green-400"
                                        >
                                            <TeamLogo
                                                team={match.home}
                                                size="h-9 w-9"
                                            />
                                            <TeamLogo
                                                team={match.away}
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
                            subtitle="Historial de recomendaciones publicadas"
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
                            </div>
                            <p className="mt-4 text-xs leading-5 text-white/45">
                                Una selección por partido, mercado y línea.
                                Retorno de una unidad por recomendación con
                                cuota registrada. {performance.all.quoted} con
                                cuota liquidada.
                            </p>
                            {performance.all.calibration_count > 0 && (
                                <p className="mt-2 text-xs text-white/45">
                                    Pronósticos cuantitativos evaluados:{' '}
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
                                                        {stats.pending}{' '}
                                                        pendientes
                                                    </p>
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

function MatchCard({ game, timezone }: { game: NflGame; timezone: string }) {
    const homeOdds = game.moneyline.find((quote) => quote.selection === 'home');
    const awayOdds = game.moneyline.find((quote) => quote.selection === 'away');

    return (
        <Link
            href={detalle.url({ game: game.id })}
            className="block rounded-2xl border border-white/5 bg-[#111820] p-4 text-white shadow-xl shadow-black/20 transition hover:border-green-500/45 hover:text-white"
        >
            <div className="mb-5 flex items-start justify-between gap-3 text-xs text-white/55">
                <span>NFL · {game.week ?? game.season}</span>
                <span className="text-right">
                    {matchTime(game.kickoff_at, timezone)}
                    <br />
                    <span className="text-green-400">{statusLabel(game)}</span>
                </span>
            </div>
            <div className="grid grid-cols-[1fr_auto_1fr] items-center gap-3">
                <TeamPreview team={game.home} side="Local" />
                <span className="font-bold text-green-400">
                    {game.scores?.home.total != null &&
                    game.scores.away.total != null &&
                    !game.pregame
                        ? game.scores.home.total +
                          ' – ' +
                          game.scores.away.total
                        : 'VS'}
                </span>
                <TeamPreview team={game.away} side="Visitante" />
            </div>
            <p className="mt-5 text-center text-xs text-white/55">
                {homeOdds || awayOdds
                    ? 'Cuotas registradas · Moneyline'
                    : 'Cuotas disponibles en detalle'}
            </p>
            <div className="mt-2 grid grid-cols-2 gap-2">
                {[homeOdds, awayOdds].map((quote, index) => (
                    <span
                        key={index}
                        className="rounded-lg border border-green-500/10 bg-green-500/[0.03] py-2 text-center text-lg font-semibold text-green-400"
                    >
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

function TeamPreview({ team, side }: { team: NflGame['home']; side: string }) {
    return (
        <div className="flex min-w-0 flex-col items-center text-center">
            <TeamLogo team={team} />
            <p className="mt-3 text-sm leading-5 font-semibold">{team.name}</p>
            <p className="text-xs text-white/40">{side}</p>
        </div>
    );
}

function Metric({ label, value }: { label: string; value: string }) {
    return (
        <div className="rounded-xl border border-white/5 bg-white/[0.03] p-3">
            <p className="text-xs text-white/45">{label}</p>
            <p className="mt-1 text-xl font-bold text-green-400">{value}</p>
        </div>
    );
}
