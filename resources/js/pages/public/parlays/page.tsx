import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    Button,
    ConfigProvider,
    Input,
    InputNumber,
    Select,
    Tag,
    theme,
} from 'antd';
import {
    Calculator,
    CircleAlert,
    Plus,
    Search,
    Trash2,
    Wallet,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { EmptyState, Panel, TeamLogo } from '@/components/nfl-ui';
import { dateTime, marketLabel, selectionLabel } from '@/lib/nfl';
import { login } from '@/routes';
import { evaluate, markets, store } from '@/routes/parlays';
import { notice } from '@/routes/verification';
import type {
    ParlayCatalog,
    ParlayEvaluation,
    ParlayLeg,
    ParlayMatch,
    ParlayQuote,
    ParlayReference,
} from '@/types/parlays';
import type { RecommendationLeague } from '@/types/portfolio';

type Props = {
    matches: ParlayMatch[];
    initialMatch: Pick<ParlayReference, 'league' | 'match_id'> | null;
    timezone: string;
    maxLegs: number;
};
type RequestState<T> = { key: string; data: T | null; error: string | null };
const leagueNames = { nfl: 'NFL', football: 'Premier League' };
const methodNames: Record<string, string> = {
    football_poisson: 'Escenarios de goles Poisson',
    nfl_residuals: 'Errores históricos pareados de NFL',
    individual_model: 'Modelo individual',
    independent_matches: 'Independencia entre encuentros',
    incompatible: 'Incompatible',
    insufficient: 'Sin modelo conjunto disponible',
};
const PAGE_SIZE = 12;
const currency = new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
});

function prob(value: number | null | undefined, digits = 1): string {
    return value == null ? '—' : (value * 100).toFixed(digits) + '%';
}

function signed(value: number | null | undefined): string {
    return value == null ? '—' : (value > 0 ? '+' : '') + prob(value);
}

function matchKey(match: ParlayMatch): string {
    return `${match.league}|${match.id}`;
}

function legKey(leg: ParlayReference): string {
    return `${leg.league}|${leg.match_id}|${leg.selection_id}`;
}

function clientId(): string {
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    const hex = Array.from(bytes, (byte) =>
        byte.toString(16).padStart(2, '0'),
    ).join('');

    return [
        hex.slice(0, 8),
        hex.slice(8, 12),
        hex.slice(12, 16),
        hex.slice(16, 20),
        hex.slice(20),
    ].join('-');
}

async function localJson<T>(url: string, signal: AbortSignal): Promise<T> {
    const response = await fetch(url, {
        signal,
        headers: { Accept: 'application/json' },
    });

    if (!response.ok) {
        const data = (await response.json().catch(() => null)) as {
            message?: string;
        } | null;

        throw new Error(
            data?.message ?? 'No se pudo consultar el registro local.',
        );
    }

    return (await response.json()) as T;
}

function QuoteCard({
    quote,
    match,
    selected,
    disabled,
    onToggle,
}: {
    quote: ParlayQuote;
    match: ParlayMatch;
    selected: boolean;
    disabled: boolean;
    onToggle: () => void;
}) {
    const estimate = quote.estimate;

    return (
        <article
            className={
                'rounded-xl border p-3 transition ' +
                (selected
                    ? 'border-green-500/40 bg-green-500/5'
                    : 'border-white/10 bg-[#10171f]')
            }
        >
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="text-xs text-white/50">
                        {marketLabel(quote.market)}
                    </p>
                    <p className="mt-1 text-sm font-semibold break-words">
                        {selectionLabel(
                            match,
                            quote.selection,
                            quote.line,
                            quote,
                        )}
                    </p>
                    <div className="mt-2 flex flex-wrap gap-1.5">
                        {quote.recommended && (
                            <Tag color="green">Pick recomendado</Tag>
                        )}
                        {quote.stale && <Tag color="gold">Cuota antigua</Tag>}
                        {estimate?.conditional_on_playing && (
                            <Tag>Si participa</Tag>
                        )}
                    </div>
                </div>
                <button
                    type="button"
                    onClick={onToggle}
                    disabled={disabled}
                    aria-label={
                        selected ? 'Quitar selección' : 'Agregar selección'
                    }
                    aria-pressed={selected}
                    className={
                        'grid size-9 shrink-0 place-items-center rounded-lg border transition disabled:opacity-40 ' +
                        (selected
                            ? 'border-green-500/50 bg-green-500/15 text-green-400'
                            : 'border-white/10 text-white/70 hover:border-green-500/50 hover:text-green-400')
                    }
                >
                    {selected ? <Trash2 size={16} /> : <Plus size={18} />}
                </button>
            </div>
            <div className="mt-3 grid grid-cols-3 gap-2 border-t border-white/5 pt-3 text-xs">
                <div>
                    <p className="text-white/45">Cuota guardada</p>
                    <p className="mt-1 font-bold text-green-400">
                        {quote.odds.toFixed(2)}
                    </p>
                    <p
                        className="mt-1 truncate text-white/45"
                        title={quote.bookmaker}
                    >
                        {quote.bookmaker}
                    </p>
                </div>
                <div>
                    <p className="text-white/45">Modelo</p>
                    <p className="mt-1 font-semibold">
                        {prob(estimate?.conditional_win_probability)}
                    </p>
                    <p className="mt-1 text-white/45">
                        {estimate ? 'Si hay decisión' : 'Sin estimación'}
                    </p>
                </div>
                <div>
                    <p className="text-white/45">Implícita</p>
                    <p className="mt-1 font-semibold">{prob(1 / quote.odds)}</p>
                    <p className="mt-1 text-white/45">
                        {estimate
                            ? 'EV ' + signed(estimate.expected_return)
                            : quote.market_probability != null
                              ? 'Consenso ' + prob(quote.market_probability)
                              : 'Precio observado'}
                    </p>
                </div>
            </div>
            <p className="mt-2 text-[11px] text-white/45">
                Observada {dateTime(quote.observed_at)}
            </p>
            {quote.reasoning && (
                <details className="mt-3 text-xs text-white/65">
                    <summary className="cursor-pointer text-white/55">
                        Fundamento guardado
                    </summary>
                    <p className="mt-2 leading-5">{quote.reasoning}</p>
                </details>
            )}
        </article>
    );
}

function EvaluationPanel({
    review,
    pending,
    error,
}: {
    review: ParlayEvaluation | null;
    pending: boolean;
    error: string | null;
}) {
    if (error) {
        return (
            <p
                role="alert"
                className="rounded-lg border border-red-500/25 bg-red-500/5 p-3 text-sm text-red-300"
            >
                {error}
            </p>
        );
    }

    if (pending) {
        return (
            <div className="rounded-lg border border-white/10 p-4 text-center text-sm text-white/55">
                Calculando con los datos locales…
            </div>
        );
    }

    if (!review) {
        return (
            <EmptyState>
                Agrega una selección para calcular su probabilidad y valor
                esperado.
            </EmptyState>
        );
    }

    const distribution = review.distribution;
    const outcome =
        review.value === 'positive'
            ? 'Valor teórico positivo'
            : review.value === 'negative'
              ? 'Valor teórico negativo'
              : review.value === 'neutral'
                ? 'Equilibrio teórico'
                : 'Valor indeterminado';

    return (
        <div className="space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <Tag color={review.compatible ? 'green' : 'red'}>
                    {review.compatible
                        ? 'Selecciones compatibles'
                        : 'Combinación incompatible'}
                </Tag>
                <Tag
                    color={
                        review.value === 'positive'
                            ? 'green'
                            : review.value === 'negative'
                              ? 'red'
                              : 'default'
                    }
                >
                    {outcome}
                </Tag>
            </div>
            <div className="grid grid-cols-2 gap-2">
                <div className="rounded-lg border border-green-500/20 bg-green-500/5 p-3">
                    <p className="text-xs text-white/55">Acertar todas</p>
                    <p className="mt-1 text-2xl font-bold text-green-400">
                        {prob(distribution?.win)}
                    </p>
                </div>
                <div className="rounded-lg border border-red-500/15 bg-red-500/5 p-3">
                    <p className="text-xs text-white/55">Riesgo de perder</p>
                    <p className="mt-1 text-2xl font-bold text-red-300">
                        {prob(distribution?.loss)}
                    </p>
                </div>
                <div className="rounded-lg border border-white/10 p-3">
                    <p className="text-xs text-white/55">
                        Cuota justa estimada
                    </p>
                    <p className="mt-1 text-lg font-semibold">
                        {review.fair_odds?.toFixed(2) ?? '—'}
                    </p>
                </div>
                <div className="rounded-lg border border-white/10 p-3">
                    <p className="text-xs text-white/55">Retorno esperado</p>
                    <p
                        className={
                            'mt-1 text-lg font-semibold ' +
                            (review.value === 'positive'
                                ? 'text-green-400'
                                : review.value === 'negative'
                                  ? 'text-red-300'
                                  : 'text-white')
                        }
                    >
                        {signed(review.expected_return)}
                    </p>
                </div>
            </div>
            {distribution && (
                <>
                    <div
                        className="flex h-2 overflow-hidden rounded-full bg-white/5"
                        aria-label="Distribución de escenarios"
                    >
                        <span
                            className="bg-green-500"
                            style={{ width: distribution.win * 100 + '%' }}
                        />
                        <span
                            className="bg-red-400"
                            style={{ width: distribution.loss * 100 + '%' }}
                        />
                        <span
                            className="bg-slate-400"
                            style={{ width: distribution.refund * 100 + '%' }}
                        />
                        <span
                            className="bg-amber-400"
                            style={{ width: distribution.partial * 100 + '%' }}
                        />
                    </div>
                    <p className="text-xs text-white/50">
                        Devolución total {prob(distribution.refund)} · Reducción
                        parcial {prob(distribution.partial)}
                    </p>
                </>
            )}
            {!distribution && review.bounds && (
                <div className="rounded-lg border border-white/10 p-3 text-xs text-white/65">
                    Rango matemático de la probabilidad conjunta, sin asumir
                    independencia: {prob(review.bounds.min)} –{' '}
                    {prob(review.bounds.max)}. Falta evidencia para una
                    estimación puntual.
                </div>
            )}
            {!distribution && !review.bounds && review.compatible && (
                <p className="text-xs text-white/55">
                    Evidencia estadística insuficiente para calcular la
                    probabilidad conjunta.
                </p>
            )}
            {review.implied_probability != null && (
                <p className="text-xs text-white/60">
                    Probabilidad implícita de la cuota introducida{' '}
                    {prob(review.implied_probability)}.
                </p>
            )}
            {review.return_range && (
                <div className="rounded-lg border border-amber-500/20 bg-amber-500/5 p-3 text-xs text-amber-200">
                    <p className="font-semibold">
                        Rango de retorno teórico{' '}
                        {signed(review.return_range.min)} a{' '}
                        {signed(review.return_range.max)}
                    </p>
                    <p className="mt-1">
                        Escenarios de pago parcial entre devolución de la
                        inversión y pago completo. Las reglas y la cuota
                        reducida reales determinan el retorno.
                    </p>
                    {review.conservative_fair_odds != null && (
                        <p className="mt-1">
                            Cuota de equilibrio suponiendo devolución en
                            escenarios parciales:{' '}
                            {review.conservative_fair_odds.toFixed(2)}.
                        </p>
                    )}
                </div>
            )}
            {review.groups.map((group) => (
                <div
                    key={`${group.league}-${group.match_id}`}
                    className="rounded-lg border border-white/10 p-3 text-xs"
                >
                    <p className="font-medium text-white/80">{group.match}</p>
                    <p className="mt-1 text-white/55">
                        {methodNames[group.method] ?? group.method}
                        {group.sample != null &&
                            group.sample > 0 &&
                            ` · Muestra ${group.sample}`}
                        {group.distribution &&
                            ` · ${prob(group.distribution.win)} de acierto conjunto`}
                    </p>
                    {group.dependency && (
                        <p className="mt-1 text-white/55">
                            Referencia independiente hipotética{' '}
                            {prob(group.dependency.independent_reference)} ·
                            Efecto de la dependencia{' '}
                            {(group.dependency.difference > 0 ? '+' : '') +
                                (group.dependency.difference * 100).toFixed(
                                    1,
                                )}{' '}
                            puntos porcentuales.
                        </p>
                    )}
                </div>
            ))}
            {review.issues.length > 0 && (
                <div className="space-y-2">
                    {review.issues.map((issue, index) => (
                        <p
                            key={index}
                            className={
                                'flex items-start gap-2 rounded-lg border p-2 text-xs ' +
                                (issue.level === 'error'
                                    ? 'border-red-500/25 bg-red-500/5 text-red-300'
                                    : issue.level === 'warning'
                                      ? 'border-amber-500/20 bg-amber-500/5 text-amber-200'
                                      : 'border-white/10 text-white/55')
                            }
                        >
                            <CircleAlert
                                size={14}
                                className="mt-0.5 shrink-0"
                            />
                            {issue.message}
                        </p>
                    ))}
                </div>
            )}
            <p className="text-xs text-white/45">
                Las estimaciones son experimentales y utilizan los modelos y
                registros de la plataforma. Métodos conjuntos e individuales
                pueden producir estimaciones distintas.
            </p>
        </div>
    );
}

export default function ParlayBuilder({
    matches,
    initialMatch,
    timezone,
    maxLegs,
}: Props) {
    const { auth } = usePage().props;
    const [league, setLeague] = useState<RecommendationLeague | 'all'>('all');
    const first =
        matches.find(
            (item) =>
                item.league === initialMatch?.league &&
                item.id === initialMatch.match_id,
        ) ?? matches[0];
    const [selectedMatch, setSelectedMatch] = useState(
        first ? matchKey(first) : '',
    );
    const [market, setMarket] = useState('all');
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const [legs, setLegs] = useState<ParlayLeg[]>([]);
    const [catalogState, setCatalogState] =
        useState<RequestState<ParlayCatalog>>();
    const [evaluationState, setEvaluationState] =
        useState<RequestState<ParlayEvaluation>>();
    const [id] = useState(clientId);
    const form = useForm({
        client_id: id,
        legs: [] as ParlayReference[],
        odds: '',
        stake: '',
        placed_bookmaker: '',
    });
    const localTimezone =
        Intl.DateTimeFormat().resolvedOptions().timeZone || timezone;
    const currentMatch = matches.find(
        (item) => matchKey(item) === selectedMatch,
    );
    const catalog =
        catalogState?.key === selectedMatch ? catalogState.data : null;
    const catalogError =
        catalogState?.key === selectedMatch ? catalogState.error : null;
    const catalogPending =
        Boolean(currentMatch) && catalogState?.key !== selectedMatch;
    const refs = legs.map(({ league: sport, match_id, selection_id }) => ({
        league: sport,
        match_id,
        selection_id,
    }));
    const odds = Number(form.data.odds) >= 1.01 ? form.data.odds : '';
    const evaluationKey = JSON.stringify({ legs: refs, odds });
    const review =
        evaluationState?.key === evaluationKey && legs.length
            ? evaluationState.data
            : null;
    const evaluationError =
        evaluationState?.key === evaluationKey && legs.length
            ? evaluationState.error
            : null;
    const evaluationPending =
        legs.length > 0 && evaluationState?.key !== evaluationKey;

    useEffect(() => {
        if (!selectedMatch) {
            return;
        }

        const [sport, id] = selectedMatch.split('|');
        const controller = new AbortController();
        localJson<ParlayCatalog>(
            markets.url({ league: sport, match: id }),
            controller.signal,
        )
            .then((data) => {
                if (!controller.signal.aborted) {
                    setCatalogState({ key: selectedMatch, data, error: null });
                }
            })
            .catch((error: Error) => {
                if (!controller.signal.aborted) {
                    setCatalogState({
                        key: selectedMatch,
                        data: null,
                        error: error.message,
                    });
                }
            });

        return () => controller.abort();
    }, [selectedMatch]);

    useEffect(() => {
        const payload = JSON.parse(evaluationKey) as {
            legs: ParlayReference[];
            odds: string;
        };

        if (!payload.legs.length) {
            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            const query = new URLSearchParams();
            payload.legs.forEach((leg, index) => {
                query.set(`legs[${index}][league]`, leg.league);
                query.set(`legs[${index}][match_id]`, String(leg.match_id));
                query.set(`legs[${index}][selection_id]`, leg.selection_id);
            });

            if (payload.odds) {
                query.set('odds', payload.odds);
            }

            localJson<ParlayEvaluation>(
                `${evaluate.url()}?${query}`,
                controller.signal,
            )
                .then((data) => {
                    if (!controller.signal.aborted) {
                        setEvaluationState({
                            key: evaluationKey,
                            data,
                            error: null,
                        });
                    }
                })
                .catch((error: Error) => {
                    if (!controller.signal.aborted) {
                        setEvaluationState({
                            key: evaluationKey,
                            data: null,
                            error: error.message,
                        });
                    }
                });
        }, 300);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [evaluationKey]);

    const filteredMatches = matches.filter(
        (match) => league === 'all' || match.league === league,
    );
    const marketNames = [
        ...new Set(catalog?.quotes.map((quote) => quote.market) ?? []),
    ];
    const filtered = catalog
        ? catalog.quotes.filter(
              (quote) =>
                  (market === 'all' || quote.market === market) &&
                  `${marketLabel(quote.market)} ${selectionLabel(catalog.match, quote.selection, quote.line, quote)} ${quote.bookmaker}`
                      .toLocaleLowerCase('es')
                      .includes(search.trim().toLocaleLowerCase('es')),
          )
        : [];
    const lastPage = Math.max(1, Math.ceil(filtered.length / PAGE_SIZE));
    const currentPage = Math.min(page, lastPage);
    const visible = filtered.slice(
        (currentPage - 1) * PAGE_SIZE,
        currentPage * PAGE_SIZE,
    );
    const showLegs = review?.legs ?? legs;

    function chooseMatch(key: string) {
        setSelectedMatch(key);
        setMarket('all');
        setSearch('');
        setPage(1);
    }

    function toggle(quote: ParlayQuote, match: ParlayMatch) {
        const leg: ParlayLeg = {
            ...quote,
            league: match.league,
            match_id: match.id,
            match,
        };
        setLegs((previous) =>
            previous.some((item) => legKey(item) === legKey(leg))
                ? previous.filter((item) => legKey(item) !== legKey(leg))
                : previous.length < maxLegs
                  ? [...previous, leg]
                  : previous,
        );
    }

    function save() {
        if (
            !review?.compatible ||
            evaluationPending ||
            !refs.length ||
            !auth.user?.email_verified_at
        ) {
            return;
        }

        form.transform((data) => ({ ...data, legs: refs }));
        form.post(store.url(), {
            headers: { 'X-Strataz-Timezone': localTimezone },
        });
    }

    return (
        <ConfigProvider
            theme={{
                algorithm: theme.darkAlgorithm,
                token: {
                    colorPrimary: '#16a34a',
                    colorBgContainer: '#111820',
                    colorBgElevated: '#17212a',
                    colorBorder: '#34404a',
                    borderRadius: 8,
                },
            }}
        >
            <Head title="Constructor de parlays" />
            <div className="mx-auto max-w-[1600px] space-y-5 px-3 pt-5 pb-24 sm:px-5 lg:px-8">
                <header className="flex items-start gap-3">
                    <div className="grid size-12 shrink-0 place-items-center rounded-xl bg-green-500/10 text-green-400">
                        <Calculator size={24} />
                    </div>
                    <div>
                        <h1 className="text-2xl font-bold sm:text-3xl">
                            Constructor de parlays
                        </h1>
                        <p className="mt-1 text-sm text-white/55">
                            Combina selecciones de NFL y Premier League y
                            evalúalas con las cuotas y modelos guardados.
                        </p>
                    </div>
                </header>
                <div className="grid min-w-0 gap-5 2xl:grid-cols-[minmax(0,1fr)_390px]">
                    <section className="min-w-0 space-y-4">
                        <Panel
                            title="Mercados disponibles"
                            subtitle="Selecciona un encuentro y agrega las líneas que quieras evaluar"
                        >
                            <div className="grid gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
                                <label className="flex flex-col gap-1 text-xs text-white/55">
                                    Liga
                                    <Select
                                        value={league}
                                        options={[
                                            {
                                                value: 'all',
                                                label: 'Todas las ligas',
                                            },
                                            { value: 'nfl', label: 'NFL' },
                                            {
                                                value: 'football',
                                                label: 'Premier League',
                                            },
                                        ]}
                                        onChange={(
                                            value: RecommendationLeague | 'all',
                                        ) => {
                                            setLeague(value);
                                            const next = matches.find(
                                                (match) =>
                                                    value === 'all' ||
                                                    match.league === value,
                                            );
                                            chooseMatch(
                                                next ? matchKey(next) : '',
                                            );
                                        }}
                                    />
                                </label>
                                <label className="flex min-w-0 flex-col gap-1 text-xs text-white/55">
                                    Encuentro
                                    <Select
                                        showSearch
                                        optionFilterProp="label"
                                        placeholder="Selecciona un partido"
                                        value={selectedMatch || undefined}
                                        options={filteredMatches.map(
                                            (match) => ({
                                                value: matchKey(match),
                                                label: `${leagueNames[match.league]} · ${match.home.name} vs ${match.away.name} · ${dateTime(match.kickoff_at, localTimezone)}`,
                                            }),
                                        )}
                                        onChange={chooseMatch}
                                    />
                                </label>
                            </div>
                            {currentMatch && (
                                <div className="mt-4 grid grid-cols-[1fr_auto_1fr] items-center gap-2 rounded-xl border border-white/10 bg-[#10171f] p-3 text-center">
                                    <div className="flex flex-col items-center gap-1">
                                        <TeamLogo
                                            team={currentMatch.home}
                                            sport={currentMatch.league}
                                            size="h-12 w-12"
                                        />
                                        <span className="text-xs font-semibold">
                                            {currentMatch.home.name}
                                        </span>
                                    </div>
                                    <div>
                                        <p className="text-sm font-bold text-green-400">
                                            VS
                                        </p>
                                        <p className="mt-1 text-xs text-white/45">
                                            {dateTime(
                                                currentMatch.kickoff_at,
                                                localTimezone,
                                            )}
                                        </p>
                                    </div>
                                    <div className="flex flex-col items-center gap-1">
                                        <TeamLogo
                                            team={currentMatch.away}
                                            sport={currentMatch.league}
                                            size="h-12 w-12"
                                        />
                                        <span className="text-xs font-semibold">
                                            {currentMatch.away.name}
                                        </span>
                                    </div>
                                </div>
                            )}
                            {catalog?.analysis?.headline && (
                                <p className="mt-3 text-xs text-white/65">
                                    Análisis guardado ·{' '}
                                    {catalog.analysis.headline}
                                </p>
                            )}
                            <div className="mt-4 grid gap-2 sm:grid-cols-2">
                                <Select
                                    value={market}
                                    options={[
                                        {
                                            value: 'all',
                                            label: 'Todos los mercados',
                                        },
                                        ...marketNames.map((name) => ({
                                            value: name,
                                            label: marketLabel(name),
                                        })),
                                    ]}
                                    onChange={(value) => {
                                        setMarket(value);
                                        setPage(1);
                                    }}
                                />
                                <Input
                                    allowClear
                                    prefix={<Search size={15} />}
                                    value={search}
                                    placeholder="Buscar selección, jugador o casa"
                                    onChange={(event) => {
                                        setSearch(event.target.value);
                                        setPage(1);
                                    }}
                                />
                            </div>
                            {catalog && (
                                <div className="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs text-white/50">
                                    <span>
                                        {filtered.length} líneas guardadas
                                    </span>
                                    {catalog.match.updated_at && (
                                        <span>
                                            Detalle guardado{' '}
                                            {dateTime(
                                                catalog.match.updated_at,
                                                localTimezone,
                                            )}
                                        </span>
                                    )}
                                </div>
                            )}
                            <div className="mt-4">
                                {catalogPending ? (
                                    <EmptyState>
                                        Cargando mercados locales…
                                    </EmptyState>
                                ) : catalogError ? (
                                    <EmptyState>{catalogError}</EmptyState>
                                ) : !catalog || !visible.length ? (
                                    <EmptyState>
                                        {catalog?.quotes.length
                                            ? 'No hay selecciones que coincidan con la búsqueda.'
                                            : 'Todavía no hay cuotas guardadas para este encuentro.'}
                                    </EmptyState>
                                ) : (
                                    <div className="grid gap-3 lg:grid-cols-2">
                                        {visible.map((quote) => {
                                            const id = legKey({
                                                league: catalog.match.league,
                                                match_id: catalog.match.id,
                                                selection_id:
                                                    quote.selection_id,
                                            });
                                            const selected = legs.some(
                                                (leg) => legKey(leg) === id,
                                            );

                                            return (
                                                <QuoteCard
                                                    key={quote.selection_id}
                                                    quote={quote}
                                                    match={catalog.match}
                                                    selected={selected}
                                                    disabled={
                                                        !selected &&
                                                        legs.length >= maxLegs
                                                    }
                                                    onToggle={() =>
                                                        toggle(
                                                            quote,
                                                            catalog.match,
                                                        )
                                                    }
                                                />
                                            );
                                        })}
                                    </div>
                                )}
                            </div>
                            {lastPage > 1 && (
                                <div className="mt-4 flex justify-center gap-3 text-xs text-white/60">
                                    <Button
                                        size="small"
                                        disabled={currentPage === 1}
                                        onClick={() => setPage(currentPage - 1)}
                                    >
                                        Anterior
                                    </Button>
                                    <span className="py-1">
                                        {currentPage} de {lastPage}
                                    </span>
                                    <Button
                                        size="small"
                                        disabled={currentPage === lastPage}
                                        onClick={() => setPage(currentPage + 1)}
                                    >
                                        Siguiente
                                    </Button>
                                </div>
                            )}
                        </Panel>
                    </section>
                    <aside className="min-w-0 space-y-4">
                        <Panel
                            title="Tu combinación"
                            subtitle={`${legs.length} de ${maxLegs} selecciones`}
                        >
                            {!legs.length ? (
                                <EmptyState>
                                    Agrega una o más selecciones desde los
                                    mercados.
                                </EmptyState>
                            ) : (
                                <div className="space-y-2">
                                    {showLegs.map((leg) => (
                                        <div
                                            key={legKey(leg)}
                                            className="flex gap-2 rounded-lg border border-white/10 bg-white/[0.025] p-2.5"
                                        >
                                            <div className="min-w-0 flex-1">
                                                <p className="text-[11px] text-white/45">
                                                    {leagueNames[leg.league]} ·{' '}
                                                    {leg.match.home.name} vs{' '}
                                                    {leg.match.away.name}
                                                </p>
                                                <p className="mt-1 text-xs font-medium">
                                                    {marketLabel(leg.market)} ·{' '}
                                                    {selectionLabel(
                                                        leg.match,
                                                        leg.selection,
                                                        leg.line,
                                                        leg,
                                                    )}
                                                </p>
                                                <p className="mt-1 text-xs text-white/55">
                                                    Cuota ref.{' '}
                                                    {leg.odds.toFixed(2)} ·
                                                    Modelo{' '}
                                                    {prob(
                                                        leg.estimate
                                                            ?.conditional_win_probability,
                                                    )}
                                                </p>
                                            </div>
                                            <button
                                                type="button"
                                                className="shrink-0 self-start rounded p-1 text-white/45 hover:text-red-400"
                                                aria-label="Quitar selección"
                                                onClick={() =>
                                                    setLegs((previous) =>
                                                        previous.filter(
                                                            (item) =>
                                                                legKey(item) !==
                                                                legKey(leg),
                                                        ),
                                                    )
                                                }
                                            >
                                                <Trash2 size={15} />
                                            </button>
                                        </div>
                                    ))}
                                </div>
                            )}
                            {legs.length > 0 && (
                                <button
                                    type="button"
                                    onClick={() => setLegs([])}
                                    className="mt-3 text-xs text-white/55 hover:text-white"
                                >
                                    Vaciar selección
                                </button>
                            )}
                            <div className="mt-4 space-y-3 border-t border-white/10 pt-4">
                                <label className="flex flex-col gap-1 text-xs text-white/60">
                                    {legs.length === 1
                                        ? 'Cuota decimal real'
                                        : 'Cuota conjunta real'}
                                    <InputNumber<string>
                                        className="!w-full"
                                        stringMode
                                        min="1.01"
                                        max="999999.99"
                                        precision={2}
                                        value={form.data.odds || null}
                                        onChange={(value) =>
                                            form.setData('odds', value ?? '')
                                        }
                                        placeholder="Ingresa la cuota de tu casa"
                                    />
                                </label>
                                {legs.length === 1 && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            form.setData(
                                                'odds',
                                                showLegs[0].odds.toFixed(2),
                                            );
                                            form.setData(
                                                'placed_bookmaker',
                                                showLegs[0].bookmaker,
                                            );
                                        }}
                                        className="text-xs text-green-400 hover:underline"
                                    >
                                        Usar cuota individual registrada
                                    </button>
                                )}
                                {legs.length > 1 && (
                                    <p className="text-xs text-white/45">
                                        Introduce el precio combinado que te
                                        ofrece la casa de apuestas.
                                    </p>
                                )}
                            </div>
                        </Panel>
                        <Panel
                            title="Evaluación inteligente"
                            subtitle="Cálculo local de probabilidad y valor esperado"
                        >
                            <EvaluationPanel
                                review={review}
                                pending={evaluationPending}
                                error={evaluationError}
                            />
                        </Panel>
                        <Panel title="Registrar en portafolio">
                            <div className="space-y-3">
                                <label className="flex flex-col gap-1 text-xs text-white/60">
                                    Importe apostado (MXN)
                                    <InputNumber<string>
                                        className="!w-full"
                                        stringMode
                                        min="0.01"
                                        max="99999999.99"
                                        precision={2}
                                        value={form.data.stake || null}
                                        onChange={(value) =>
                                            form.setData('stake', value ?? '')
                                        }
                                        placeholder="0.00"
                                    />
                                </label>
                                <label className="flex flex-col gap-1 text-xs text-white/60">
                                    Casa de apuestas (opcional)
                                    <Input
                                        value={form.data.placed_bookmaker}
                                        maxLength={128}
                                        onChange={(event) =>
                                            form.setData(
                                                'placed_bookmaker',
                                                event.target.value,
                                            )
                                        }
                                        placeholder="Nombre de la casa"
                                    />
                                </label>
                                {Number(form.data.stake) > 0 && odds && (
                                    <p className="text-sm text-white/65">
                                        Cobro bruto si aciertan todas{' '}
                                        <strong className="text-green-400">
                                            {currency.format(
                                                Number(form.data.stake) *
                                                    Number(odds),
                                            )}
                                        </strong>
                                    </p>
                                )}
                                {Object.values(form.errors).length > 0 && (
                                    <p
                                        role="alert"
                                        className="text-xs text-red-300"
                                    >
                                        {Object.values(form.errors)[0]}
                                    </p>
                                )}
                                {!auth.user ? (
                                    <Link
                                        href={login.url()}
                                        className="block rounded-lg bg-green-500/15 py-2 text-center text-sm font-semibold text-green-400"
                                    >
                                        Inicia sesión para guardar
                                    </Link>
                                ) : !auth.user.email_verified_at ? (
                                    <Link
                                        href={notice.url()}
                                        className="block rounded-lg bg-green-500/15 py-2 text-center text-sm font-semibold text-green-400"
                                    >
                                        Verifica tu correo para guardar
                                    </Link>
                                ) : (
                                    <Button
                                        type="primary"
                                        block
                                        icon={<Wallet size={16} />}
                                        loading={form.processing}
                                        disabled={
                                            !review?.compatible ||
                                            evaluationPending ||
                                            Number(form.data.stake) <= 0
                                        }
                                        onClick={save}
                                    >
                                        Agregar al portafolio
                                    </Button>
                                )}
                                <p className="text-xs text-white/45">
                                    La apuesta se seguirá con los resultados
                                    archivados. Los reembolsos parciales se
                                    resuelven con la liquidación real de tu
                                    casa.
                                </p>
                            </div>
                        </Panel>
                    </aside>
                </div>
            </div>
        </ConfigProvider>
    );
}
