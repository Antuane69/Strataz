import { Button, Select, Spin, Table, Tag } from 'antd';
import type { TableColumnsType } from 'antd';
import { RefreshCw } from 'lucide-react';
import { useEffect, useState } from 'react';
import {
    CartesianGrid,
    Legend,
    Line,
    LineChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import { EmptyState, Panel } from '@/components/nfl-ui';
import { signedPercent } from '@/components/price-comparison';
import { dateTime, marketLabel, selectionLabel } from '@/lib/nfl';
import { show } from '@/routes/odds-history';
import type { SportsGame } from '@/types/nfl';
import type {
    BookmakerSeries,
    HistorySelection,
    OddsHistory,
} from '@/types/odds-history';
import type { RecommendationLeague } from '@/types/portfolio';

const colors = [
    'var(--color-chart-1)',
    'var(--color-chart-2)',
    'var(--color-chart-3)',
    'var(--color-chart-4)',
    'var(--color-chart-5)',
    'var(--color-chart-6)',
    'var(--color-chart-7)',
    'var(--color-chart-8)',
];

export default function OddsHistoryPanel({
    game,
    league,
    updatedAt,
}: {
    game: SportsGame;
    league: RecommendationLeague;
    updatedAt: string | null;
}) {
    const [selections, setSelections] = useState<HistorySelection[]>([]);
    const [market, setMarket] = useState<string>();
    const [selection, setSelection] = useState<string>();
    const [history, setHistory] = useState<OddsHistory | null>(null);
    const [books, setBooks] = useState<string[]>([]);
    const [loadedCatalog, setLoadedCatalog] = useState('');
    const [loadedSeries, setLoadedSeries] = useState('');
    const [catalogError, setCatalogError] = useState(false);
    const [seriesError, setSeriesError] = useState(false);
    const [revision, setRevision] = useState(0);
    const endpoint = show.url({ league, match: game.id });
    const catalogKey = `${endpoint}|${updatedAt}|${revision}`;
    const seriesKey = `${catalogKey}|${selection}`;
    const catalogLoading = loadedCatalog !== catalogKey;
    const seriesLoading = Boolean(selection) && loadedSeries !== seriesKey;

    useEffect(() => {
        const controller = new AbortController();
        let active = true;
        fetch(endpoint, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        })
            .then((response) => {
                if (!response.ok) {
                    throw new Error('No se pudo cargar el catálogo');
                }

                return response.json() as Promise<{
                    selections: HistorySelection[];
                }>;
            })
            .then((data) => {
                if (!active) {
                    return;
                }

                setCatalogError(false);
                setSelections(data.selections);
                const first =
                    data.selections.find(
                        (item) =>
                            item.market ===
                            (league === 'nfl' ? 'moneyline' : 'result_1x2'),
                    ) ?? data.selections[0];
                setMarket((current) =>
                    data.selections.some((item) => item.market === current)
                        ? current
                        : first?.market,
                );
                setSelection((current) =>
                    data.selections.some((item) => item.id === current)
                        ? current
                        : first?.id,
                );
            })
            .catch(() => {
                if (active) {
                    setCatalogError(true);
                }
            })
            .finally(() => {
                if (active) {
                    setLoadedCatalog(catalogKey);
                }
            });

        return () => {
            active = false;
            controller.abort();
        };
    }, [endpoint, league, catalogKey]);

    useEffect(() => {
        if (!selection) {
            return;
        }

        const controller = new AbortController();
        let active = true;
        fetch(show.url({ league, match: game.id }, { query: { selection } }), {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        })
            .then((response) => {
                if (!response.ok) {
                    throw new Error('No se pudo cargar el historial');
                }

                return response.json() as Promise<OddsHistory>;
            })
            .then((data) => {
                if (!active) {
                    return;
                }

                setSeriesError(false);
                setHistory(data);
                setBooks((current) => {
                    const valid = current.filter((id) =>
                        data.series.some((series) => series.id === id),
                    );

                    return valid.length
                        ? valid
                        : data.series.slice(0, 5).map((series) => series.id);
                });
            })
            .catch(() => {
                if (active) {
                    setSeriesError(true);
                    setHistory(null);
                }
            })
            .finally(() => {
                if (active) {
                    setLoadedSeries(seriesKey);
                }
            });

        return () => {
            active = false;
            controller.abort();
        };
    }, [league, game.id, selection, seriesKey]);

    const markets = Array.from(new Set(selections.map((item) => item.market)));
    const options = selections.filter((item) => item.market === market);
    const chartSeries = (history?.series ?? []).filter((series) =>
        books.includes(series.id),
    );
    const points = new Map<number, Record<string, number | null>>();

    for (const [index, series] of chartSeries.entries()) {
        const key = `book_${index}`;

        for (const point of series.points) {
            const time = Date.parse(point.time);
            const row = points.get(time) ?? { time };

            if (row[key] !== undefined && row[key] !== point.odds) {
                row[key] = null;
            } else {
                row[key] = point.odds;
            }

            points.set(time, row);
        }
    }

    const chartData = [...points.values()].sort(
        (a, b) => Number(a.time) - Number(b.time),
    );

    const columns: TableColumnsType<BookmakerSeries> = [
        {
            title: 'Casa',
            dataIndex: 'bookmaker',
            render: (name: string, row) => (
                <div>
                    <span className="font-medium text-white">{name}</span>
                    {row.in_latest_capture ? (
                        <Tag className="ml-2" color="success">
                            Última captura
                        </Tag>
                    ) : (
                        <Tag className="ml-2">Sin cuota reciente</Tag>
                    )}
                </div>
            ),
        },
        {
            title: 'Primera registrada',
            dataIndex: 'first_odds',
            align: 'right',
            render: (value: number | null) =>
                value == null ? '—' : value.toFixed(2),
        },
        {
            title: 'Última cuota',
            dataIndex: 'last_odds',
            align: 'right',
            render: (value: number | null) =>
                value == null ? (
                    '—'
                ) : (
                    <span className="font-semibold text-brand-400">
                        {value.toFixed(2)}
                    </span>
                ),
        },
        {
            title: 'Variación',
            dataIndex: 'movement',
            align: 'right',
            render: (value: number | null) =>
                value == null ? (
                    '—'
                ) : (
                    <span
                        className={
                            value < 0
                                ? 'text-warning-300'
                                : value > 0
                                  ? 'text-success-400'
                                  : 'text-white/65'
                        }
                    >
                        {signedPercent(value)}
                    </span>
                ),
        },
        {
            title: 'Cierre observado',
            dataIndex: 'closing_odds',
            align: 'right',
            render: (value: number | null) =>
                value == null ? '—' : value.toFixed(2),
        },
        {
            title: 'Observada',
            dataIndex: 'last_observed_at',
            render: (value: string) => dateTime(value),
        },
    ];

    return (
        <Panel
            title="Historial y comparación de cuotas"
            subtitle="Precios decimales por casa, selección y línea exacta"
        >
            <div className="mb-4 flex flex-wrap items-center gap-3">
                <Select
                    className="min-w-40"
                    value={market}
                    placeholder="Mercado"
                    options={markets.map((value) => ({
                        value,
                        label: marketLabel(value),
                    }))}
                    onChange={(value) => {
                        setMarket(value);
                        setSelection(
                            selections.find((item) => item.market === value)
                                ?.id,
                        );
                        setBooks([]);
                    }}
                />
                <Select
                    className="min-w-52 flex-1"
                    showSearch
                    optionFilterProp="label"
                    value={selection}
                    placeholder="Selección y línea"
                    options={options.map((item) => ({
                        value: item.id,
                        label: selectionLabel(game, item.selection, item.line, {
                            player_name: item.player_name ?? undefined,
                            team_side: item.team_side,
                        }),
                    }))}
                    onChange={(value) => {
                        setSelection(value);
                        setBooks([]);
                    }}
                />
                <Button
                    loading={catalogLoading || seriesLoading}
                    icon={<RefreshCw size={14} />}
                    onClick={() => setRevision((value) => value + 1)}
                >
                    Actualizar historial
                </Button>
            </div>
            {catalogLoading || seriesLoading ? (
                <div className="grid min-h-40 place-items-center">
                    <Spin />
                </div>
            ) : catalogError || (selection && seriesError) ? (
                <EmptyState>
                    No se pudo consultar el historial guardado. Puedes
                    reintentar.
                </EmptyState>
            ) : !selection || !history?.series.length ? (
                <EmptyState>
                    Aún no existen observaciones para esta selección. Las cuotas
                    se irán guardando durante las próximas actualizaciones.
                </EmptyState>
            ) : (
                <>
                    <div className="rounded-xl border border-white/5 bg-white/[0.02] p-3">
                        <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <p className="text-xs text-white/55">
                                {history.latest_received_at
                                    ? 'Última captura ' +
                                      dateTime(history.latest_received_at)
                                    : 'Historial recuperado'}
                            </p>
                            {history.closing_received_at && (
                                <Tag color="processing">
                                    Referencia de cierre registrada
                                </Tag>
                            )}
                        </div>
                        <Select
                            mode="multiple"
                            maxCount={8}
                            className="mb-4 w-full"
                            value={books}
                            options={history.series.map((series) => ({
                                value: series.id,
                                label: series.bookmaker,
                            }))}
                            onChange={setBooks}
                            placeholder="Selecciona casas para comparar"
                            maxTagCount="responsive"
                        />
                        {chartData.length ? (
                            <div className="h-64 min-w-0 md:h-80">
                                <ResponsiveContainer width="100%" height="100%">
                                    <LineChart
                                        data={chartData}
                                        margin={{
                                            left: 0,
                                            right: 12,
                                            top: 8,
                                            bottom: 4,
                                        }}
                                    >
                                        <CartesianGrid
                                            stroke="var(--color-grid-line)"
                                            vertical={false}
                                        />
                                        <XAxis
                                            dataKey="time"
                                            type="number"
                                            scale="time"
                                            domain={['dataMin', 'dataMax']}
                                            tickFormatter={(value: number) =>
                                                new Intl.DateTimeFormat(
                                                    'es-MX',
                                                    {
                                                        day: 'numeric',
                                                        month: 'short',
                                                        hour: '2-digit',
                                                        minute: '2-digit',
                                                    },
                                                ).format(new Date(value))
                                            }
                                            stroke="var(--color-muted-400)"
                                            tick={{ fontSize: 9 }}
                                            minTickGap={48}
                                        />
                                        <YAxis
                                            domain={['auto', 'auto']}
                                            stroke="var(--color-muted-400)"
                                            tick={{ fontSize: 10 }}
                                            tickFormatter={(value: number) =>
                                                value.toFixed(2)
                                            }
                                            width={42}
                                        />
                                        <Tooltip
                                            labelFormatter={(value) =>
                                                dateTime(
                                                    new Date(
                                                        Number(value),
                                                    ).toISOString(),
                                                )
                                            }
                                            contentStyle={{
                                                background: 'var(--color-surface)',
                                                border: '1px solid var(--color-line)',
                                                borderRadius: 8,
                                            }}
                                            formatter={(value) =>
                                                Number(value).toFixed(2)
                                            }
                                        />
                                        <Legend
                                            wrapperStyle={{ fontSize: '11px' }}
                                        />
                                        {chartSeries.map((series, index) => (
                                            <Line
                                                key={series.id}
                                                name={series.bookmaker}
                                                type="linear"
                                                connectNulls
                                                dataKey={`book_${index}`}
                                                stroke={
                                                    colors[
                                                        index % colors.length
                                                    ]
                                                }
                                                strokeWidth={2}
                                                dot={{ r: 3 }}
                                                isAnimationActive={false}
                                            />
                                        ))}
                                    </LineChart>
                                </ResponsiveContainer>
                            </div>
                        ) : (
                            <EmptyState>
                                Selecciona al menos una casa para ver sus
                                observaciones.
                            </EmptyState>
                        )}
                    </div>
                    <div className="mt-4">
                        <Table<BookmakerSeries>
                            rowKey="id"
                            size="small"
                            columns={columns}
                            dataSource={history.series}
                            pagination={false}
                            scroll={{ x: 820 }}
                        />
                    </div>
                    <p className="mt-3 text-xs text-white/45">
                        La primera cuota es la primera observación registrada.
                        Los cambios se comparan en la misma selección y línea;
                        la referencia de cierre depende de la última captura
                        disponible del proveedor.
                    </p>
                </>
            )}
        </Panel>
    );
}
