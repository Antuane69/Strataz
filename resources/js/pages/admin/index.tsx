import { Head, Link, router } from '@inertiajs/react';
import {
    Button,
    Card,
    ConfigProvider,
    Input,
    Progress,
    Select,
    Table,
    Tabs,
    Tag,
    theme,
    Tooltip,
} from 'antd';
import type { TableColumnsType } from 'antd';
import {
    Activity,
    ArrowUpRight,
    CalendarClock,
    CheckCircle2,
    Database,
    RefreshCw,
    ShieldCheck,
    TriangleAlert,
    Wallet,
} from 'lucide-react';
import { useState } from 'react';
import { useFlashToast } from '@/hooks/use-flash-toast';
import { dateTime } from '@/lib/nfl';
import {
    index,
    retryCalendar,
    retryMatch,
    retryPortfolio,
} from '@/routes/admin';
import type {
    AdminAnalysis,
    AdminEvent,
    AdminFilters,
    AdminJob,
    AdminMatch,
    AdminProps,
    AdminSport,
    AnalysisFailure,
    Integration,
    MatchState,
} from '@/types/admin';

const sportNames: Record<AdminSport, string> = {
    nfl: 'NFL',
    football: 'Premier League',
};

const stateOptions: { value: MatchState; label: string }[] = [
    { value: 'all', label: 'Todos los partidos' },
    { value: 'pending-analysis', label: 'Pendientes de análisis' },
    { value: 'issues', label: 'Información parcial o error' },
    { value: 'queued', label: 'En cola o procesando' },
    { value: 'closing', label: 'Pendientes de cierre' },
    { value: 'unresolved', label: 'Pendientes de liquidación' },
    { value: 'archived', label: 'Archivados' },
];

const statusInfo: Record<string, { label: string; color: string }> = {
    success: { label: 'Correcto', color: 'green' },
    ready: { label: 'Listo', color: 'green' },
    queued: { label: 'En cola', color: 'blue' },
    loading: { label: 'Procesando', color: 'blue' },
    running: { label: 'En ejecución', color: 'blue' },
    delayed: { label: 'Programado', color: 'cyan' },
    pending: { label: 'Pendiente', color: 'default' },
    partial: { label: 'Parcial', color: 'orange' },
    restricted: { label: 'Restricción de plan', color: 'orange' },
    limited: { label: 'Cuota o límite', color: 'orange' },
    unconfigured: { label: 'Sin configurar', color: 'default' },
    error: { label: 'Error', color: 'red' },
    failed: { label: 'Fallido', color: 'red' },
    unknown: { label: 'Sin registro', color: 'default' },
    skipped: { label: 'Sin cambios', color: 'default' },
};

const sourceNames: Record<string, string> = {
    nfl: 'NFL',
    sports: 'API-Sports NFL',
    football: 'Premier League / API-Football',
    gemini: 'Gemini',
    tavily: 'Tavily',
    weather: 'Open-Meteo',
    nflverse: 'nflverse',
    portfolio: 'Portafolio',
};

const categoryNames: Record<string, string> = {
    provider: 'Integración',
    analysis: 'Análisis IA',
    calendar: 'Calendario',
    admin: 'Administración',
    settlement: 'Liquidación',
};

const operationNames: Record<string, string> = {
    generate: 'Generación de análisis',
    search: 'Investigación web',
    forecast: 'Pronóstico del clima',
    schedules: 'Calendario histórico',
    stats_team: 'Estadísticas de equipos',
    stats_player: 'Estadísticas de jugadores',
    games: 'Partidos',
    fixtures: 'Partidos',
    'games/events': 'Anotaciones',
    'games/statistics/teams': 'Estadísticas de equipos',
    'games/statistics/players': 'Estadísticas de jugadores',
    odds: 'Cuotas',
    injuries: 'Lesiones',
    standings: 'Clasificación',
    retry: 'Sincronización',
    sync: 'Sincronización automática',
    retry_match: 'Revisar partido',
    retry_calendar: 'Actualizar calendario',
    reconcile_match: 'Revisar resultados',
    reconcile_pending: 'Liquidar portafolio',
};

function timestamp(value: string | null) {
    return value ? dateTime(value) : '—';
}

function duration(value: number | null) {
    return value == null
        ? '—'
        : value >= 1000
          ? (value / 1000).toFixed(1) + ' s'
          : value + ' ms';
}

function Status({ value }: { value: string }) {
    const status = statusInfo[value] ?? { label: value, color: 'default' };

    return <Tag color={status.color}>{status.label}</Tag>;
}

function TeamLine({ team }: { team: AdminMatch['home'] }) {
    return (
        <div className="flex min-w-0 items-center gap-2">
            {team.logo && (
                <img
                    src={team.logo}
                    alt=""
                    className="h-6 w-6 shrink-0 object-contain"
                    loading="lazy"
                />
            )}
            <span className="font-medium">{team.name}</span>
        </div>
    );
}

export default function Administration({
    filters,
    overview,
    integrations,
    matches,
    analyses,
    analysisFailures,
    queues,
    events,
    updatedAt,
}: AdminProps) {
    useFlashToast();
    const [tab, setTab] = useState('integrations');
    const [search, setSearch] = useState(filters.search);
    const [processing, setProcessing] = useState<string | null>(null);

    const visit = (next: Partial<AdminFilters>, page = 1) => {
        router.get(
            index.url(),
            { ...filters, ...next, page },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    };

    const showMatches = (state: MatchState) => {
        setTab('matches');
        setSearch('');
        visit({ state, search: '' });
    };

    const post = (url: string) => {
        if (processing) {
            return;
        }

        setProcessing(url);
        router.post(
            url,
            {},
            {
                preserveScroll: true,
                onFinish: () => setProcessing(null),
            },
        );
    };

    const refresh = () => {
        setProcessing('refresh');
        router.reload({ onFinish: () => setProcessing(null) });
    };

    const metrics = [
        {
            label: 'Partidos guardados',
            value: overview.nfl.total + overview.football.total,
            icon: Database,
            state: 'all',
        },
        {
            label: 'Pendientes de análisis',
            value:
                overview.nfl.pending_analysis +
                overview.football.pending_analysis,
            icon: Activity,
            state: 'pending-analysis',
        },
        {
            label: 'Parciales o con error',
            value: overview.nfl.issues + overview.football.issues,
            icon: TriangleAlert,
            state: 'issues',
        },
        {
            label: 'Pendientes de cierre',
            value: overview.nfl.closing + overview.football.closing,
            icon: CalendarClock,
            state: 'closing',
        },
        {
            label: 'Picks sin liquidar',
            value:
                overview.nfl.pending_settlement +
                overview.football.pending_settlement,
            icon: CheckCircle2,
            state: 'unresolved',
        },
    ] as const;

    const matchColumns: TableColumnsType<AdminMatch> = [
        {
            title: 'Encuentro',
            key: 'match',
            render: (_, row) => (
                <Link
                    href={row.url}
                    className="space-y-1 !text-white hover:!text-green-400"
                >
                    <TeamLine team={row.home} />
                    <TeamLine team={row.away} />
                </Link>
            ),
        },
        {
            title: 'Inicio',
            dataIndex: 'kickoff_at',
            render: (value: string) => timestamp(value),
        },
        {
            title: 'Estado',
            key: 'status',
            render: (_, row) => (
                <div className="space-y-1">
                    <div>{row.status_label || row.status}</div>
                    <Status value={row.detail_status} />
                    {row.finalized_at && <Tag color="green">Archivado</Tag>}
                </div>
            ),
        },
        {
            title: 'Análisis IA',
            key: 'analysis',
            render: (_, row) => (
                <div>
                    <div>
                        {row.analysis_at
                            ? row.picks + ' picks'
                            : 'Sin análisis'}
                    </div>
                    {row.unresolved && row.finalized_at && (
                        <Tag color="orange">Por liquidar</Tag>
                    )}
                    <div className="mt-1 text-xs text-white/45">
                        {timestamp(row.analysis_at)}
                    </div>
                </div>
            ),
        },
        {
            title: 'Actualización',
            dataIndex: 'detail_updated_at',
            render: (value: string | null) => timestamp(value),
        },
        {
            title: 'Acción',
            key: 'retry',
            render: (_, row) => {
                const url = retryMatch.url({
                    league: row.sport,
                    match: row.id,
                });

                return (
                    <Button
                        size="small"
                        disabled={!row.retry_kind || processing !== null}
                        loading={processing === url}
                        onClick={() => post(url)}
                        icon={<RefreshCw size={13} />}
                    >
                        {row.retry_kind === 'settlement'
                            ? 'Liquidar'
                            : row.retry_kind === 'analysis'
                              ? 'Generar análisis'
                              : row.retry_kind === 'close'
                                ? 'Cerrar'
                                : 'Reintentar'}
                    </Button>
                );
            },
        },
    ];

    const analysisColumns: TableColumnsType<AdminAnalysis> = [
        {
            title: 'Partido',
            dataIndex: 'match',
            render: (name: string, row) => (
                <Link href={row.url} className="!text-green-400">
                    {name}
                </Link>
            ),
        },
        {
            title: 'Liga',
            dataIndex: 'sport',
            render: (sport: AdminSport) => sportNames[sport],
        },
        { title: 'Modelo', dataIndex: 'model' },
        {
            title: 'Origen',
            dataIndex: 'mode',
            render: (mode: string) =>
                mode === 'retrospective'
                    ? 'Retrospectivo'
                    : mode === 'context_only'
                      ? 'Contexto'
                      : 'Prepartido',
        },
        { title: 'Picks', dataIndex: 'picks' },
        {
            title: 'Publicado',
            dataIndex: 'generated_at',
            render: (value: string) => timestamp(value),
        },
    ];

    const failureColumns: TableColumnsType<AnalysisFailure> = [
        {
            title: 'Liga',
            dataIndex: 'source',
            render: (source: string) => sourceNames[source] ?? source,
        },
        {
            title: 'Partido',
            dataIndex: 'match_id',
            render: (value: number | null) =>
                value == null ? '—' : '#' + value,
        },
        { title: 'Incidencia', dataIndex: 'message' },
        {
            title: 'Fecha',
            dataIndex: 'occurred_at',
            render: (value: string) => timestamp(value),
        },
        {
            title: 'Acción',
            key: 'action',
            render: (_, row) => {
                const url = row.match_id
                    ? retryMatch.url({
                          league: row.source,
                          match: row.match_id,
                      })
                    : null;

                return url ? (
                    <Button
                        size="small"
                        loading={processing === url}
                        disabled={processing !== null}
                        onClick={() => post(url)}
                    >
                        Revisar partido
                    </Button>
                ) : (
                    '—'
                );
            },
        },
    ];

    const queueColumns: TableColumnsType<AdminJob> = [
        { title: 'Tarea', dataIndex: 'label' },
        { title: 'Cola', dataIndex: 'queue' },
        {
            title: 'Estado',
            dataIndex: 'status',
            render: (value: string) => <Status value={value} />,
        },
        {
            title: 'Fecha',
            dataIndex: 'at',
            render: (value: string) => timestamp(value),
        },
        {
            title: 'Intentos',
            dataIndex: 'attempts',
            render: (value: number | null) => value ?? '—',
        },
        {
            title: 'Acción',
            key: 'action',
            render: (_, row) => {
                if (row.status !== 'failed') {
                    return '—';
                }

                const url =
                    row.retry_kind === 'match' && row.sport && row.match_id
                        ? retryMatch.url({
                              league: row.sport,
                              match: row.match_id,
                          })
                        : row.retry_kind === 'calendar' && row.sport
                          ? retryCalendar.url(row.sport)
                          : row.retry_kind === 'portfolio'
                            ? retryPortfolio.url()
                            : null;

                return url ? (
                    <Button
                        size="small"
                        disabled={processing !== null}
                        loading={processing === url}
                        onClick={() => post(url)}
                    >
                        Reintentar
                    </Button>
                ) : (
                    '—'
                );
            },
        },
    ];

    const eventColumns: TableColumnsType<AdminEvent> = [
        {
            title: 'Tipo',
            dataIndex: 'category',
            render: (value: string) => categoryNames[value] ?? value,
        },
        {
            title: 'Origen',
            dataIndex: 'source',
            render: (value: string) => sourceNames[value] ?? value,
        },
        {
            title: 'Operación',
            dataIndex: 'operation',
            render: (value: string) => operationNames[value] ?? value,
        },
        {
            title: 'Estado',
            dataIndex: 'status',
            render: (value: string) => <Status value={value} />,
        },
        {
            title: 'Detalle',
            dataIndex: 'message',
            render: (value: string | null) => value ?? '—',
        },
        { title: 'Duración', dataIndex: 'duration_ms', render: duration },
        {
            title: 'Fecha',
            dataIndex: 'occurred_at',
            render: (value: string) => timestamp(value),
        },
    ];

    const renderIntegration = (integration: Integration) => {
        const league =
            integration.provider === 'sports'
                ? 'nfl'
                : integration.provider === 'football'
                  ? 'football'
                  : null;
        const url = league ? retryCalendar.url(league) : null;

        return (
            <Card
                key={integration.provider}
                title={
                    <span className="flex items-center gap-2">
                        <Database size={16} className="text-green-400" />
                        {integration.label}
                    </span>
                }
                extra={<Status value={integration.status} />}
                size="small"
            >
                {integration.limit != null && integration.used != null ? (
                    <>
                        <div className="flex items-baseline justify-between gap-2">
                            <div>
                                <span className="text-2xl font-bold tabular-nums">
                                    {integration.used}
                                </span>
                                <span className="text-white/50">
                                    {' '}
                                    / {integration.limit}
                                </span>
                            </div>
                            <span className="text-xs text-white/45">
                                Límite{' '}
                                {integration.period === 'monthly'
                                    ? 'mensual'
                                    : 'diario'}
                            </span>
                        </div>
                        <Progress
                            percent={
                                integration.limit > 0
                                    ? Math.min(
                                          100,
                                          Math.round(
                                              (integration.used /
                                                  integration.limit) *
                                                  100,
                                          ),
                                      )
                                    : 100
                            }
                            showInfo={false}
                            status={
                                integration.remaining === 0
                                    ? 'exception'
                                    : 'normal'
                            }
                        />
                        <div className="text-xs text-white/65">
                            {integration.remaining} disponibles{' '}
                            {integration.tracked
                                ? ''
                                : '· Sin consumo registrado'}
                        </div>
                        {integration.reported_remaining != null && (
                            <p className="mt-1 text-xs text-white/45">
                                Proveedor reporta{' '}
                                {integration.reported_remaining} disponibles
                            </p>
                        )}
                    </>
                ) : (
                    <p className="text-sm text-white/65">
                        Sin límite de cuota configurado
                    </p>
                )}
                <div className="mt-4 space-y-2 border-t border-white/10 pt-3 text-xs">
                    <div className="flex justify-between gap-2">
                        <span className="text-white/50">Último éxito</span>
                        <span className="text-right">
                            {timestamp(integration.last_success)}
                        </span>
                    </div>
                    <div className="flex justify-between gap-2">
                        <span className="text-white/50">Último intento</span>
                        <span className="text-right">
                            {timestamp(integration.last_attempt)}
                        </span>
                    </div>
                    <div className="flex justify-between gap-2">
                        <span className="text-white/50">Duración</span>
                        <span>{duration(integration.duration_ms)}</span>
                    </div>
                    <div className="flex justify-between gap-2">
                        <span className="text-white/50">
                            Incidencias últimas 24 h
                        </span>
                        <span
                            className={
                                integration.errors_24h
                                    ? 'text-orange-300'
                                    : 'text-green-400'
                            }
                        >
                            {integration.errors_24h} / {integration.events_24h}
                        </span>
                    </div>
                </div>
                {integration.last_error && (
                    <Tooltip title={timestamp(integration.last_error_at)}>
                        <p className="mt-3 rounded-lg border border-orange-400/20 bg-orange-400/5 p-2 text-xs text-orange-200">
                            {integration.last_error}
                        </p>
                    </Tooltip>
                )}
                {integration.historical_success && (
                    <p className="mt-2 text-xs text-white/45">
                        Último dato guardado antes del registro de operaciones.
                    </p>
                )}
                {url && (
                    <Button
                        className="mt-4 w-full"
                        icon={<RefreshCw size={14} />}
                        disabled={
                            processing !== null ||
                            !integration.configured ||
                            integration.remaining === 0
                        }
                        loading={processing === url}
                        onClick={() => post(url)}
                    >
                        Actualizar calendario
                    </Button>
                )}
            </Card>
        );
    };

    return (
        <ConfigProvider
            theme={{
                algorithm: theme.darkAlgorithm,
                token: {
                    colorPrimary: '#22c55e',
                    colorBgContainer: '#111820',
                    colorBgElevated: '#17212b',
                    colorBorder: '#27323d',
                    borderRadius: 10,
                },
            }}
        >
            <Head title="Administración" />
            <div className="min-h-[calc(100vh-4rem)] space-y-5 bg-[#070c10] p-4 text-white md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div className="mb-1 flex items-center gap-2 text-xs font-medium text-green-400">
                            <ShieldCheck size={16} /> Panel privado
                        </div>
                        <h1 className="text-2xl font-bold tracking-tight">
                            Administración
                        </h1>
                        <p className="mt-1 text-sm text-white/50">
                            Integraciones, sincronización deportiva y
                            procesamiento de recomendaciones.
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-3">
                        <span className="text-xs text-white/45">
                            Actualizado {timestamp(updatedAt)}
                        </span>
                        <Button
                            icon={<RefreshCw size={15} />}
                            loading={processing === 'refresh'}
                            disabled={processing !== null}
                            onClick={refresh}
                        >
                            Actualizar panel
                        </Button>
                    </div>
                </div>

                <div className="grid grid-cols-2 gap-3 xl:grid-cols-5">
                    {metrics.map(({ label, value, icon: Icon, state }) => (
                        <button
                            key={state}
                            type="button"
                            onClick={() => showMatches(state)}
                            className="rounded-xl border border-white/10 bg-[#111820] p-4 text-left transition hover:border-green-500/40"
                        >
                            <div className="mb-3 flex justify-between gap-2">
                                <Icon size={18} className="text-green-400" />
                                <ArrowUpRight
                                    size={14}
                                    className="text-white/35"
                                />
                            </div>
                            <p className="text-2xl font-bold tabular-nums">
                                {value.toLocaleString('es-MX')}
                            </p>
                            <p className="mt-1 text-xs text-white/55">
                                {label}
                            </p>
                        </button>
                    ))}
                </div>

                <div className="grid gap-3 md:grid-cols-3">
                    {(['nfl', 'football'] as const).map((sport) => (
                        <Card
                            key={sport}
                            size="small"
                            title={sportNames[sport]}
                        >
                            <div className="flex flex-wrap justify-between gap-3 text-sm">
                                <div>
                                    <span className="text-white/50">
                                        Archivados
                                    </span>
                                    <p className="text-xl font-semibold">
                                        {overview[sport].archived}
                                    </p>
                                </div>
                                <div>
                                    <span className="text-white/50">
                                        Con errores
                                    </span>
                                    <p className="text-xl font-semibold">
                                        {overview[sport].issues}
                                    </p>
                                </div>
                            </div>
                            <p className="mt-3 text-xs text-white/50">
                                Calendario actualizado{' '}
                                {timestamp(overview[sport].calendar_updated_at)}
                            </p>
                            {overview[sport].calendar_run && (
                                <p className="mt-2 flex flex-wrap items-center gap-1 text-xs text-white/50">
                                    <Status
                                        value={
                                            overview[sport].calendar_run.status
                                        }
                                    />{' '}
                                    {timestamp(
                                        overview[sport].calendar_run
                                            .occurred_at,
                                    )}{' '}
                                    · {overview[sport].calendar_run.message}
                                </p>
                            )}
                        </Card>
                    ))}
                    <Card
                        title={
                            <span className="flex items-center gap-2">
                                <Wallet size={16} className="text-green-400" />{' '}
                                Portafolio
                            </span>
                        }
                        size="small"
                    >
                        <p className="text-xl font-semibold">
                            {overview.portfolio_pending}
                        </p>
                        <p className="text-xs text-white/50">
                            Apuestas personales vinculadas pendientes
                        </p>
                        <Button
                            size="small"
                            className="mt-3"
                            loading={processing === retryPortfolio.url()}
                            disabled={processing !== null}
                            onClick={() => post(retryPortfolio.url())}
                        >
                            Revisar liquidaciones
                        </Button>
                    </Card>
                </div>

                <Tabs
                    activeKey={tab}
                    onChange={setTab}
                    items={[
                        {
                            key: 'integrations',
                            label: 'Integraciones',
                            children: (
                                <div className="grid gap-3 md:grid-cols-2 2xl:grid-cols-3">
                                    {integrations.map(renderIntegration)}
                                </div>
                            ),
                        },
                        {
                            key: 'matches',
                            label: 'Partidos',
                            children: (
                                <Card size="small">
                                    <div className="mb-4 flex flex-wrap gap-3">
                                        <Select
                                            value={filters.sport}
                                            className="min-w-40"
                                            options={Object.entries(
                                                sportNames,
                                            ).map(([value, label]) => ({
                                                value,
                                                label,
                                            }))}
                                            onChange={(sport: AdminSport) =>
                                                visit({ sport })
                                            }
                                        />
                                        <Select
                                            value={filters.state}
                                            className="min-w-52"
                                            options={stateOptions}
                                            onChange={(state: MatchState) =>
                                                visit({ state })
                                            }
                                        />
                                        <Input.Search
                                            className="min-w-48 flex-1"
                                            placeholder="Equipo o ID externo"
                                            value={search}
                                            onChange={(event) =>
                                                setSearch(event.target.value)
                                            }
                                            onSearch={(value) =>
                                                visit({ search: value })
                                            }
                                            allowClear
                                        />
                                    </div>
                                    <Table<AdminMatch>
                                        rowKey="id"
                                        columns={matchColumns}
                                        dataSource={matches.data}
                                        size="small"
                                        scroll={{ x: 960 }}
                                        pagination={{
                                            current: matches.current_page,
                                            total: matches.total,
                                            pageSize: matches.per_page,
                                            showSizeChanger: false,
                                            onChange: (page) => visit({}, page),
                                        }}
                                        expandable={{
                                            rowExpandable: (row) =>
                                                row.warnings.length > 0 ||
                                                row.next_refresh_at !== null ||
                                                row.finalized_at !== null,
                                            expandedRowRender: (row) => (
                                                <div className="space-y-2 p-2 text-xs">
                                                    <div className="flex flex-wrap gap-4 text-white/60">
                                                        <span>
                                                            Calendario{' '}
                                                            {timestamp(
                                                                row.calendar_updated_at,
                                                            )}
                                                        </span>
                                                        <span>
                                                            Próxima
                                                            actualización{' '}
                                                            {timestamp(
                                                                row.next_refresh_at,
                                                            )}
                                                        </span>
                                                        <span>
                                                            Cierre{' '}
                                                            {timestamp(
                                                                row.finalized_at,
                                                            )}
                                                        </span>
                                                    </div>
                                                    {row.warnings.map(
                                                        (warning) => (
                                                            <div
                                                                key={
                                                                    warning.field
                                                                }
                                                                className="rounded-lg border border-orange-400/20 bg-orange-500/5 p-2 text-orange-200"
                                                            >
                                                                {warning.field}{' '}
                                                                ·{' '}
                                                                {
                                                                    warning.message
                                                                }
                                                            </div>
                                                        ),
                                                    )}
                                                </div>
                                            ),
                                        }}
                                        locale={{
                                            emptyText:
                                                'No hay partidos que coincidan con estos filtros.',
                                        }}
                                    />
                                </Card>
                            ),
                        },
                        {
                            key: 'analyses',
                            label: 'Análisis IA',
                            children: (
                                <div className="space-y-4">
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <Card size="small">
                                            <p className="text-xl font-semibold">
                                                {overview.analyses_today}
                                            </p>
                                            <p className="text-xs text-white/50">
                                                Análisis publicados hoy (UTC)
                                            </p>
                                        </Card>
                                        <Card size="small">
                                            <p className="text-xl font-semibold text-orange-300">
                                                {overview.analyses_failed_today}
                                            </p>
                                            <p className="text-xs text-white/50">
                                                Fallos de generación hoy (UTC)
                                            </p>
                                        </Card>
                                    </div>
                                    <Card
                                        title="Análisis recientes"
                                        size="small"
                                    >
                                        <Table<AdminAnalysis>
                                            rowKey={(row) => row.sport + row.id}
                                            columns={analysisColumns}
                                            dataSource={analyses}
                                            size="small"
                                            scroll={{ x: 750 }}
                                            pagination={false}
                                            locale={{
                                                emptyText:
                                                    'Sin análisis publicados.',
                                            }}
                                        />
                                    </Card>
                                    <Card
                                        title="Errores de generación"
                                        size="small"
                                    >
                                        <Table<AnalysisFailure>
                                            rowKey="id"
                                            columns={failureColumns}
                                            dataSource={analysisFailures}
                                            size="small"
                                            scroll={{ x: 760 }}
                                            pagination={false}
                                            locale={{
                                                emptyText:
                                                    'Sin errores de generación registrados.',
                                            }}
                                        />
                                    </Card>
                                </div>
                            ),
                        },
                        {
                            key: 'queues',
                            label: 'Colas y tareas',
                            children: (
                                <div className="space-y-4">
                                    <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                                        {(
                                            [
                                                [queues.ready, 'En espera'],
                                                [
                                                    queues.running,
                                                    'En ejecución',
                                                ],
                                                [queues.delayed, 'Programadas'],
                                                [queues.failed, 'Fallidas'],
                                            ] as const
                                        ).map(([count, label]) => (
                                            <Card key={label} size="small">
                                                <p className="text-xl font-semibold">
                                                    {count}
                                                </p>
                                                <p className="text-xs text-white/50">
                                                    {label}
                                                </p>
                                            </Card>
                                        ))}
                                    </div>
                                    <Card
                                        title="Tareas recientes"
                                        extra={<Tag>{queues.driver}</Tag>}
                                        size="small"
                                    >
                                        <Table<AdminJob>
                                            rowKey="id"
                                            columns={queueColumns}
                                            dataSource={queues.jobs}
                                            size="small"
                                            scroll={{ x: 760 }}
                                            pagination={false}
                                            locale={{
                                                emptyText:
                                                    'Sin tareas pendientes ni fallidas.',
                                            }}
                                        />
                                    </Card>
                                </div>
                            ),
                        },
                        {
                            key: 'activity',
                            label: 'Actividad',
                            children: (
                                <Card
                                    title="Registro de operaciones"
                                    size="small"
                                >
                                    <Table<AdminEvent>
                                        rowKey="id"
                                        columns={eventColumns}
                                        dataSource={events}
                                        size="small"
                                        scroll={{ x: 1050 }}
                                        pagination={{
                                            pageSize: 15,
                                            showSizeChanger: false,
                                        }}
                                        locale={{
                                            emptyText:
                                                'El registro se llenará conforme se ejecuten las integraciones y tareas.',
                                        }}
                                    />
                                </Card>
                            ),
                        },
                    ]}
                />
            </div>
        </ConfigProvider>
    );
}
