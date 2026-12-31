import { Head, router, usePage } from '@inertiajs/react';
import { Button, ConfigProvider, Select, theme } from 'antd';
import esES from 'antd/locale/es_ES';
import { ChartNoAxesCombined, SlidersHorizontal } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import LeaguePerformanceReport, {
    LeagueOverview,
    leagueNames,
} from '@/components/pick-performance-report';
import { marketLabel } from '@/lib/nfl';
import { estadisticas } from '@/routes/public';
import type {
    PerformanceFilters,
    PerformanceLeague,
    StatisticsProps,
} from '@/types/pick-performance';

const defaults: PerformanceFilters = {
    league: 'all',
    origin: 'all',
    type: 'all',
    market: null,
    from: null,
    to: null,
    period: 'day',
};
const dateClass =
    'h-8 w-full min-w-0 rounded-lg border border-white/15 bg-[#111820] px-2.5 text-sm text-white outline-none focus:border-green-500 [color-scheme:dark]';

function query(
    filters: PerformanceFilters,
    pages: Partial<Record<PerformanceLeague, number>> = {},
) {
    const params: Record<string, string | number> = {};

    for (const [key, value] of Object.entries(filters)) {
        if (
            value != null &&
            value !== defaults[key as keyof PerformanceFilters]
        ) {
            params[key] = value;
        }
    }

    for (const [league, page] of Object.entries(pages)) {
        if (page && page > 1) {
            params['page_' + league] = page;
        }
    }

    return params;
}

export default function StatisticsPage({
    filters,
    reports,
    timezone,
    minimumCalibrationSample,
    rangeError,
}: StatisticsProps) {
    const { url } = usePage();
    const [draft, setDraft] = useState(filters);
    const [loading, setLoading] = useState(false);
    const requestedTimezone = useRef<string | null>(null);
    const marketOptions = [
        ...new Set(
            reports
                .filter(
                    (report) =>
                        draft.league === 'all' ||
                        report.league === draft.league,
                )
                .flatMap((report) => report.market_options)
                .concat(draft.market ? [draft.market] : []),
        ),
    ];
    const invalidRange = Boolean(
        draft.from && draft.to && draft.from > draft.to,
    );

    useEffect(() => {
        const localZone = Intl.DateTimeFormat().resolvedOptions().timeZone;

        if (localZone === timezone) {
            requestedTimezone.current = null;
        } else if (localZone && requestedTimezone.current !== localZone) {
            requestedTimezone.current = localZone;
            router.get(
                estadisticas.url(),
                Object.fromEntries(
                    new URLSearchParams(url.split('?')[1] ?? ''),
                ),
                {
                    headers: { 'X-Strataz-Timezone': localZone },
                    replace: true,
                    preserveScroll: true,
                    preserveState: true,
                },
            );
        }
    }, [timezone, url]);

    function navigate(
        next: PerformanceFilters,
        pages: Partial<Record<PerformanceLeague, number>> = {},
        preserveState = false,
    ) {
        router.get(estadisticas.url(), query(next, pages), {
            headers: {
                'X-Strataz-Timezone':
                    Intl.DateTimeFormat().resolvedOptions().timeZone ||
                    timezone,
            },
            preserveScroll: true,
            preserveState,
            onStart: () => setLoading(true),
            onFinish: () => setLoading(false),
        });
    }

    function update<K extends keyof PerformanceFilters>(
        field: K,
        value: PerformanceFilters[K],
    ) {
        setDraft((state) => ({ ...state, [field]: value }));
    }

    function applyFilters(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (!invalidRange) {
            navigate(draft);
        }
    }

    function changePage(league: PerformanceLeague, page: number) {
        const pages = Object.fromEntries(
            reports.map((report) => [report.league, report.records.page]),
        );
        navigate(filters, { ...pages, [league]: page }, true);
    }

    return (
        <ConfigProvider
            locale={esES}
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
            <Head title="Estadísticas de rendimiento" />
            <div
                className="mx-auto max-w-[1600px] space-y-5 px-3 pt-5 pb-24 sm:px-5 lg:px-8"
                aria-busy={loading}
            >
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div className="flex items-start gap-3">
                        <div className="grid size-12 shrink-0 place-items-center rounded-xl bg-green-500/10 text-green-400">
                            <ChartNoAxesCombined size={24} />
                        </div>
                        <div>
                            <h1 className="text-2xl font-bold sm:text-3xl">
                                Estadísticas de rendimiento
                            </h1>
                            <p className="mt-1 text-sm text-white/55">
                                Historial de recomendaciones, rentabilidad
                                simulada y calibración de los modelos.
                            </p>
                        </div>
                    </div>
                </header>
                <form
                    onSubmit={applyFilters}
                    className="rounded-2xl border border-white/5 bg-[#111820] p-4 shadow-xl shadow-black/20"
                >
                    <div className="mb-3 flex items-center gap-2 text-sm font-semibold text-white/80">
                        <SlidersHorizontal
                            size={16}
                            className="text-green-400"
                        />{' '}
                        Filtros de rendimiento
                    </div>
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4 2xl:grid-cols-7">
                        <label className="flex min-w-0 flex-col gap-1.5 text-xs text-white/60">
                            Liga
                            <Select<PerformanceFilters['league']>
                                value={draft.league}
                                onChange={(value) =>
                                    setDraft((state) => ({
                                        ...state,
                                        league: value,
                                        market: null,
                                    }))
                                }
                                options={[
                                    { value: 'all', label: 'Todas las ligas' },
                                    { value: 'nfl', label: leagueNames.nfl },
                                    {
                                        value: 'football',
                                        label: leagueNames.football,
                                    },
                                ]}
                            />
                        </label>
                        <label className="flex min-w-0 flex-col gap-1.5 text-xs text-white/60">
                            Origen
                            <Select<PerformanceFilters['origin']>
                                value={draft.origin}
                                onChange={(value) => update('origin', value)}
                                options={[
                                    {
                                        value: 'all',
                                        label: 'Todos los orígenes',
                                    },
                                    { value: 'pregame', label: 'Prepartido' },
                                    {
                                        value: 'retrospective',
                                        label: 'Retrospectivo',
                                    },
                                ]}
                            />
                        </label>
                        <label className="flex min-w-0 flex-col gap-1.5 text-xs text-white/60">
                            Tipo
                            <Select<PerformanceFilters['type']>
                                value={draft.type}
                                onChange={(value) => update('type', value)}
                                options={[
                                    { value: 'all', label: 'Todos los tipos' },
                                    {
                                        value: 'individual',
                                        label: 'Individuales',
                                    },
                                    { value: 'parlay', label: 'Parlays' },
                                ]}
                            />
                        </label>
                        <label className="flex min-w-0 flex-col gap-1.5 text-xs text-white/60">
                            Mercado
                            <Select<string>
                                showSearch
                                optionFilterProp="label"
                                value={draft.market ?? ''}
                                onChange={(value) =>
                                    update('market', value || null)
                                }
                                options={[
                                    { value: '', label: 'Todos los mercados' },
                                    ...marketOptions.map((market) => ({
                                        value: market,
                                        label: marketLabel(market),
                                    })),
                                ]}
                            />
                        </label>
                        <label className="flex min-w-0 flex-col gap-1.5 text-xs text-white/60">
                            Desde
                            <input
                                className={dateClass}
                                type="date"
                                value={draft.from ?? ''}
                                max={draft.to ?? undefined}
                                onChange={(event) =>
                                    update('from', event.target.value || null)
                                }
                            />
                        </label>
                        <label className="flex min-w-0 flex-col gap-1.5 text-xs text-white/60">
                            Hasta
                            <input
                                className={dateClass}
                                type="date"
                                value={draft.to ?? ''}
                                min={draft.from ?? undefined}
                                onChange={(event) =>
                                    update('to', event.target.value || null)
                                }
                            />
                        </label>
                        <label className="flex min-w-0 flex-col gap-1.5 text-xs text-white/60">
                            Agrupar por
                            <Select<PerformanceFilters['period']>
                                value={draft.period}
                                onChange={(value) => update('period', value)}
                                options={[
                                    { value: 'day', label: 'Día' },
                                    { value: 'week', label: 'Semana' },
                                    { value: 'month', label: 'Mes' },
                                ]}
                            />
                        </label>
                    </div>
                    <div className="mt-4 flex flex-wrap items-center justify-between gap-3">
                        <p className="text-xs text-white/45">
                            Fechas según el inicio del partido · {timezone}
                        </p>
                        <div className="flex gap-2">
                            <Button
                                onClick={() => {
                                    setDraft(defaults);
                                    navigate(defaults);
                                }}
                                disabled={loading}
                            >
                                Restablecer
                            </Button>
                            <Button
                                type="primary"
                                htmlType="submit"
                                loading={loading}
                                disabled={invalidRange}
                            >
                                Aplicar filtros
                            </Button>
                        </div>
                    </div>
                    {(rangeError || invalidRange) && (
                        <p role="alert" className="mt-2 text-xs text-amber-300">
                            {invalidRange
                                ? 'La fecha inicial debe ser anterior o igual a la final.'
                                : rangeError}
                        </p>
                    )}
                </form>
                <div
                    className={
                        'grid min-w-0 gap-4 ' +
                        (reports.length > 1 ? '2xl:grid-cols-2' : '')
                    }
                >
                    {reports.map((report) => (
                        <LeagueOverview key={report.league} report={report} />
                    ))}
                </div>
                <div className="rounded-xl border border-white/10 bg-white/[0.025] p-3 text-xs leading-5 text-white/55">
                    La rentabilidad simula una unidad por recomendación
                    liquidada con cuota registrada; los reembolsos y anulaciones
                    cuentan con retorno neto cero. Se utiliza la cuota conjunta
                    solo cuando está publicada. Cada selección o combinación se
                    contabiliza una vez por partido, según su primera
                    publicación. Los pronósticos retrospectivos tienen su propio
                    origen y la calibración utiliza únicamente pronósticos
                    prepartido.
                </div>
                <div className="space-y-8">
                    {reports.map((report) => (
                        <LeaguePerformanceReport
                            key={report.league}
                            report={report}
                            timezone={timezone}
                            minimumSample={minimumCalibrationSample}
                            onPage={(page) => changePage(report.league, page)}
                        />
                    ))}
                </div>
            </div>
        </ConfigProvider>
    );
}
