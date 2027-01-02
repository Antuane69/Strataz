import { Link } from '@inertiajs/react';
import { Select, Table, Tag } from 'antd';
import type { TableColumnsType } from 'antd';
import { useState } from 'react';
import {
    Bar,
    CartesianGrid,
    ComposedChart,
    Legend,
    Line,
    ReferenceLine,
    ResponsiveContainer,
    Scatter,
    ScatterChart,
    Tooltip,
    XAxis,
    YAxis,
    ZAxis,
} from 'recharts';
import { EmptyState, Panel } from '@/components/nfl-ui';
import { dateTime, marketLabel, resultLabel, selectionLabel } from '@/lib/nfl';
import { show as footballShow } from '@/routes/football';
import { detalle } from '@/routes/public';
import type {
    CalibrationBin,
    ModelCalibration,
    PerformanceBreakdown,
    PerformanceLeague,
    PerformanceRecord,
    PerformanceReport,
} from '@/types/pick-performance';

export const leagueNames: Record<PerformanceLeague, string> = {
    nfl: 'NFL',
    football: 'Premier League',
};

const numberFormat = new Intl.NumberFormat('es-MX');
const shortDate = new Intl.DateTimeFormat('es-MX', {
    day: 'numeric',
    month: 'short',
    year: '2-digit',
    timeZone: 'UTC',
});
const chartTooltip = {
    backgroundColor: 'var(--color-surface)',
    border: '1px solid var(--color-line-strong)',
    borderRadius: 8,
    fontSize: 12,
};
const outcomeColors = {
    won: 'var(--color-success-400)',
    lost: 'var(--color-danger-400)',
    push: 'var(--color-muted-400)',
    void: 'var(--color-muted-500)',
};
const origins = { pregame: 'Prepartido', retrospective: 'Retrospectivo' };
const types = { individual: 'Individuales', parlay: 'Parlays' };
const modelNames: Record<string, string> = {
    'nfl-ridge-v2': 'Modelo avanzado de puntos',
    'nfl-player-empirical-v1': 'Proyecciones de jugadores',
    'points-normal-v1': 'Modelo inicial de puntos',
    'football-poisson-v1': 'Poisson de goles',
};

function percent(value: number | null, signed = false, digits = 1): string {
    return value == null
        ? '—'
        : (signed && value > 0 ? '+' : '') + value.toFixed(digits) + '%';
}

function units(value: number | null): string {
    return value == null
        ? '—'
        : (value > 0 ? '+' : '') + value.toFixed(2) + ' u';
}

function valueColor(value: number | null): string {
    return value == null || value === 0
        ? 'text-white/75'
        : value > 0
          ? 'text-success-400'
          : 'text-danger-300';
}

function periodLabel(value: string): string {
    return shortDate.format(new Date(value + 'T00:00:00Z'));
}

function MetricTile({
    label,
    value,
    detail,
    color = 'text-white',
}: {
    label: string;
    value: string;
    detail: string;
    color?: string;
}) {
    return (
        <div className="min-w-0 rounded-xl border border-white/[0.07] bg-panel p-3.5">
            <p className="text-xs text-white/55">{label}</p>
            <p className={'mt-1 text-2xl font-bold tabular-nums ' + color}>
                {value}
            </p>
            <p className="mt-1 text-xs text-white/45">{detail}</p>
        </div>
    );
}

export function LeagueOverview({ report }: { report: PerformanceReport }) {
    const { stats } = report;
    const decisive = stats.won + stats.lost;
    const counts = [
        {
            key: 'won',
            label: 'Ganados',
            value: stats.won,
            rate: stats.accuracy,
            color: 'text-success-400',
        },
        {
            key: 'lost',
            label: 'Perdidos',
            value: stats.lost,
            rate: decisive ? (stats.lost / decisive) * 100 : null,
            color: 'text-danger-300',
        },
        {
            key: 'push',
            label: 'Push',
            value: stats.push,
            rate: stats.evaluated ? (stats.push / stats.evaluated) * 100 : null,
            color: 'text-white/70',
        },
        {
            key: 'void',
            label: 'Anulados',
            value: stats.void,
            rate: stats.evaluated ? (stats.void / stats.evaluated) * 100 : null,
            color: 'text-white/70',
        },
        {
            key: 'pending',
            label: 'Pendientes',
            value: stats.pending,
            rate: null,
            color: 'text-warning-300',
        },
    ];

    return (
        <Panel
            title={leagueNames[report.league]}
            subtitle={`${numberFormat.format(stats.pregame)} prepartido · ${numberFormat.format(stats.retrospective)} retrospectivos`}
        >
            <div className="grid grid-cols-2 gap-2.5 md:grid-cols-4 2xl:grid-cols-2">
                <MetricTile
                    label="Aciertos"
                    value={percent(stats.accuracy)}
                    detail={`${stats.won} ganados de ${decisive} decisivos`}
                    color="text-success-400"
                />
                <MetricTile
                    label="Evaluados"
                    value={numberFormat.format(stats.evaluated)}
                    detail={`${numberFormat.format(stats.total)} recomendaciones únicas`}
                />
                <MetricTile
                    label="ROI simulado"
                    value={percent(stats.roi, true)}
                    detail={`${units(stats.profit)} · ${stats.quoted} con cuota`}
                    color={valueColor(stats.roi)}
                />
                <MetricTile
                    label="CLV promedio"
                    value={percent(stats.clv_average, true, 2)}
                    detail={`${stats.clv_positive} positivos de ${stats.clv_count} comparables`}
                    color={valueColor(stats.clv_average)}
                />
            </div>
            {stats.evaluated > 0 && (
                <div
                    className="mt-4 flex h-2 overflow-hidden rounded-full bg-white/5"
                    aria-label="Distribución de resultados evaluados"
                >
                    {(['won', 'lost', 'push', 'void'] as const).map((key) => (
                        <div
                            key={key}
                            title={`${counts.find((item) => item.key === key)?.label}: ${stats[key]}`}
                            style={{
                                width:
                                    (stats[key] / stats.evaluated) * 100 + '%',
                                backgroundColor: outcomeColors[key],
                            }}
                        />
                    ))}
                </div>
            )}
            <div className="mt-4 grid grid-cols-3 gap-2 sm:grid-cols-5">
                {counts.map((item) => (
                    <div
                        key={item.key}
                        className="min-w-0 border-l border-white/10 pl-2"
                    >
                        <p className="text-[11px] text-white/50">
                            {item.label}
                        </p>
                        <p
                            className={
                                'text-lg font-semibold tabular-nums ' +
                                item.color
                            }
                        >
                            {item.value}
                        </p>
                        {item.key !== 'pending' && (
                            <p className="text-[11px] text-white/40">
                                {percent(item.rate)}
                            </p>
                        )}
                    </div>
                ))}
            </div>
            <p className="mt-3 text-[11px] text-white/40">
                Aciertos/fallos sobre ganados y perdidos. Push y anulados sobre
                el total evaluado.
            </p>
            <a
                href={'#rendimiento-' + report.league}
                className="mt-3 inline-block text-xs font-semibold text-brand-400 hover:underline"
            >
                Ver rendimiento de {leagueNames[report.league]} ↓
            </a>
        </Panel>
    );
}

function BreakdownTable({
    rows,
    heading,
    labels,
}: {
    rows: PerformanceBreakdown[];
    heading: string;
    labels?: Record<string, string>;
}) {
    if (!rows.length) {
        return (
            <EmptyState>
                Sin recomendaciones para los filtros elegidos.
            </EmptyState>
        );
    }

    const columns: TableColumnsType<PerformanceBreakdown> = [
        {
            title: heading,
            dataIndex: 'key',
            render: (key: string) => (
                <span className="font-medium text-white">
                    {labels?.[key] ?? marketLabel(key)}
                </span>
            ),
        },
        { title: 'Total', dataIndex: 'total', align: 'right' },
        {
            title: 'Evaluados',
            dataIndex: 'evaluated',
            align: 'right',
            sorter: (left, right) => left.evaluated - right.evaluated,
        },
        {
            title: 'Aciertos',
            key: 'accuracy',
            align: 'right',
            render: (_, row) => (
                <span className="font-semibold text-success-400">
                    {row.won} · {percent(row.accuracy)}
                </span>
            ),
            sorter: (left, right) =>
                (left.accuracy ?? -1) - (right.accuracy ?? -1),
        },
        {
            title: 'Fallos',
            key: 'lost',
            align: 'right',
            render: (_, row) => (
                <span className="text-danger-300">
                    {row.lost} ·{' '}
                    {percent(
                        row.won + row.lost > 0
                            ? (row.lost / (row.won + row.lost)) * 100
                            : null,
                    )}
                </span>
            ),
        },
        {
            title: 'Push',
            key: 'push',
            align: 'right',
            render: (_, row) =>
                `${row.push} · ${percent(row.evaluated > 0 ? (row.push / row.evaluated) * 100 : null)}`,
        },
        {
            title: 'Anulados',
            key: 'void',
            align: 'right',
            render: (_, row) =>
                `${row.void} · ${percent(row.evaluated > 0 ? (row.void / row.evaluated) * 100 : null)}`,
        },
        { title: 'Pendientes', dataIndex: 'pending', align: 'right' },
        { title: 'Con cuota', dataIndex: 'quoted', align: 'right' },
        {
            title: 'Neto (u)',
            key: 'profit',
            align: 'right',
            render: (_, row) => (
                <span className={valueColor(row.profit)}>
                    {units(row.profit)}
                </span>
            ),
        },
        {
            title: 'ROI',
            key: 'roi',
            align: 'right',
            render: (_, row) => (
                <span className={valueColor(row.roi)}>
                    {percent(row.roi, true)}
                </span>
            ),
            sorter: (left, right) =>
                (left.roi ?? -Infinity) - (right.roi ?? -Infinity),
        },
    ];

    return (
        <Table<PerformanceBreakdown>
            rowKey="key"
            size="small"
            columns={columns}
            dataSource={rows}
            pagination={false}
            scroll={{ x: 1050 }}
        />
    );
}

function PerformanceTrendCharts({ report }: { report: PerformanceReport }) {
    const hasEvaluations = report.trend.some((point) => point.evaluated > 0);
    const hasQuoted = report.trend.some((point) => point.quoted > 0);

    return (
        <div className="grid min-w-0 gap-4 2xl:grid-cols-2">
            <Panel
                title="Evolución de aciertos"
                subtitle="Efectividad acumulada y muestra evaluada en cada periodo"
            >
                {hasEvaluations ? (
                    <div className="h-64 min-w-0">
                        <ResponsiveContainer width="100%" height="100%">
                            <ComposedChart
                                data={report.trend}
                                margin={{
                                    top: 8,
                                    right: 0,
                                    left: 0,
                                    bottom: 0,
                                }}
                            >
                                <CartesianGrid
                                    stroke="var(--color-grid-line)"
                                    vertical={false}
                                />
                                <XAxis
                                    dataKey="period"
                                    tickFormatter={periodLabel}
                                    stroke="var(--color-muted-400)"
                                    tick={{ fontSize: 10 }}
                                    minTickGap={25}
                                />
                                <YAxis
                                    yAxisId="rate"
                                    domain={[0, 100]}
                                    unit="%"
                                    stroke="var(--color-muted-400)"
                                    tick={{ fontSize: 10 }}
                                    width={42}
                                />
                                <YAxis
                                    yAxisId="sample"
                                    orientation="right"
                                    allowDecimals={false}
                                    stroke="var(--color-muted-400)"
                                    tick={{ fontSize: 10 }}
                                    width={32}
                                />
                                <Tooltip
                                    labelFormatter={(value) =>
                                        periodLabel(String(value))
                                    }
                                    contentStyle={chartTooltip}
                                />
                                <Legend wrapperStyle={{ fontSize: 11 }} />
                                <Bar
                                    yAxisId="sample"
                                    name="Evaluados en el periodo"
                                    dataKey="evaluated"
                                    fill="var(--color-muted-700)"
                                    radius={[4, 4, 0, 0]}
                                    maxBarSize={44}
                                    isAnimationActive={false}
                                />
                                <Line
                                    yAxisId="rate"
                                    name="Acierto acumulado (%)"
                                    dataKey="cumulative_accuracy"
                                    stroke="var(--color-success-400)"
                                    strokeWidth={2}
                                    type="linear"
                                    dot={{ r: 3 }}
                                    isAnimationActive={false}
                                />
                            </ComposedChart>
                        </ResponsiveContainer>
                    </div>
                ) : (
                    <EmptyState>
                        El historial aún no contiene resultados liquidados.
                    </EmptyState>
                )}
            </Panel>
            <Panel
                title="Rentabilidad histórica"
                subtitle="Beneficio acumulado simulado en unidades dentro del periodo seleccionado"
            >
                {hasQuoted ? (
                    <div className="h-64 min-w-0">
                        <ResponsiveContainer width="100%" height="100%">
                            <ComposedChart
                                data={report.trend}
                                margin={{
                                    top: 8,
                                    right: 12,
                                    left: 0,
                                    bottom: 0,
                                }}
                            >
                                <CartesianGrid
                                    stroke="var(--color-grid-line)"
                                    vertical={false}
                                />
                                <XAxis
                                    dataKey="period"
                                    tickFormatter={periodLabel}
                                    stroke="var(--color-muted-400)"
                                    tick={{ fontSize: 10 }}
                                    minTickGap={25}
                                />
                                <YAxis
                                    stroke="var(--color-muted-400)"
                                    tick={{ fontSize: 10 }}
                                    width={45}
                                />
                                <ReferenceLine
                                    y={0}
                                    stroke="var(--color-muted-400)"
                                    strokeDasharray="4 4"
                                />
                                <Tooltip
                                    labelFormatter={(value) =>
                                        periodLabel(String(value))
                                    }
                                    contentStyle={chartTooltip}
                                    formatter={(value) =>
                                        units(
                                            typeof value === 'number'
                                                ? value
                                                : null,
                                        )
                                    }
                                />
                                <Legend wrapperStyle={{ fontSize: 11 }} />
                                <Bar
                                    name="Neto del periodo"
                                    dataKey="profit"
                                    fill="var(--color-muted-500)"
                                    maxBarSize={36}
                                    isAnimationActive={false}
                                />
                                <Line
                                    name="Neto acumulado"
                                    dataKey="cumulative_profit"
                                    type="linear"
                                    stroke="var(--color-info-400)"
                                    strokeWidth={2}
                                    dot={{ r: 3 }}
                                    isAnimationActive={false}
                                />
                            </ComposedChart>
                        </ResponsiveContainer>
                    </div>
                ) : (
                    <EmptyState>
                        Se necesitan recomendaciones liquidadas con una cuota
                        decimal publicada.
                    </EmptyState>
                )}
            </Panel>
        </div>
    );
}

function ModelCalibrationPanel({
    models,
    minimumSample,
}: {
    models: ModelCalibration[];
    minimumSample: number;
}) {
    const [selected, setSelected] = useState<string>();
    const model = models.find((item) => item.version === selected) ?? models[0];
    const binColumns: TableColumnsType<CalibrationBin> = [
        {
            title: 'Grupo',
            key: 'range',
            render: (_, bin) => `${bin.from}–${bin.to}%`,
        },
        { title: 'Muestra', dataIndex: 'count', align: 'right' },
        {
            title: 'Esperado',
            dataIndex: 'expected',
            align: 'right',
            render: (value: number) => percent(value),
        },
        {
            title: 'Observado',
            dataIndex: 'observed',
            align: 'right',
            render: (value: number) => percent(value),
        },
    ];

    return (
        <Panel
            title="Calibración del modelo"
            subtitle="Probabilidades condicionales de picks individuales prepartido con resultado de victoria o derrota"
        >
            {!model ? (
                <EmptyState>
                    Sin probabilidades de modelos registradas para esta
                    selección de filtros.
                </EmptyState>
            ) : (
                <>
                    <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <Select
                            className="min-w-56 flex-1 sm:flex-none"
                            value={model.version}
                            onChange={setSelected}
                            options={models.map((item) => ({
                                value: item.version,
                                label: modelNames[item.version] ?? item.version,
                            }))}
                        />
                        <span className="text-xs text-white/45">
                            {model.version}
                        </span>
                    </div>
                    <div className="grid grid-cols-2 gap-2.5 lg:grid-cols-3">
                        <MetricTile
                            label="Picks con probabilidad"
                            value={numberFormat.format(model.published)}
                            detail="Pronósticos prepartido"
                        />
                        <MetricTile
                            label="Muestra de calibración"
                            value={numberFormat.format(model.sample)}
                            detail={`${minimumSample} resultados mínimos para Brier`}
                        />
                        <MetricTile
                            label="Brier medio"
                            value={
                                model.brier == null
                                    ? '—'
                                    : model.brier.toFixed(4)
                            }
                            detail="Menor error es mejor"
                        />
                    </div>
                    {model.sample === 0 ? (
                        <div className="mt-4">
                            <EmptyState>
                                Las probabilidades están registradas. La gráfica
                                estará disponible cuando se evalúen los primeros
                                picks de este modelo.
                            </EmptyState>
                        </div>
                    ) : (
                        <>
                            {model.sample < minimumSample && (
                                <p className="mt-4 rounded-lg border border-warning-500/20 bg-warning-500/5 p-3 text-xs text-warning-200">
                                    Muestra preliminar ({model.sample}/
                                    {minimumSample}). Los puntos describen los
                                    resultados observados; el error Brier se
                                    publicará al alcanzar el mínimo.
                                </p>
                            )}
                            <div className="mt-4 grid min-w-0 gap-4 2xl:grid-cols-2">
                                <div>
                                    <h3 className="mb-1 text-sm font-semibold">
                                        Probabilidad esperada vs. observada
                                    </h3>
                                    <p className="text-xs text-white/50">
                                        La diagonal representa una calibración
                                        ideal.
                                    </p>
                                    <div className="h-64 min-w-0">
                                        <ResponsiveContainer
                                            width="100%"
                                            height="100%"
                                        >
                                            <ScatterChart
                                                margin={{
                                                    top: 12,
                                                    right: 15,
                                                    left: 0,
                                                    bottom: 0,
                                                }}
                                            >
                                                <CartesianGrid stroke="var(--color-grid-line)" />
                                                <XAxis
                                                    type="number"
                                                    dataKey="expected"
                                                    name="Esperada"
                                                    domain={[0, 100]}
                                                    unit="%"
                                                    stroke="var(--color-muted-400)"
                                                    tick={{ fontSize: 10 }}
                                                />
                                                <YAxis
                                                    type="number"
                                                    dataKey="observed"
                                                    name="Observada"
                                                    domain={[0, 100]}
                                                    unit="%"
                                                    stroke="var(--color-muted-400)"
                                                    tick={{ fontSize: 10 }}
                                                    width={40}
                                                />
                                                <ZAxis
                                                    type="number"
                                                    dataKey="count"
                                                    name="Muestra"
                                                    range={[60, 200]}
                                                />
                                                <ReferenceLine
                                                    segment={[
                                                        { x: 0, y: 0 },
                                                        { x: 100, y: 100 },
                                                    ]}
                                                    stroke="var(--color-muted-400)"
                                                    strokeDasharray="4 4"
                                                />
                                                <Tooltip
                                                    cursor={{
                                                        strokeDasharray: '3 3',
                                                    }}
                                                    contentStyle={chartTooltip}
                                                />
                                                <Scatter
                                                    data={model.bins}
                                                    name="Grupos de probabilidad"
                                                    fill="var(--color-success-400)"
                                                    isAnimationActive={false}
                                                />
                                            </ScatterChart>
                                        </ResponsiveContainer>
                                    </div>
                                    <Table<CalibrationBin>
                                        rowKey="from"
                                        pagination={false}
                                        size="small"
                                        dataSource={model.bins}
                                        columns={binColumns}
                                        scroll={{ x: 300 }}
                                    />
                                </div>
                                <div>
                                    <h3 className="mb-1 text-sm font-semibold">
                                        Evolución de Brier
                                    </h3>
                                    <p className="text-xs text-white/50">
                                        Error acumulado por periodo de los
                                        pronósticos seleccionados.
                                    </p>
                                    {model.evolution.some(
                                        (point) => point.brier != null,
                                    ) ? (
                                        <div className="h-64 min-w-0">
                                            <ResponsiveContainer
                                                width="100%"
                                                height="100%"
                                            >
                                                <ComposedChart
                                                    data={model.evolution}
                                                    margin={{
                                                        top: 8,
                                                        right: 0,
                                                        left: 0,
                                                        bottom: 0,
                                                    }}
                                                >
                                                    <CartesianGrid
                                                        stroke="var(--color-grid-line)"
                                                        vertical={false}
                                                    />
                                                    <XAxis
                                                        dataKey="period"
                                                        tickFormatter={
                                                            periodLabel
                                                        }
                                                        stroke="var(--color-muted-400)"
                                                        tick={{ fontSize: 10 }}
                                                        minTickGap={22}
                                                    />
                                                    <YAxis
                                                        yAxisId="brier"
                                                        domain={[0, 1]}
                                                        stroke="var(--color-muted-400)"
                                                        tick={{ fontSize: 10 }}
                                                        width={40}
                                                    />
                                                    <YAxis
                                                        yAxisId="count"
                                                        orientation="right"
                                                        allowDecimals={false}
                                                        stroke="var(--color-muted-400)"
                                                        tick={{ fontSize: 10 }}
                                                        width={32}
                                                    />
                                                    <Tooltip
                                                        contentStyle={
                                                            chartTooltip
                                                        }
                                                        labelFormatter={(
                                                            value,
                                                        ) =>
                                                            periodLabel(
                                                                String(value),
                                                            )
                                                        }
                                                    />
                                                    <Legend
                                                        wrapperStyle={{
                                                            fontSize: 11,
                                                        }}
                                                    />
                                                    <Bar
                                                        yAxisId="count"
                                                        name="Muestra acumulada"
                                                        dataKey="cumulative_count"
                                                        fill="var(--color-muted-700)"
                                                        maxBarSize={32}
                                                        isAnimationActive={
                                                            false
                                                        }
                                                    />
                                                    <Line
                                                        yAxisId="brier"
                                                        name="Brier acumulado"
                                                        dataKey="brier"
                                                        stroke="var(--color-info-400)"
                                                        strokeWidth={2}
                                                        type="linear"
                                                        dot={{ r: 3 }}
                                                        isAnimationActive={
                                                            false
                                                        }
                                                    />
                                                </ComposedChart>
                                            </ResponsiveContainer>
                                        </div>
                                    ) : (
                                        <div className="mt-4">
                                            <EmptyState>
                                                La evolución del error aparecerá
                                                al contar con {minimumSample}{' '}
                                                resultados comparables.
                                            </EmptyState>
                                        </div>
                                    )}
                                </div>
                            </div>
                        </>
                    )}
                </>
            )}
        </Panel>
    );
}

function RecommendationRecords({
    report,
    timezone,
    onPage,
}: {
    report: PerformanceReport;
    timezone: string;
    onPage: (page: number) => void;
}) {
    const columns: TableColumnsType<PerformanceRecord> = [
        {
            title: 'Encuentro',
            key: 'match',
            render: (_, record) => (
                <div>
                    <Link
                        href={
                            record.league === 'nfl'
                                ? detalle.url(record.match_id)
                                : footballShow.url(record.match_id)
                        }
                        className="font-medium text-white hover:!text-brand-400"
                    >
                        {record.home.name} vs {record.away.name}
                    </Link>
                    <p className="mt-1 text-xs text-white/45">
                        {dateTime(record.kickoff_at, timezone)}
                    </p>
                </div>
            ),
        },
        {
            title: 'Selección',
            key: 'selection',
            render: (_, record) => (
                <div>
                    <p className="text-xs font-medium text-white/65">
                        {marketLabel(record.market)}
                    </p>
                    {record.legs.map((leg, index) => (
                        <p key={index} className="mt-1 text-xs text-white/75">
                            {record.type === 'parlay' && leg.market
                                ? marketLabel(leg.market) + ' · '
                                : ''}
                            {leg.selection
                                ? selectionLabel(
                                      record,
                                      leg.selection,
                                      leg.line ?? null,
                                      leg,
                                  )
                                : 'Selección sin detalle'}
                        </p>
                    ))}
                </div>
            ),
        },
        {
            title: 'Origen',
            key: 'origin',
            render: (_, record) => (
                <div>
                    <Tag color={record.origin === 'pregame' ? 'blue' : 'gold'}>
                        {origins[record.origin]}
                    </Tag>
                    <p className="mt-1 text-xs text-white/45">
                        {dateTime(record.generated_at, timezone)}
                    </p>
                </div>
            ),
        },
        {
            title: 'Cuota',
            key: 'odds',
            align: 'right',
            render: (_, record) => (
                <div>
                    {record.odds != null ? record.odds.toFixed(2) : '—'}
                    {record.bookmaker && (
                        <p className="mt-1 text-xs text-white/45">
                            {record.bookmaker}
                        </p>
                    )}
                </div>
            ),
        },
        {
            title: 'Resultado',
            key: 'result',
            render: (_, record) => (
                <Tag
                    color={
                        record.result === 'won'
                            ? 'green'
                            : record.result === 'lost'
                              ? 'red'
                              : [
                                      'pending',
                                      'unresolved',
                                      'retrospective',
                                  ].includes(record.result)
                                ? 'gold'
                                : 'default'
                    }
                >
                    {resultLabel(record.result)}
                </Tag>
            ),
        },
        {
            title: 'Neto',
            key: 'profit',
            align: 'right',
            render: (_, record) => (
                <span className={valueColor(record.profit)}>
                    {units(record.profit)}
                </span>
            ),
        },
    ];

    return (
        <Panel
            title="Registro de evaluación"
            subtitle="Selecciones únicas contabilizadas, con su fecha de publicación, origen y liquidación"
        >
            {report.records.total ? (
                <Table<PerformanceRecord>
                    rowKey="id"
                    size="small"
                    columns={columns}
                    dataSource={report.records.data}
                    scroll={{ x: 860 }}
                    pagination={{
                        current: report.records.page,
                        pageSize: report.records.per_page,
                        total: report.records.total,
                        showSizeChanger: false,
                        onChange: onPage,
                    }}
                />
            ) : (
                <EmptyState>
                    No hay recomendaciones para los filtros elegidos.
                </EmptyState>
            )}
        </Panel>
    );
}

export default function LeaguePerformanceReport({
    report,
    timezone,
    minimumSample,
    onPage,
}: {
    report: PerformanceReport;
    timezone: string;
    minimumSample: number;
    onPage: (page: number) => void;
}) {
    return (
        <section
            id={'rendimiento-' + report.league}
            className="scroll-mt-28 space-y-4"
        >
            <div className="flex items-center justify-between gap-3 border-b border-white/10 pb-3">
                <h2 className="flex items-center gap-2 text-xl font-bold">
                    <span className="text-brand-400" aria-hidden>
                        {report.league === 'nfl' ? '🏈' : '⚽'}
                    </span>{' '}
                    {leagueNames[report.league]}
                </h2>
                <span className="text-xs text-white/50">
                    {numberFormat.format(report.stats.total)} recomendaciones
                </span>
            </div>
            <PerformanceTrendCharts report={report} />
            <Panel
                title="Rendimiento por mercado"
                subtitle="Las combinaciones cuentan como una recomendación y los porcentajes indican la muestra del mercado"
            >
                <BreakdownTable rows={report.by_market} heading="Mercado" />
            </Panel>
            <Panel
                title="Comparación de picks"
                subtitle="Desglose por tipo y origen de la publicación"
            >
                <h3 className="mb-2 text-sm font-semibold text-white/75">
                    Por tipo de recomendación
                </h3>
                <BreakdownTable
                    rows={report.by_type}
                    heading="Tipo"
                    labels={types}
                />
                <h3 className="mt-5 mb-2 text-sm font-semibold text-white/75">
                    Por origen
                </h3>
                <BreakdownTable
                    rows={report.by_origin}
                    heading="Origen"
                    labels={origins}
                />
            </Panel>
            <ModelCalibrationPanel
                models={report.models}
                minimumSample={minimumSample}
            />
            <RecommendationRecords
                report={report}
                timezone={timezone}
                onPage={onPage}
            />
        </section>
    );
}
