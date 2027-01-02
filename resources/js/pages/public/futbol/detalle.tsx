import { Head, Link, router, usePoll } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { EmptyState, Panel } from '@/components/nfl-ui';
import OddsHistoryPanel from '@/components/odds-history-panel';
import PostMatchReviewPanel from '@/components/post-match-review-panel';
import { AnalysisTab, MatchHero, StatRow } from '@/components/sports-detail';
import { useFlashToast } from '@/hooks/use-flash-toast';
import { dateTime, marketLabel, selectionLabel } from '@/lib/nfl';
import { index, refresh } from '@/routes/football';
import { index as parlayIndex } from '@/routes/parlays';
import type { Analysis, GameDetail, SportsGame, Sides } from '@/types/nfl';
import type { PostMatchReview } from '@/types/post-match-review';

type Event = {
    minute: number | null;
    extra: number | null;
    team: string | null;
    player: string | null;
    assist: string | null;
    type: string | null;
    description: string | null;
};

type Lineup = {
    formation: string | null;
    coach: string | null;
    players: { name: string; number: number | null; position: string | null }[];
};

type FootballDetail = GameDetail & {
    events?: Event[];
    lineups?: Sides<Lineup>;
};

type Props = {
    game: SportsGame;
    detail: FootballDetail | null;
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
const eventLabels: Record<string, string> = {
    Goal: 'Gol',
    Card: 'Tarjeta',
    subst: 'Sustitución',
    Var: 'VAR',
};

export default function FootballDetailPage({
    game,
    detail,
    detailStatus,
    detailUpdatedAt,
    analysis,
    postMatchReview,
}: Props) {
    useFlashToast();
    const archivedResult = game.archived && game.status === 'FT';
    const [tab, setTab] = useState<(typeof tabs)[number]>('Resumen');
    const [submitting, setSubmitting] = useState(false);
    const busy = detailStatus === 'queued' || detailStatus === 'loading';
    const { start, stop } = usePoll(5000, {}, { autoStart: false });
    const { start: startRefresh, stop: stopRefresh } = usePoll(
        300000,
        {},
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

    return (
        <>
            <Head title={game.home.name + ' vs ' + game.away.name} />
            <div className="mx-auto max-w-[1440px] space-y-5 px-5 pt-5 pb-24">
                <div className="flex flex-wrap items-center gap-2 text-sm text-white/55">
                    <Link href={index.url()} className="hover:text-brand-400">
                        Resumen
                    </Link>
                    <span>›</span>
                    <span>Fútbol</span>
                    <span>›</span>
                    <span className="text-brand-400">
                        Premier League {game.season}/
                        {String(game.season + 1).slice(-2)}
                    </span>
                </div>
                <MatchHero game={game} sport="football">
                    {!!detail?.events?.length && (
                        <div className="mt-6 border-t border-white/5 pt-4">
                            <h3 className="mb-3 text-xs font-semibold tracking-wide text-white/60 uppercase">
                                Eventos del partido
                            </h3>
                            <div className="max-h-56 divide-y divide-white/5 overflow-y-auto">
                                {detail.events.map((event, i) => (
                                    <div
                                        key={i}
                                        className="flex items-center gap-3 py-2 text-sm"
                                    >
                                        <span className="w-10 shrink-0 font-semibold text-brand-400">
                                            {event.minute ?? '—'}
                                            {event.extra
                                                ? '+' + event.extra
                                                : ''}
                                            ′
                                        </span>
                                        <span className="flex-1">
                                            {event.player ?? event.team ?? '—'}{' '}
                                            <span className="text-xs text-white/45">
                                                {event.team}
                                            </span>
                                        </span>
                                        <span className="text-right text-xs text-white/65">
                                            {eventLabels[event.type ?? ''] ??
                                                event.type}{' '}
                                            · {event.description}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}
                </MatchHero>
                <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-white/50">
                    <span>
                        {detailUpdatedAt
                            ? (game.archived
                                  ? 'Datos finales guardados: '
                                  : 'Datos consultados: ') +
                              dateTime(detailUpdatedAt)
                            : 'Detalle pendiente de consulta'}
                    </span>
                    <button
                        type="button"
                        disabled={busy || submitting || game.archived}
                        className="text-brand-400 hover:underline disabled:opacity-70"
                        onClick={() => {
                            setSubmitting(true);
                            router.post(
                                refresh.url(game.id),
                                {},
                                {
                                    preserveScroll: true,
                                    preserveState: true,
                                    onFinish: () => setSubmitting(false),
                                },
                            );
                        }}
                    >
                        {game.archived
                            ? 'Partido archivado'
                            : busy || submitting
                              ? 'Actualizando…'
                              : 'Actualizar vista'}
                    </button>
                    {game.pregame && (
                        <Link
                            href={parlayIndex.url({
                                query: { league: 'football', match: game.id },
                            })}
                            className="font-medium text-brand-400 hover:underline"
                        >
                            Construir parlay
                        </Link>
                    )}
                </div>
                {busy && (
                    <p className="rounded-xl border border-brand-500/20 bg-brand-500/5 p-3 text-sm text-brand-300">
                        Preparando información de Premier League…
                    </p>
                )}
                {['error', 'partial'].includes(detailStatus) && (
                    <p className="rounded-xl border border-warning-500/30 bg-warning-500/5 p-3 text-sm text-warning-200">
                        Algunos datos todavía no están disponibles. Se volverán
                        a consultar.
                    </p>
                )}
                <div className="flex overflow-x-auto border-b border-white/10">
                    {tabs
                        .filter(
                            (item) =>
                                item !== 'Análisis posterior' || archivedResult,
                        )
                        .map((item) => (
                            <button
                                key={item}
                                type="button"
                                onClick={() => setTab(item)}
                                className={
                                    'shrink-0 border-b-2 px-4 py-3 text-sm font-semibold transition ' +
                                    (tab === item
                                        ? 'border-brand-500 text-brand-400'
                                        : 'border-transparent text-white/55 hover:text-white')
                                }
                            >
                                {item}
                            </button>
                        ))}
                </div>
                {tab === 'Resumen' && (
                    <div className="grid grid-cols-1 gap-5 2xl:grid-cols-2">
                        <div className="space-y-5">
                            <Panel
                                title="Forma reciente"
                                subtitle="Últimos partidos de Premier League registrados"
                            >
                                {(['home', 'away'] as const).map((side) => (
                                    <div key={side} className="mb-4 last:mb-0">
                                        <h3 className="mb-2 font-semibold">
                                            {game[side].name}
                                        </h3>
                                        <History
                                            rows={detail?.recent?.[side] ?? []}
                                        />
                                    </div>
                                ))}
                            </Panel>
                            <Panel title="Lesiones y disponibilidad">
                                {(['home', 'away'] as const).map((side) => (
                                    <div key={side} className="mb-4 last:mb-0">
                                        <h3 className="mb-2 font-semibold">
                                            {game[side].name}
                                        </h3>
                                        {detail?.injuries?.[side]?.length ? (
                                            detail.injuries[side].map(
                                                (injury, i) => (
                                                    <div
                                                        key={i}
                                                        className="flex justify-between gap-2 border-b border-white/5 py-2 text-sm"
                                                    >
                                                        <span>
                                                            {injury.name}
                                                        </span>
                                                        <span className="text-right text-warning-300">
                                                            {injury.description ??
                                                                injury.status}
                                                        </span>
                                                    </div>
                                                ),
                                            )
                                        ) : (
                                            <EmptyState>
                                                Sin bajas registradas o
                                                información pendiente.
                                            </EmptyState>
                                        )}
                                    </div>
                                ))}
                            </Panel>
                        </div>
                        <div className="space-y-5">
                            <Odds game={game} detail={detail} />
                            <Panel title="Alineaciones">
                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    {(['home', 'away'] as const).map((side) => (
                                        <div key={side}>
                                            <h3 className="mb-1 font-semibold">
                                                {game[side].name}
                                            </h3>
                                            {detail?.lineups?.[side] ? (
                                                <>
                                                    <p className="mb-3 text-xs text-brand-400">
                                                        {
                                                            detail.lineups[side]
                                                                .formation
                                                        }{' '}
                                                        ·{' '}
                                                        {
                                                            detail.lineups[side]
                                                                .coach
                                                        }
                                                    </p>
                                                    {detail.lineups[
                                                        side
                                                    ].players.map(
                                                        (player, i) => (
                                                            <div
                                                                key={i}
                                                                className="flex gap-2 border-b border-white/5 py-2 text-sm"
                                                            >
                                                                <span className="text-brand-400">
                                                                    {player.number ??
                                                                        '—'}
                                                                </span>
                                                                <span className="flex-1">
                                                                    {
                                                                        player.name
                                                                    }
                                                                </span>
                                                                <span className="text-white/45">
                                                                    {
                                                                        player.position
                                                                    }
                                                                </span>
                                                            </div>
                                                        ),
                                                    )}
                                                </>
                                            ) : (
                                                <EmptyState>
                                                    Alineación pendiente.
                                                </EmptyState>
                                            )}
                                        </div>
                                    ))}
                                </div>
                            </Panel>
                        </div>
                    </div>
                )}
                {tab === 'Estadísticas' && (
                    <div className="grid grid-cols-1 gap-5 2xl:grid-cols-2">
                        <Panel title="Estadísticas del encuentro">
                            {detail?.game_stats?.length ? (
                                <div className="space-y-2">
                                    {detail.game_stats.map((stat) => (
                                        <StatRow key={stat.label} stat={stat} />
                                    ))}
                                </div>
                            ) : (
                                <EmptyState>
                                    Las estadísticas se actualizarán cuando se
                                    disputen los encuentros.
                                </EmptyState>
                            )}
                        </Panel>
                        <Odds game={game} detail={detail} />
                    </div>
                )}
                {tab === 'H2H' && (
                    <Panel
                        title="Enfrentamientos directos"
                        subtitle="Partidos de Premier League guardados en la base de datos"
                    >
                        <History rows={detail?.h2h ?? []} />
                    </Panel>
                )}
                {tab === 'Cuotas' && (
                    <OddsHistoryPanel
                        key={game.id}
                        game={game}
                        league="football"
                        updatedAt={detailUpdatedAt}
                    />
                )}
                {tab === 'Análisis IA' && (
                    <AnalysisTab
                        game={game}
                        analysis={analysis}
                        busy={busy}
                        league="football"
                    />
                )}
                {tab === 'Análisis posterior' && archivedResult && (
                    <PostMatchReviewPanel
                        game={game}
                        review={postMatchReview}
                        sport="football"
                    />
                )}
            </div>
        </>
    );
}

function History({ rows }: { rows: NonNullable<GameDetail['h2h']> }) {
    if (!rows.length) {
        return (
            <EmptyState>
                Todavía no hay resultados registrados para esta comparación.
            </EmptyState>
        );
    }

    return (
        <div className="divide-y divide-white/5">
            {rows.map((row) => (
                <div
                    key={row.id}
                    className="grid grid-cols-[1fr_auto_1fr] items-center gap-2 py-3 text-sm"
                >
                    <span className="text-right">{row.home}</span>
                    <strong className="text-brand-400">
                        {row.home_score} – {row.away_score}
                    </strong>
                    <span>{row.away}</span>
                    <span className="col-span-3 text-center text-xs text-white/45">
                        {dateTime(row.kickoff_at)}
                    </span>
                </div>
            ))}
        </div>
    );
}

function Odds({
    game,
    detail,
}: {
    game: SportsGame;
    detail: FootballDetail | null;
}) {
    const quotes = detail?.odds?.markets ?? [];
    const mainMarkets = ['result_1x2', 'goals_total', 'both_score'];
    const groups = [
        ...new Set([...mainMarkets, ...quotes.map((quote) => quote.market)]),
    ];

    return (
        <Panel
            title="Cuotas disponibles"
            subtitle="Momios previos registrados por casa de apuestas"
        >
            {quotes.length ? (
                groups.map((market) => {
                    const items = quotes.filter(
                        (quote) => quote.market === market,
                    );

                    if (!items.length) {
                        return null;
                    }

                    return (
                        <details
                            key={market}
                            open={mainMarkets.includes(market)}
                            className="mb-4 last:mb-0"
                        >
                            <summary className="mb-2 cursor-pointer font-semibold text-brand-400">
                                {marketLabel(market)}{' '}
                                <span className="text-xs text-white/50">
                                    ({items.length})
                                </span>
                            </summary>
                            <div className="grid max-h-80 gap-2 overflow-y-auto sm:grid-cols-2">
                                {items.map((quote) => (
                                    <div
                                        key={quote.id}
                                        className="flex items-center justify-between gap-2 rounded-lg border border-white/5 bg-white/[0.025] p-3 text-sm"
                                    >
                                        <div>
                                            <p>
                                                {selectionLabel(
                                                    game,
                                                    quote.selection,
                                                    quote.line,
                                                    quote,
                                                )}
                                            </p>
                                            <p className="text-xs text-white/45">
                                                {quote.bookmaker}
                                            </p>
                                        </div>
                                        <strong className="text-brand-400">
                                            {quote.odds.toFixed(2)}
                                        </strong>
                                    </div>
                                ))}
                            </div>
                        </details>
                    );
                })
            ) : (
                <EmptyState>Cuotas pendientes de consulta.</EmptyState>
            )}
        </Panel>
    );
}
