import { ChevronDown } from 'lucide-react';
import type { ReactNode } from 'react';
import {
    EmptyState,
    Panel,
    PickOutcomeTag,
    TeamLogo,
} from '@/components/nfl-ui';
import {
    dateTime,
    marketLabel,
    resultLabel,
    selectionLabel,
    statusLabel,
} from '@/lib/nfl';
import type {
    Analysis,
    FootballGoalModel,
    GamePick,
    MarketEstimate,
    SportsGame,
    Source,
    Stat,
} from '@/types/nfl';

export function SourceLinks({
    refs,
    sources,
}: {
    refs: string[];
    sources: Source[];
}) {
    const items = sources.filter((source) => refs.includes(source.id));

    return items.length > 0 ? (
        <div className="mt-2 flex flex-wrap gap-2">
            {items.map((source) => (
                <a
                    key={source.id}
                    href={source.url}
                    target="_blank"
                    rel="noreferrer"
                    className="max-w-full truncate rounded-md border border-yellow-400/20 bg-yellow-400/5 px-2 py-1 text-xs text-yellow-400 hover:underline"
                    title={source.title}
                >
                    {source.title}
                </a>
            ))}
        </div>
    ) : null;
}

export function EstimateInfo({
    estimate,
    odds,
}: {
    estimate: MarketEstimate;
    odds: number;
}) {
    const football = estimate.version.startsWith('football-poisson');

    return (
        <div className="mt-2 space-y-1 text-xs text-white/60">
            <p>
                {football ? 'Modelo de goles Poisson' : 'Modelo de puntos'} ·{' '}
                {estimate.sample_home} + {estimate.sample_away} partidos
            </p>
            {estimate.conditional_win_probability !== null && (
                <p>
                    Prob. estimada sin push:{' '}
                    {(estimate.conditional_win_probability * 100).toFixed(1)}% ·
                    Implícita: {(100 / odds).toFixed(1)}%
                </p>
            )}
            <p>
                Retorno teórico por unidad:{' '}
                {(estimate.expected_return * 100).toFixed(1)}% ·{' '}
                {football ? 'Modelo experimental' : 'Aproximación sin calibrar'}
            </p>
        </div>
    );
}

function FootballGoalModelPanel({
    model,
    game,
}: {
    model: FootballGoalModel;
    game: SportsGame;
}) {
    const probability = (value: number) => (value * 100).toFixed(1) + '%';
    const result = model.probabilities.result_1x2;

    return (
        <Panel
            title="Modelo estadístico de goles · Poisson"
            subtitle={'Datos disponibles hasta ' + dateTime(model.as_of)}
        >
            <div className="grid grid-cols-2 gap-3">
                {(
                    [
                        [game.home.name, model.expected_home_goals],
                        [game.away.name, model.expected_away_goals],
                    ] as const
                ).map(([name, goals]) => (
                    <div
                        key={name}
                        className="rounded-xl border border-white/5 bg-white/[0.03] p-4"
                    >
                        <p className="text-xs text-white/60">{name}</p>
                        <p className="mt-1 text-2xl font-bold text-green-400 tabular-nums">
                            {goals.toFixed(2)}
                        </p>
                        <p className="text-xs text-white/45">
                            Goles esperados por el modelo
                        </p>
                    </div>
                ))}
            </div>
            <div className="mt-5">
                <h3 className="mb-2 text-sm font-semibold text-white/80">
                    Resultado 1X2
                </h3>
                <div className="flex h-2 overflow-hidden rounded-full bg-white/5">
                    <div
                        className="bg-green-500"
                        style={{ width: probability(result.home) }}
                    />
                    <div
                        className="bg-slate-500"
                        style={{ width: probability(result.draw) }}
                    />
                    <div
                        className="bg-sky-500"
                        style={{ width: probability(result.away) }}
                    />
                </div>
                <div className="mt-2 grid grid-cols-3 gap-2 text-center text-xs text-white/55">
                    {(['home', 'draw', 'away'] as const).map((side) => (
                        <div key={side}>
                            <p className="font-semibold text-white">
                                {probability(result[side])}
                            </p>
                            <p>
                                {side === 'home'
                                    ? 'Local'
                                    : side === 'draw'
                                      ? 'Empate'
                                      : 'Visitante'}
                            </p>
                        </div>
                    ))}
                </div>
            </div>
            <div className="mt-5 grid gap-3 md:grid-cols-2">
                <div className="rounded-xl bg-white/[0.03] p-3">
                    <h3 className="mb-2 text-sm font-semibold">
                        Total de goles
                    </h3>
                    {Object.entries(model.probabilities.goals_total).map(
                        ([line, probabilities]) => (
                            <div
                                key={line}
                                className="flex justify-between gap-2 border-t border-white/5 py-2 text-xs text-white/70"
                            >
                                <span>
                                    Más de {line}{' '}
                                    <strong className="text-white">
                                        {probability(probabilities.over)}
                                    </strong>
                                </span>
                                <span>
                                    Menos de {line}{' '}
                                    <strong className="text-white">
                                        {probability(probabilities.under)}
                                    </strong>
                                </span>
                            </div>
                        ),
                    )}
                </div>
                <div className="rounded-xl bg-white/[0.03] p-3">
                    <h3 className="mb-2 text-sm font-semibold">
                        Ambos equipos marcan
                    </h3>
                    <div className="flex justify-between gap-3 text-sm text-white/70">
                        <span>
                            Sí{' '}
                            <strong className="text-white">
                                {probability(
                                    model.probabilities.both_score.yes,
                                )}
                            </strong>
                        </span>
                        <span>
                            No{' '}
                            <strong className="text-white">
                                {probability(model.probabilities.both_score.no)}
                            </strong>
                        </span>
                    </div>
                    <p className="mt-3 text-xs text-white/50">
                        Muestra local {model.sample_home} · visitante{' '}
                        {model.sample_away} · liga {model.sample_league}
                    </p>
                </div>
            </div>
            <p className="mt-4 text-xs leading-relaxed text-white/50">
                Modelo experimental ajustado con resultados históricos,
                considerando localía, ataque y defensa. Las muestras pequeñas se
                aproximan al promedio de la liga. Último partido considerado{' '}
                {dateTime(model.latest_result_at)}.
            </p>
        </Panel>
    );
}

export function StatRow({ stat }: { stat: Stat }) {
    const numeric =
        stat.home !== null &&
        stat.away !== null &&
        typeof stat.home === 'number' &&
        typeof stat.away === 'number' &&
        stat.home >= 0 &&
        stat.away >= 0;
    const total = numeric ? Number(stat.home) + Number(stat.away) : 0;
    const percent = total > 0 ? (Number(stat.home) / total) * 100 : 50;

    return (
        <div className="rounded-lg bg-white/[0.025] p-3">
            <div className="grid grid-cols-[1fr_1.6fr_1fr] items-center gap-2 text-sm">
                <strong>{stat.home ?? '—'}</strong>
                <span className="text-center text-xs text-white/55">
                    {stat.label}
                </span>
                <strong className="text-right">{stat.away ?? '—'}</strong>
            </div>
            {numeric && total > 0 && (
                <div className="mt-2 flex h-1.5 overflow-hidden rounded-full bg-white/10">
                    <div
                        className="bg-green-500"
                        style={{ width: percent + '%' }}
                    />
                    <div
                        className="bg-slate-500"
                        style={{ width: 100 - percent + '%' }}
                    />
                </div>
            )}
        </div>
    );
}

export function AnalysisTab({
    game,
    analysis,
    busy,
}: {
    game: SportsGame;
    analysis: Analysis | null;
    busy: boolean;
}) {
    if (!analysis) {
        return (
            <Panel title="Análisis IA">
                <EmptyState>
                    {busy
                        ? 'Investigación en progreso.'
                        : 'El análisis se mostrará cuando esté preparado.'}
                </EmptyState>
            </Panel>
        );
    }

    const individuals = analysis.picks.filter(
        (pick) => pick.type === 'individual',
    );
    const parlay = analysis.picks.find((pick) => pick.type === 'parlay');

    return (
        <div className="space-y-5">
            <Panel
                title={
                    analysis.content.mode === 'retrospective'
                        ? 'Análisis retrospectivo'
                        : 'Análisis de inteligencia artificial'
                }
                subtitle={'Generado el ' + dateTime(analysis.generated_at)}
            >
                {analysis.content.mode === 'retrospective' && (
                    <p
                        className={
                            analysis.marketDataAvailable
                                ? 'mb-3 rounded-lg border border-green-500/20 bg-green-500/5 p-3 text-xs text-green-300'
                                : 'mb-3 rounded-lg border border-amber-500/20 bg-amber-500/5 p-3 text-xs text-amber-300'
                        }
                    >
                        {analysis.marketDataAvailable
                            ? 'Análisis retrospectivo con cuotas prepartido guardadas. Sus resultados forman parte del historial de desarrollo de Picks IA.'
                            : 'Análisis retrospectivo sin cuotas prepartido guardadas. No es posible generar ni validar picks o parlay.'}
                    </p>
                )}
                <p className="text-xl font-bold text-green-400">
                    {analysis.content.headline}
                </p>
                <p className="mt-3 text-sm leading-7 text-white/75">
                    {analysis.content.summary}
                </p>
                <div className="mt-5 grid grid-cols-1 gap-3 md:grid-cols-2">
                    <div className="rounded-xl border border-green-500/20 bg-green-500/5 p-4">
                        <h3 className="mb-2 font-semibold text-green-400">
                            Factores clave
                        </h3>
                        {analysis.content.factors.map((factor, index) => (
                            <p
                                key={index}
                                className="mb-2 text-sm text-white/75"
                            >
                                • {factor}
                            </p>
                        ))}
                    </div>
                    <div className="rounded-xl border border-amber-500/20 bg-amber-500/5 p-4">
                        <h3 className="mb-2 font-semibold text-amber-300">
                            Factores de riesgo
                        </h3>
                        {analysis.content.risks.map((risk, index) => (
                            <p
                                key={index}
                                className="mb-2 text-sm text-white/75"
                            >
                                • {risk}
                            </p>
                        ))}
                    </div>
                </div>
            </Panel>
            {analysis.goalModel && (
                <FootballGoalModelPanel
                    model={analysis.goalModel}
                    game={game}
                />
            )}
            {analysis.goalModel === null && (
                <Panel title="Modelo estadístico de goles · Poisson">
                    <EmptyState>
                        Este análisis no tiene una estimación Poisson guardada.
                    </EmptyState>
                </Panel>
            )}
            <Panel
                title="Picks individuales"
                subtitle="Recomendaciones sustentadas en mercados observados"
            >
                {individuals.length ? (
                    <div className="grid grid-cols-1 gap-3 md:grid-cols-2 2xl:grid-cols-3">
                        {individuals.map((pick) => (
                            <PickCard
                                key={pick.id}
                                game={game}
                                pick={pick}
                                sources={analysis.sources}
                            />
                        ))}
                    </div>
                ) : (
                    <EmptyState>
                        {busy || analysis.content.mode === 'context_only'
                            ? 'Preparando las selecciones.'
                            : !analysis.marketDataAvailable
                              ? 'No hay cuotas prepartido guardadas para construir y validar picks.'
                              : 'Sin selecciones registradas.'}
                    </EmptyState>
                )}
            </Panel>
            <Panel title="Parlay recomendado" className="border-green-500/30">
                {parlay ? (
                    <PickCard
                        game={game}
                        pick={parlay}
                        sources={analysis.sources}
                    />
                ) : (
                    <EmptyState>
                        {busy || analysis.content.mode === 'context_only'
                            ? 'Preparando la combinación.'
                            : !analysis.marketDataAvailable
                              ? 'No hay cuotas prepartido guardadas para construir y validar un parlay.'
                              : 'Sin combinación registrada.'}
                    </EmptyState>
                )}
            </Panel>
            <details className="group rounded-2xl border border-white/5 bg-[#111820] p-5 shadow-xl shadow-black/20">
                <summary className="flex cursor-pointer list-none items-center justify-between gap-3 [&::-webkit-details-marker]:hidden">
                    <span className="flex items-center gap-3">
                        <span className="h-5 w-1 rounded-full bg-green-500" />
                        <h2 className="text-base font-bold tracking-wide uppercase">
                            Fuentes y referencias
                        </h2>
                    </span>
                    <span className="flex items-center gap-2 text-sm text-white/50">
                        {analysis.sources.length}
                        <ChevronDown className="h-4 w-4 transition-transform group-open:rotate-180" />
                    </span>
                </summary>
                <div className="mt-4 space-y-3 border-t border-white/5 pt-4">
                    {analysis.sources.map((source) => (
                        <div
                            key={source.id}
                            className="border-b border-white/5 pb-3"
                        >
                            <a
                                href={source.url}
                                target="_blank"
                                rel="noreferrer"
                                className="text-sm text-yellow-400 hover:underline"
                            >
                                {source.title}
                            </a>
                            <p className="text-xs text-white/45">
                                Consultado: {dateTime(source.consulted_at)}
                            </p>
                        </div>
                    ))}
                </div>
            </details>
        </div>
    );
}

function PickCard({
    game,
    pick,
    sources,
}: {
    game: SportsGame;
    pick: GamePick;
    sources: Source[];
}) {
    return (
        <div className="rounded-xl border border-green-500/20 bg-green-500/[0.03] p-4">
            <div className="mb-3 flex items-center justify-between gap-2">
                <span className="text-xs font-bold text-green-400 uppercase">
                    {marketLabel(pick.market)}
                </span>
                <span className="rounded-md bg-white/5 px-2 py-1 text-xs text-white/65">
                    {resultLabel(pick.result)}
                </span>
            </div>
            {pick.type === 'individual' ? (
                <>
                    <p className="text-lg font-bold">
                        {selectionLabel(game, pick.selection, pick.line)}
                    </p>
                    {pick.odds !== null && (
                        <>
                            <p className="my-2 text-2xl font-bold text-green-400">
                                {pick.odds.toFixed(2)}
                            </p>
                            <p className="text-xs text-white/45">
                                {pick.bookmaker} · Prob. implícita bruta{' '}
                                {(100 / pick.odds).toFixed(1)}%
                            </p>
                            {pick.legs?.[0]?.estimate && (
                                <EstimateInfo
                                    estimate={pick.legs[0].estimate}
                                    odds={pick.odds}
                                />
                            )}
                        </>
                    )}
                </>
            ) : (
                <div className="space-y-2">
                    {pick.approximate_odds !== null && (
                        <div className="mb-3 rounded-lg bg-white/[0.04] p-3">
                            <p className="text-xs text-white/50">
                                Momio aproximado
                            </p>
                            <p className="text-2xl font-bold text-green-400">
                                {pick.approximate_odds.toFixed(2)}
                            </p>
                        </div>
                    )}
                    {pick.legs?.map((leg) => (
                        <p
                            key={leg.id}
                            className="rounded-lg border border-white/5 p-2 text-sm"
                        >
                            {marketLabel(leg.market)} ·{' '}
                            {selectionLabel(game, leg.selection, leg.line)}
                        </p>
                    ))}
                    <p className="text-xs text-white/50">
                        {pick.approximate_odds !== null
                            ? 'Estimación mediante el producto de los momios individuales. El momio combinado puede variar por correlación y reglas de la casa.'
                            : 'Consulta la cuota combinada en tu casa de apuestas.'}
                    </p>
                </div>
            )}
            <p className="mt-4 text-sm leading-6 text-white/75">
                {pick.reasoning}
            </p>
            {pick.risk && (
                <p className="mt-3 text-xs text-amber-300">
                    Riesgo: {pick.risk}
                </p>
            )}
            <SourceLinks refs={pick.source_refs ?? []} sources={sources} />
        </div>
    );
}

export function MatchHero({
    game,
    children,
    sport = 'nfl',
}: {
    game: SportsGame;
    children?: ReactNode;
    sport?: 'nfl' | 'football';
}) {
    return (
        <section className="rounded-2xl border border-white/5 bg-[#111820] p-5 shadow-xl shadow-black/20">
            <div className="mb-6 flex flex-wrap items-center justify-between gap-2 text-xs text-white/55">
                <span>
                    {sport === 'football' ? 'Premier League' : 'NFL'} ·{' '}
                    {game.week ?? game.stage ?? game.season}
                </span>
                <div className="flex flex-wrap items-center justify-end gap-2">
                    {game.pickOutcome && (
                        <PickOutcomeTag outcome={game.pickOutcome} />
                    )}
                    <span className="rounded-lg bg-green-500/10 px-3 py-1 text-green-400">
                        {statusLabel(game)}
                    </span>
                </div>
            </div>
            <div className="grid grid-cols-[1fr_auto_1fr] items-center gap-3">
                <HeroTeam team={game.home} side="Local" sport={sport} />
                <div className="text-center">
                    <p className="text-2xl font-bold text-green-400 sm:text-3xl">
                        {!game.pregame &&
                        game.scores?.home.total != null &&
                        game.scores.away.total != null
                            ? game.scores.home.total +
                              ' – ' +
                              game.scores.away.total
                            : 'VS'}
                    </p>
                    <p className="mt-2 text-xs text-white/45">
                        {sport === 'football' ? 'Premier League' : 'NFL'}
                    </p>
                </div>
                <HeroTeam team={game.away} side="Visitante" sport={sport} />
            </div>
            {children}
            <div className="mt-6 grid grid-cols-1 gap-3 border-t border-white/5 pt-4 text-center text-xs text-white/55 sm:grid-cols-3">
                <span>{dateTime(game.kickoff_at)}</span>
                <span>{game.venue ?? 'Sede por confirmar'}</span>
                <span>{game.stage ?? 'Fase por confirmar'}</span>
            </div>
        </section>
    );
}

function HeroTeam({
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
            <TeamLogo
                team={team}
                sport={sport}
                size="h-20 w-20 sm:h-24 sm:w-24"
            />
            <p className="mt-3 font-bold sm:text-xl">{team.name}</p>
            <p className="mt-1 text-xs text-white/45">{side}</p>
        </div>
    );
}
