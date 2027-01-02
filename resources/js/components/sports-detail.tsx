import { Link, usePage } from '@inertiajs/react';
import { ChevronDown, Wallet } from 'lucide-react';
import type { ReactNode } from 'react';
import {
    EmptyState,
    Panel,
    PickOutcomeTag,
    TeamLogo,
} from '@/components/nfl-ui';
import { PriceComparisonInfo } from '@/components/price-comparison';
import {
    dateTime,
    marketLabel,
    resultLabel,
    selectionLabel,
    statusLabel,
} from '@/lib/nfl';
import { index as portfolioIndex } from '@/routes/portfolio';
import type {
    Analysis,
    FootballGoalModel,
    GamePick,
    MarketEstimate,
    NflPointModel,
    SportsGame,
    Source,
    Stat,
} from '@/types/nfl';
import type { RecommendationLeague } from '@/types/portfolio';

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
                    className="max-w-full truncate rounded-md border border-warning-400/20 bg-warning-400/5 px-2 py-1 text-xs text-warning-400 hover:underline"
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
    const advancedNfl = estimate.version === 'nfl-ridge-v2';
    const playerNfl = estimate.version === 'nfl-player-empirical-v1';

    return (
        <div className="mt-2 space-y-1 text-xs text-white/60">
            <p>
                {football
                    ? 'Modelo de goles Poisson'
                    : playerNfl
                      ? 'Modelo de jugador NFL'
                      : advancedNfl
                        ? 'Modelo avanzado NFL'
                        : 'Modelo de puntos'}{' '}
                ·{' '}
                {playerNfl
                    ? estimate.sample_player + ' partidos'
                    : estimate.sample_home +
                      ' + ' +
                      estimate.sample_away +
                      ' partidos'}
            </p>
            {playerNfl && estimate.projection != null && (
                <p>
                    Proyección histórica {estimate.projection.toFixed(2)} ·
                    Condicionada a participación
                </p>
            )}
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
                {football
                    ? 'Modelo experimental'
                    : estimate.calibrated
                      ? 'Estimación calibrada experimental'
                      : 'Aproximación sin calibrar'}
            </p>
        </div>
    );
}

export function NflPointModelPanel({
    model,
    game,
}: {
    model: NflPointModel;
    game: SportsGame;
}) {
    const probability = (value: number) => (value * 100).toFixed(1) + '%';
    const home = model.probabilities.home;
    const away = model.probabilities.away;
    const metrics = [
        [
            'Yardas aéreas netas',
            model.home.passing_yards.toFixed(1),
            model.away.passing_yards.toFixed(1),
        ],
        [
            'Yardas terrestres',
            model.home.rushing_yards.toFixed(1),
            model.away.rushing_yards.toFixed(1),
        ],
        [
            'Touchdowns ofensivos',
            model.home.touchdowns.toFixed(2),
            model.away.touchdowns.toFixed(2),
        ],
        [
            'EPA ofensivo por jugada',
            model.home_efficiency.toFixed(3),
            model.away_efficiency.toFixed(3),
        ],
        [
            'EPA concedido por jugada',
            model.home_defensive_efficiency.toFixed(3),
            model.away_defensive_efficiency.toFixed(3),
        ],
        [
            'Descanso (días)',
            model.home_rest.toFixed(1),
            model.away_rest.toFixed(1),
        ],
    ];
    const players = Object.values(model.player_projections ?? {}).sort(
        (left, right) =>
            (right.means['Yardas terrestres + yardas de recepción'] ?? 0) -
            (left.means['Yardas terrestres + yardas de recepción'] ?? 0),
    );

    return (
        <Panel
            title="Modelo estadístico avanzado NFL"
            subtitle={'Datos disponibles hasta ' + dateTime(model.as_of)}
        >
            <div className="grid grid-cols-2 gap-3">
                {(
                    [
                        [
                            game.home.name,
                            model.home.points,
                            home.win_probability,
                        ],
                        [
                            game.away.name,
                            model.away.points,
                            away.win_probability,
                        ],
                    ] as const
                ).map(([name, points, chance]) => (
                    <div
                        key={name}
                        className="rounded-xl border border-white/5 bg-white/[0.03] p-4"
                    >
                        <p className="text-xs text-white/60">{name}</p>
                        <p className="mt-1 text-2xl font-bold text-brand-400 tabular-nums">
                            {points.toFixed(1)}
                        </p>
                        <p className="text-xs text-white/45">
                            Puntos esperados
                        </p>
                        <p className="mt-2 text-xs text-white/70">
                            Victoria {probability(chance)}
                        </p>
                    </div>
                ))}
            </div>
            <div className="mt-4 flex h-2 overflow-hidden rounded-full bg-white/5">
                <div
                    className="bg-brand-500"
                    style={{ width: probability(home.win_probability) }}
                />
                <div
                    className="bg-muted-500"
                    style={{ width: probability(home.push_probability) }}
                />
                <div
                    className="bg-info-500"
                    style={{ width: probability(away.win_probability) }}
                />
            </div>
            <p className="mt-2 text-center text-xs text-white/50">
                Empate {probability(home.push_probability)} · Total proyectado{' '}
                {(model.home.points + model.away.points).toFixed(1)}
            </p>
            <div className="mt-5 space-y-3">
                {metrics.map(([label, local, visitor]) => (
                    <div
                        key={label}
                        className="grid grid-cols-3 items-center gap-2 text-center text-xs"
                    >
                        <span className="font-semibold text-white tabular-nums">
                            {local}
                        </span>
                        <span className="text-white/55">{label}</span>
                        <span className="font-semibold text-white tabular-nums">
                            {visitor}
                        </span>
                    </div>
                ))}
            </div>
            {players.length > 0 && (
                <details className="mt-5 rounded-xl border border-white/10 p-3">
                    <summary className="cursor-pointer text-sm font-semibold text-brand-400">
                        Proyecciones de jugadores ({players.length})
                    </summary>
                    <div className="mt-3 max-h-96 overflow-auto">
                        <table className="w-full text-left text-xs">
                            <thead className="text-white/55">
                                <tr>
                                    <th className="pb-2">Jugador</th>
                                    <th className="pb-2 text-right">
                                        Yds. tierra
                                    </th>
                                    <th className="pb-2 text-right">
                                        Yds. rec.
                                    </th>
                                    <th className="pb-2 text-right">Rec.</th>
                                    <th className="pb-2 text-right">TD</th>
                                </tr>
                            </thead>
                            <tbody>
                                {players.map((player) => (
                                    <tr
                                        key={player.player_name}
                                        className="border-t border-white/5"
                                    >
                                        <td className="py-2 pr-2">
                                            {player.player_name}
                                            <span className="block text-white/45">
                                                {player.team} ·{' '}
                                                {player.sample_player} partidos
                                                {!player.available
                                                    ? ' · ' +
                                                      player.injury_status
                                                    : ''}
                                            </span>
                                        </td>
                                        {[
                                            'Yardas terrestres',
                                            'Yardas de recepción',
                                            'Recepciones',
                                            'Touchdowns por jugadores',
                                        ].map((market) => (
                                            <td
                                                key={market}
                                                className="text-right tabular-nums"
                                            >
                                                {player.available
                                                    ? (player.means[
                                                          market
                                                      ]?.toFixed(1) ?? '—')
                                                    : '—'}
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <p className="mt-2 text-xs text-white/45">
                        Proyecciones históricas condicionadas a participación.
                        Disponibilidad por confirmar.
                    </p>
                </details>
            )}
            <p className="mt-4 text-xs text-white/50">
                {model.training_games.toLocaleString('es-MX')} partidos de
                entrenamiento ·{' '}
                {model.weather_applied
                    ? 'Clima incorporado'
                    : 'Sin ajuste de clima exterior'}{' '}
                · Estimación experimental. EPA mide el cambio en puntos
                esperados por jugada.
            </p>
            <p className="mt-1 text-xs text-white/45">
                Datos{' '}
                <a
                    href="https://nflverse.com/data.html"
                    target="_blank"
                    rel="noreferrer"
                    className="text-brand-400 hover:underline"
                >
                    nflverse
                </a>{' '}
                (
                <a
                    href="https://creativecommons.org/licenses/by/4.0/"
                    target="_blank"
                    rel="noreferrer"
                    className="underline"
                >
                    CC BY 4.0
                </a>
                ), procesados por PixelStats.
            </p>
        </Panel>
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
                        <p className="mt-1 text-2xl font-bold text-brand-400 tabular-nums">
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
                        className="bg-brand-500"
                        style={{ width: probability(result.home) }}
                    />
                    <div
                        className="bg-muted-500"
                        style={{ width: probability(result.draw) }}
                    />
                    <div
                        className="bg-info-500"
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
                        className="bg-brand-500"
                        style={{ width: percent + '%' }}
                    />
                    <div
                        className="bg-muted-500"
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
    league = 'nfl',
}: {
    game: SportsGame;
    analysis: Analysis | null;
    busy: boolean;
    league?: RecommendationLeague;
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
                                ? 'mb-3 rounded-lg border border-success-500/20 bg-success-500/5 p-3 text-xs text-success-300'
                                : 'mb-3 rounded-lg border border-warning-500/20 bg-warning-500/5 p-3 text-xs text-warning-300'
                        }
                    >
                        {analysis.marketDataAvailable
                            ? 'Análisis retrospectivo con cuotas prepartido guardadas. Sus resultados forman parte del historial de desarrollo de Picks IA.'
                            : 'Análisis retrospectivo sin cuotas prepartido guardadas. No es posible generar ni validar picks o parlay.'}
                    </p>
                )}
                <p className="text-xl font-bold text-brand-400">
                    {analysis.content.headline}
                </p>
                <p className="mt-3 text-sm leading-7 text-white/75">
                    {analysis.content.summary}
                </p>
                <div className="mt-5 grid grid-cols-1 gap-3 md:grid-cols-2">
                    <div className="rounded-xl border border-brand-500/20 bg-brand-500/5 p-4">
                        <h3 className="mb-2 font-semibold text-brand-400">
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
                    <div className="rounded-xl border border-warning-500/20 bg-warning-500/5 p-4">
                        <h3 className="mb-2 font-semibold text-warning-300">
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
            {analysis.pointModel && (
                <NflPointModelPanel model={analysis.pointModel} game={game} />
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
                                league={league}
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
            <Panel title="Parlay recomendado" className="border-brand-500/30">
                {parlay ? (
                    <PickCard
                        game={game}
                        pick={parlay}
                        sources={analysis.sources}
                        league={league}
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
            <details className="group rounded-2xl border border-white/5 bg-surface p-5 shadow-xl shadow-black/20">
                <summary className="flex cursor-pointer list-none items-center justify-between gap-3 [&::-webkit-details-marker]:hidden">
                    <span className="flex items-center gap-3">
                        <span className="h-5 w-1 rounded-full bg-brand-500" />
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
                                className="text-sm text-warning-400 hover:underline"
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
    league,
}: {
    game: SportsGame;
    pick: GamePick;
    sources: Source[];
    league: RecommendationLeague;
}) {
    const { auth } = usePage().props;
    const destination = portfolioIndex.url({
        query: { recommendation_league: league, recommendation_pick: pick.id },
    });

    return (
        <div className="rounded-xl border border-brand-500/20 bg-brand-500/[0.03] p-4">
            <div className="mb-3 flex items-center justify-between gap-2">
                <span className="text-xs font-bold text-brand-400 uppercase">
                    {marketLabel(pick.market)}
                </span>
                <span className="rounded-md bg-white/5 px-2 py-1 text-xs text-white/65">
                    {resultLabel(pick.result)}
                </span>
            </div>
            {pick.settlement_reason && (
                <p className="mb-3 text-xs text-warning-300">
                    {pick.settlement_reason}
                </p>
            )}
            {pick.recommendation_review && (
                <RecommendationReviewInfo
                    game={game}
                    review={pick.recommendation_review}
                    parlay={pick.type === 'parlay'}
                />
            )}
            {pick.type === 'individual' ? (
                <>
                    <p className="text-lg font-bold">
                        {selectionLabel(
                            game,
                            pick.selection,
                            pick.line,
                            pick.legs?.[0],
                        )}
                    </p>
                    {pick.odds !== null && (
                        <>
                            <p className="my-2 text-2xl font-bold text-brand-400">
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
                            <PriceComparisonInfo
                                comparison={pick.price_comparison}
                            />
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
                            <p className="text-2xl font-bold text-brand-400">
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
                            {selectionLabel(game, leg.selection, leg.line, leg)}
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
                <p className="mt-3 text-xs text-warning-300">
                    Riesgo: {pick.risk}
                </p>
            )}
            <SourceLinks refs={pick.source_refs ?? []} sources={sources} />
            <Link
                href={destination}
                title={
                    !auth.user
                        ? 'Inicia sesión para registrar esta apuesta'
                        : !auth.user.email_verified_at
                          ? 'Verifica tu correo para registrar esta apuesta'
                          : undefined
                }
                className="mt-4 flex w-full items-center justify-center gap-2 rounded-lg border border-brand-500/40 bg-brand-500/10 px-3 py-2.5 text-sm font-semibold !text-brand-400 transition hover:bg-brand-500/20"
            >
                <Wallet size={16} /> Agregar al portafolio
            </Link>
        </div>
    );
}

function RecommendationReviewInfo({
    game,
    review,
    parlay,
}: {
    game: SportsGame;
    review: NonNullable<GamePick['recommendation_review']>;
    parlay: boolean;
}) {
    const current = review.status === 'current';

    return (
        <div
            className={
                'mb-4 rounded-lg border p-3 ' +
                (current
                    ? 'border-success-500/20 bg-success-500/5'
                    : 'border-warning-500/20 bg-warning-500/5')
            }
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <span
                    className={
                        'text-xs font-bold ' +
                        (current ? 'text-success-300' : 'text-warning-300')
                    }
                >
                    Vigencia local: {review.label}
                </span>
                {review.as_of && (
                    <span className="text-[11px] text-white/40">
                        Cuotas al {dateTime(review.as_of)}
                    </span>
                )}
            </div>
            <p className="mt-2 text-xs leading-5 text-white/65">
                {review.message}
            </p>
            <div className="mt-2 space-y-2">
                {review.legs.map((leg, index) => (
                    <div
                        key={index}
                        className="border-t border-white/5 pt-2 text-xs text-white/60"
                    >
                        {parlay && (
                            <p className="mb-1 text-white/75">
                                {selectionLabel(game, leg.selection, leg.line, {
                                    team_side: leg.team_side ?? undefined,
                                    player_name: leg.player_name ?? undefined,
                                })}
                            </p>
                        )}
                        {leg.current_offer && (
                            <p>
                                Disponible ahora:{' '}
                                {selectionLabel(
                                    game,
                                    leg.current_offer.selection,
                                    leg.current_offer.line,
                                    {
                                        team_side:
                                            leg.current_offer.team_side ??
                                            undefined,
                                        player_name:
                                            leg.current_offer.player_name ??
                                            undefined,
                                    },
                                )}{' '}
                                · {leg.current_offer.odds.toFixed(2)} ·{' '}
                                {leg.current_offer.bookmaker}
                            </p>
                        )}
                        {leg.movement_percent !== null && (
                            <p>
                                Movimiento de cuota:{' '}
                                {leg.movement_percent > 0 ? '+' : ''}
                                {leg.movement_percent.toFixed(2)}%
                            </p>
                        )}
                        {leg.current_probability !== null && (
                            <p>
                                Probabilidad estimada actual:{' '}
                                {(leg.current_probability * 100).toFixed(1)}%
                                {leg.probability_change_points !== null && (
                                    <>
                                        {' '}
                                        (
                                        {leg.probability_change_points > 0
                                            ? '+'
                                            : ''}
                                        {leg.probability_change_points.toFixed(
                                            1,
                                        )}
                                        puntos)
                                    </>
                                )}
                            </p>
                        )}
                        {leg.current_expected_return !== null && (
                            <p>
                                Retorno teórico actual:{' '}
                                {(leg.current_expected_return * 100).toFixed(1)}
                                %
                            </p>
                        )}
                        {leg.current_offer &&
                            leg.current_probability === null && (
                                <p>
                                    No hay un modelo probabilístico local para
                                    este mercado.
                                </p>
                            )}
                    </div>
                ))}
            </div>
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
        <section className="rounded-2xl border border-white/5 bg-surface p-5 shadow-xl shadow-black/20">
            <div className="mb-6 flex flex-wrap items-center justify-between gap-2 text-xs text-white/55">
                <span>
                    {sport === 'football' ? 'Premier League' : 'NFL'} ·{' '}
                    {game.week ?? game.stage ?? game.season}
                </span>
                <div className="flex flex-wrap items-center justify-end gap-2">
                    {game.pickOutcome && (
                        <PickOutcomeTag outcome={game.pickOutcome} />
                    )}
                    <span className="rounded-lg bg-brand-500/10 px-3 py-1 text-brand-400">
                        {statusLabel(game)}
                    </span>
                </div>
            </div>
            <div className="grid grid-cols-[1fr_auto_1fr] items-center gap-3">
                <HeroTeam team={game.home} side="Local" sport={sport} />
                <div className="text-center">
                    <p className="text-2xl font-bold text-brand-400 sm:text-3xl">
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
