import { router } from '@inertiajs/react';
import { CheckCircle2, CircleMinus, Clock3, XCircle } from 'lucide-react';
import { EmptyState, Panel, TeamLogo } from '@/components/nfl-ui';
import { StatRow } from '@/components/sports-detail';
import { dateTime, marketLabel, resultLabel, selectionLabel } from '@/lib/nfl';
import type { SportsGame } from '@/types/nfl';
import type {
    PostMatchReview,
    ReviewMetric,
    ReviewPick,
} from '@/types/post-match-review';

const modeLabels = {
    pregame: 'Pronóstico prepartido',
    retrospective: 'Reconstrucción retrospectiva',
    rescheduled: 'Pronóstico de una fecha anterior',
    none: 'Sin pronóstico guardado',
};

const resultStyle: Record<string, string> = {
    won: 'border-success-500/25 bg-success-500/10 text-success-300',
    lost: 'border-danger-500/25 bg-danger-500/10 text-danger-300',
    push: 'border-white/15 bg-white/5 text-white/70',
    void: 'border-white/15 bg-white/5 text-white/70',
};

const neutralStyle = 'border-warning-500/25 bg-warning-500/10 text-warning-300';
const numberFormat = new Intl.NumberFormat('es-MX', {
    maximumFractionDigits: 2,
});

function number(value: number): string {
    return numberFormat.format(value);
}

function ResultTag({ result }: { result: string }) {
    return (
        <span
            className={
                'shrink-0 rounded-md border px-2 py-1 text-xs font-semibold ' +
                (resultStyle[result] ?? neutralStyle)
            }
        >
            {resultLabel(result)}
        </span>
    );
}

function PickReviewCard({
    pick,
    game,
}: {
    pick: ReviewPick;
    game: SportsGame;
}) {
    const title = pick.type === 'parlay' ? 'Parlay' : marketLabel(pick.market);

    return (
        <article className="rounded-xl border border-white/10 bg-white/[0.025] p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="font-semibold text-white">{title}</p>
                <ResultTag result={pick.result} />
            </div>
            {pick.legs.length ? (
                <div className="mt-3 space-y-2">
                    {pick.legs.map((leg, index) => (
                        <div
                            key={`${pick.pick_id}-${index}`}
                            className="rounded-lg border border-white/[0.06] bg-panel p-3"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div className="min-w-0">
                                    {pick.type === 'parlay' && (
                                        <p className="text-xs text-white/45">
                                            {marketLabel(leg.market)}
                                        </p>
                                    )}
                                    <p className="text-sm font-medium">
                                        {selectionLabel(
                                            game,
                                            leg.selection,
                                            leg.line ?? null,
                                            leg,
                                        )}
                                    </p>
                                </div>
                                <ResultTag result={leg.result} />
                            </div>
                            <p className="mt-2 text-xs text-white/60">
                                {leg.observed_label}{' '}
                                <span className="font-semibold text-white">
                                    {leg.observed == null
                                        ? 'Sin dato comprobable'
                                        : typeof leg.observed === 'number'
                                          ? number(leg.observed)
                                          : leg.observed}
                                </span>
                            </p>
                            {leg.reference_value != null &&
                                leg.line_difference != null && (
                                    <p className="mt-1 text-xs text-white/60">
                                        Referencia {number(leg.reference_value)}{' '}
                                        · Diferencia{' '}
                                        {leg.line_difference > 0 ? '+' : ''}
                                        {number(leg.line_difference)}
                                    </p>
                                )}
                            {leg.probability != null && (
                                <p className="mt-1 text-xs text-white/50">
                                    Probabilidad condicional estimada{' '}
                                    {number(leg.probability * 100)}%
                                    {leg.model_version &&
                                        ' · ' + leg.model_version}
                                </p>
                            )}
                            {leg.projection != null &&
                                typeof leg.observed === 'number' && (
                                    <p className="mt-1 text-xs text-white/50">
                                        Proyección {number(leg.projection)} ·
                                        Diferencia{' '}
                                        {number(leg.observed - leg.projection)}
                                    </p>
                                )}
                        </div>
                    ))}
                </div>
            ) : (
                <p className="mt-2 text-xs text-white/45">
                    Sin selecciones registradas.
                </p>
            )}
            {pick.type === 'parlay' &&
                !['won', 'lost', 'push', 'void'].includes(pick.result) && (
                    <p className="mt-3 text-xs text-warning-300">
                        La liquidación de la combinación sigue pendiente de
                        información o de las reglas aplicables.
                    </p>
                )}
            {pick.reasoning && (
                <details className="mt-3 text-sm text-white/65">
                    <summary className="cursor-pointer font-medium text-white/70">
                        Fundamento original
                    </summary>
                    <p className="mt-2 leading-6">{pick.reasoning}</p>
                    {pick.risk && (
                        <p className="mt-2 text-xs text-warning-300">
                            {pick.risk}
                        </p>
                    )}
                </details>
            )}
            {pick.odds != null && (
                <p className="mt-3 text-xs text-white/50">
                    Cuota publicada {pick.odds.toFixed(2)}
                    {pick.bookmaker && ' · ' + pick.bookmaker}
                </p>
            )}
        </article>
    );
}

function Metrics({
    metrics,
    game,
    source,
}: {
    metrics: ReviewMetric[];
    game: SportsGame;
    source: ReviewMetric['source'];
}) {
    const rows = metrics.filter((row) => row.source === source);

    if (!rows.length) {
        return null;
    }

    return (
        <div className="overflow-x-auto rounded-lg border border-white/10">
            <table className="w-full min-w-[490px] text-left text-xs">
                <thead className="bg-white/5 text-white/55">
                    <tr>
                        <th className="px-3 py-3">
                            {source === 'model'
                                ? 'Proyección del modelo'
                                : 'Promedio previo'}
                        </th>
                        <th className="px-3 py-3 text-right">Referencia</th>
                        <th className="px-3 py-3 text-right">Real</th>
                        <th className="px-3 py-3 text-right">Diferencia</th>
                    </tr>
                </thead>
                <tbody>
                    {rows.map((metric) => (
                        <tr
                            key={`${metric.side}-${metric.label}`}
                            className="border-t border-white/5"
                        >
                            <td className="px-3 py-3">
                                <p className="font-medium text-white">
                                    {metric.label}
                                </p>
                                <p className="mt-1 text-white/45">
                                    {metric.side === 'match'
                                        ? 'Encuentro'
                                        : game[metric.side].name}
                                    {metric.sample != null
                                        ? ` · ${metric.sample} partidos`
                                        : ''}
                                </p>
                            </td>
                            <td className="px-3 py-3 text-right text-white/70">
                                {number(metric.expected)}
                            </td>
                            <td className="px-3 py-3 text-right font-semibold">
                                {number(metric.actual)}
                            </td>
                            <td className="px-3 py-3 text-right text-white/80">
                                {metric.difference > 0 ? '+' : ''}
                                {number(metric.difference)}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

export default function PostMatchReviewPanel({
    game,
    review,
    sport,
}: {
    game: SportsGame;
    review: PostMatchReview | null;
    sport: 'nfl' | 'football';
}) {
    if (!review) {
        return (
            <Panel title="Análisis posterior">
                <EmptyState>
                    La evaluación estará disponible cuando se procesen los datos
                    finales del encuentro.
                </EmptyState>
                <button
                    type="button"
                    onClick={() => router.reload({ only: ['postMatchReview'] })}
                    className="mt-3 text-sm font-medium text-success-400 hover:underline"
                >
                    Consultar de nuevo
                </button>
            </Panel>
        );
    }

    const results = [
        {
            label: 'Acertados',
            value: review.counts.won,
            Icon: CheckCircle2,
            color: 'text-success-400',
        },
        {
            label: 'Fallados',
            value: review.counts.lost,
            Icon: XCircle,
            color: 'text-danger-400',
        },
        {
            label: 'Push / anulados',
            value: review.counts.push + review.counts.void,
            Icon: CircleMinus,
            color: 'text-white/70',
        },
        {
            label: 'Sin resolver',
            value: review.counts.unresolved,
            Icon: Clock3,
            color: 'text-warning-300',
        },
    ];
    const confirmed = review.picks.filter((pick) => pick.result === 'won');
    const differences = review.picks.filter((pick) => pick.result === 'lost');
    const other = review.picks.filter(
        (pick) => !['won', 'lost'].includes(pick.result),
    );

    return (
        <div className="space-y-5">
            <Panel
                title="Evaluación posterior"
                subtitle={`Archivo final confirmado · ${dateTime(review.confirmed_at)}`}
            >
                <div className="grid grid-cols-[1fr_auto_1fr] items-center gap-3 rounded-xl border border-white/10 bg-white/[0.025] p-4 text-center">
                    <div className="flex min-w-0 flex-col items-center gap-2">
                        <TeamLogo team={game.home} sport={sport} />
                        <p className="text-xs font-medium sm:text-sm">
                            {game.home.name}
                        </p>
                    </div>
                    <div>
                        <p className="text-3xl font-bold text-success-400">
                            {review.score.home} – {review.score.away}
                        </p>
                        <p className="mt-1 text-xs text-white/45">
                            Marcador definitivo
                        </p>
                    </div>
                    <div className="flex min-w-0 flex-col items-center gap-2">
                        <TeamLogo team={game.away} sport={sport} />
                        <p className="text-xs font-medium sm:text-sm">
                            {game.away.name}
                        </p>
                    </div>
                </div>
                <div className="mt-4 flex flex-wrap items-center gap-2 text-xs">
                    <span
                        className={
                            'rounded-full border px-2.5 py-1 font-medium ' +
                            (review.mode === 'pregame'
                                ? 'border-success-500/30 text-success-300'
                                : 'border-warning-500/25 text-warning-300')
                        }
                    >
                        {modeLabels[review.mode]}
                    </span>
                    {review.forecast && (
                        <span className="text-white/50">
                            Publicado {dateTime(review.forecast.generated_at)}
                        </span>
                    )}
                </div>
                {review.forecast?.headline && (
                    <p className="mt-3 text-sm font-medium text-white/75">
                        {review.forecast.headline}
                    </p>
                )}
                {review.forecast?.summary && (
                    <details className="mt-2 text-sm text-white/65">
                        <summary className="cursor-pointer text-xs font-medium text-white/60">
                            Resumen original
                        </summary>
                        <p className="mt-2 leading-6">
                            {review.forecast.summary}
                        </p>
                    </details>
                )}
                {review.mode !== 'pregame' && (
                    <p className="mt-2 text-xs text-white/50">
                        {review.mode === 'none'
                            ? 'El archivo final permite consultar las estadísticas del encuentro.'
                            : 'Comparación ilustrativa de la versión guardada, fuera de la muestra de evaluación prepartido.'}
                    </p>
                )}
                <div className="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-4">
                    {results.map(({ label, value, Icon, color }) => (
                        <div
                            key={label}
                            className="rounded-lg border border-white/10 p-3"
                        >
                            <Icon size={17} className={color} />
                            <p className={'mt-2 text-xl font-bold ' + color}>
                                {value}
                            </p>
                            <p className="text-xs text-white/55">{label}</p>
                        </div>
                    ))}
                </div>
            </Panel>
            {review.picks.length > 0 && (
                <Panel
                    title="Comparación de picks y parlays"
                    subtitle="Resultado del pronóstico y evidencia observada en cada selección"
                >
                    {[
                        { title: 'Coincidencias', picks: confirmed },
                        { title: 'Diferencias', picks: differences },
                        { title: 'Otras liquidaciones', picks: other },
                    ]
                        .filter((group) => group.picks.length > 0)
                        .map((group) => (
                            <div key={group.title} className="mb-5 last:mb-0">
                                <h3 className="mb-3 text-sm font-semibold text-white/70">
                                    {group.title} · {group.picks.length}
                                </h3>
                                <div className="grid gap-3 2xl:grid-cols-2">
                                    {group.picks.map((pick) => (
                                        <PickReviewCard
                                            key={pick.pick_id}
                                            pick={pick}
                                            game={game}
                                        />
                                    ))}
                                </div>
                            </div>
                        ))}
                </Panel>
            )}
            <Panel
                title="Factores y rendimiento observado"
                subtitle="Comparación de las referencias cuantitativas guardadas con el resultado definitivo"
            >
                <div className="space-y-4">
                    {review.forecast?.model_version && (
                        <p className="text-xs text-white/60">
                            Modelo original {review.forecast.model_version}
                            {review.forecast.sample_home != null &&
                                review.forecast.sample_away != null &&
                                ` · Muestra ${review.forecast.sample_home} local / ${review.forecast.sample_away} visitante`}
                        </p>
                    )}
                    {review.metrics.length ? (
                        <>
                            <Metrics
                                metrics={review.metrics}
                                game={game}
                                source="model"
                            />
                            <Metrics
                                metrics={review.metrics}
                                game={game}
                                source="recent"
                            />
                            <p className="text-xs text-white/45">
                                Diferencia calculada como valor real menos la
                                referencia. Los promedios y proyecciones
                                representan expectativas, sujetas a variación en
                                cada partido.
                            </p>
                        </>
                    ) : (
                        <EmptyState>
                            El pronóstico guardado carece de referencias
                            numéricas de modelo o forma reciente comparables.
                        </EmptyState>
                    )}
                    {!!review.forecast?.factors.length && (
                        <details className="rounded-lg border border-white/10 p-3">
                            <summary className="cursor-pointer text-sm font-medium text-white/75">
                                Factores citados en el análisis original
                            </summary>
                            <ul className="mt-3 space-y-2 text-sm text-white/65">
                                {review.forecast.factors.map(
                                    (factor, index) => (
                                        <li
                                            key={index}
                                            className="border-l-2 border-white/15 pl-3"
                                        >
                                            {factor}
                                        </li>
                                    ),
                                )}
                            </ul>
                            <p className="mt-3 text-xs text-white/45">
                                Contexto registrado al elaborar el análisis. Las
                                coincidencias y diferencias verificables se
                                muestran en las selecciones y comparativas
                                anteriores.
                            </p>
                        </details>
                    )}
                </div>
            </Panel>
            {!!review.observations?.length && (
                <Panel title="Claves estadísticas del resultado">
                    <div className="grid gap-3 lg:grid-cols-2">
                        {review.observations.map((observation) => (
                            <div
                                key={observation.label}
                                className="rounded-lg border border-white/10 p-3"
                            >
                                <p className="text-xs text-white/50">
                                    {observation.label}
                                </p>
                                <p className="mt-1 text-sm font-semibold">
                                    {game[observation.leader].name} ·{' '}
                                    {number(observation[observation.leader])}
                                </p>
                                <p className="mt-1 text-xs text-white/55">
                                    {observation.lower_is_better
                                        ? 'Menor registro'
                                        : 'Mayor registro'}{' '}
                                    · {number(observation.home)} –{' '}
                                    {number(observation.away)} (local –
                                    visitante)
                                </p>
                                <p
                                    className={
                                        'mt-2 text-xs font-medium ' +
                                        (observation.relation === 'aligned'
                                            ? 'text-success-300'
                                            : observation.relation ===
                                                'contrast'
                                              ? 'text-warning-300'
                                              : 'text-white/60')
                                    }
                                >
                                    {observation.relation === 'aligned'
                                        ? 'El equipo que lideró también ganó.'
                                        : observation.relation === 'contrast'
                                          ? 'La ventaja estadística correspondió al equipo que perdió.'
                                          : 'El marcador terminó empatado.'}
                                </p>
                            </div>
                        ))}
                    </div>
                </Panel>
            )}
            <Panel
                title="Estadísticas finales"
                subtitle="Datos del encuentro archivado"
            >
                {review.statistics.length ? (
                    <div className="space-y-3">
                        <div className="flex justify-between text-xs font-medium text-white/55">
                            <span>{game.home.name}</span>
                            <span>{game.away.name}</span>
                        </div>
                        {review.statistics.map((stat) => (
                            <StatRow key={stat.label} stat={stat} />
                        ))}
                    </div>
                ) : (
                    <EmptyState>
                        No hay estadísticas finales adicionales disponibles.
                    </EmptyState>
                )}
            </Panel>
            <Panel title="Registro para mejora del modelo">
                <p className="text-sm text-white/65">
                    {review.learning.individual_results} selecciones
                    individuales prepartido con resultado verificable ·{' '}
                    {review.learning.calibration_count} con probabilidad del
                    modelo.
                </p>
                {review.learning.mean_brier != null && (
                    <p className="mt-2 text-sm text-white/65">
                        Error Brier medio de la muestra{' '}
                        <span className="font-semibold text-white">
                            {review.learning.mean_brier.toFixed(4)}
                        </span>
                    </p>
                )}
                <p className="mt-3 text-xs text-white/45">
                    Se guardan las observaciones, los resultados y las
                    diferencias para su evaluación histórica. La calibración
                    requiere una muestra de muchos partidos.
                </p>
                {review.reviewed_at && (
                    <p className="mt-2 text-xs text-white/45">
                        Evaluación actualizada {dateTime(review.reviewed_at)}
                    </p>
                )}
            </Panel>
        </div>
    );
}
