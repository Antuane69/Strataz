import { Segmented, Table } from 'antd';
import { useState } from 'react';
import { EmptyState, Panel } from '@/components/nfl-ui';
import { signedPercent } from '@/components/price-comparison';
import { balanceColor, money, monthLabel, percent } from '@/lib/portfolio';
import type { Breakdown, PortfolioProps } from '@/types/portfolio';

type Period = 'month' | 'year' | 'lifetime';

export function Metric({
    label,
    value,
    color = 'text-white',
    detail,
}: {
    label: string;
    value: string;
    color?: string;
    detail?: string;
}) {
    return (
        <div className="min-w-0 rounded-xl border border-white/5 bg-surface p-4">
            <p className="text-xs font-medium text-white/55">{label}</p>
            <p
                className={
                    'mt-2 text-xl font-bold break-words tabular-nums ' + color
                }
            >
                {value}
            </p>
            {detail && <p className="mt-1 text-xs text-white/45">{detail}</p>}
        </div>
    );
}

function BreakdownTable({ rows }: { rows: Breakdown[] }) {
    if (!rows.length) {
        return <EmptyState>Sin registros para este periodo.</EmptyState>;
    }

    return (
        <Table<Breakdown>
            rowKey="key"
            size="small"
            pagination={false}
            dataSource={rows}
            scroll={{ x: 400 }}
            columns={[
                { title: 'Categoría', dataIndex: 'label' },
                { title: 'Apuestas', dataIndex: 'count', align: 'right' },
                {
                    title: 'Apostado',
                    align: 'right',
                    render: (_, row) => money(row.stake_cents),
                },
                {
                    title: 'Neto',
                    align: 'right',
                    render: (_, row) => (
                        <span className={balanceColor(row.net_cents)}>
                            {money(row.net_cents, true)}
                        </span>
                    ),
                },
                {
                    title: 'ROI',
                    align: 'right',
                    render: (_, row) => percent(row.roi),
                },
            ]}
        />
    );
}

export default function PortfolioAnalytics({
    monthly,
    annual,
    lifetime,
    months,
    bestMonth,
    worstMonth,
    bySport,
    byType,
    month,
    onMonthChange,
}: Pick<
    PortfolioProps,
    | 'monthly'
    | 'annual'
    | 'lifetime'
    | 'months'
    | 'bestMonth'
    | 'worstMonth'
    | 'bySport'
    | 'byType'
    | 'month'
> & { onMonthChange: (month: string) => void }) {
    const [period, setPeriod] = useState<Period>('month');
    const summary = { month: monthly, year: annual, lifetime }[period];
    const label = {
        month: monthLabel(month),
        year: month.slice(0, 4),
        lifetime: 'Historial completo',
    }[period];
    const maxNet = Math.max(1, ...months.map((row) => Math.abs(row.net_cents)));

    return (
        <div className="space-y-5">
            <Panel title="Rendimiento" subtitle={label + ' · MXN'}>
                <Segmented<Period>
                    value={period}
                    onChange={setPeriod}
                    options={[
                        { label: 'Mes', value: 'month' },
                        { label: 'Año', value: 'year' },
                        { label: 'Historial', value: 'lifetime' },
                    ]}
                />
                <div className="mt-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <Metric
                        label="Balance neto"
                        value={money(summary.net_cents, true)}
                        color={balanceColor(summary.net_cents)}
                    />
                    <Metric
                        label="Total apostado"
                        value={money(summary.stake_cents)}
                        detail={summary.count + ' apuestas'}
                    />
                    <Metric
                        label="Total recuperado"
                        value={money(summary.recovered_cents)}
                        detail={summary.settled_count + ' liquidadas'}
                    />
                    <Metric
                        label="Pendiente"
                        value={money(summary.pending_cents)}
                        detail={summary.pending_count + ' apuestas'}
                    />
                    <Metric
                        label="ROI liquidado"
                        value={percent(summary.roi)}
                        color={balanceColor(summary.net_cents)}
                    />
                    <Metric
                        label="CLV promedio"
                        value={
                            summary.clv_average == null
                                ? '—'
                                : signedPercent(summary.clv_average)
                        }
                        detail={
                            summary.clv_positive +
                            ' positivas de ' +
                            summary.clv_count +
                            ' comparables'
                        }
                    />
                    <Metric
                        label="Aciertos"
                        value={percent(summary.accuracy)}
                        detail={
                            summary.won +
                            ' ganadas · ' +
                            summary.lost +
                            ' perdidas'
                        }
                    />
                    <Metric
                        label="Apuestas evaluadas"
                        value={String(summary.evaluated)}
                        detail={
                            summary.void +
                            ' anuladas · ' +
                            summary.cashout +
                            ' cobros anticipados'
                        }
                    />
                    <Metric
                        label="Promedio apostado"
                        value={money(summary.average_stake_cents)}
                    />
                    <Metric
                        label="Promedio de retorno"
                        value={money(summary.average_return_cents)}
                        detail="Por apuesta liquidada"
                    />
                </div>
                <p className="mt-4 text-xs text-white/45">
                    El ROI incluye apuestas liquidadas. Los aciertos se calculan
                    sobre ganadas y perdidas.
                </p>
            </Panel>
            <Panel
                title={'Balance mensual · ' + month.slice(0, 4)}
                subtitle="Balance de las apuestas registradas en cada mes."
            >
                <div className="grid grid-cols-6 gap-2 sm:grid-cols-12">
                    {months.map((row) => {
                        const height = (Math.abs(row.net_cents) / maxNet) * 100;

                        return (
                            <button
                                type="button"
                                key={row.month}
                                title={
                                    monthLabel(row.month) +
                                    ' · ' +
                                    money(row.net_cents, true)
                                }
                                aria-label={
                                    monthLabel(row.month) +
                                    ', ' +
                                    money(row.net_cents, true)
                                }
                                aria-pressed={row.month === month}
                                onClick={() => onMonthChange(row.month)}
                                className={
                                    'flex min-w-0 flex-col items-center gap-1 rounded-md px-1 py-2 transition hover:bg-white/10 ' +
                                    (row.month === month
                                        ? 'bg-white/5 ring-1 ring-brand-500/50'
                                        : '')
                                }
                            >
                                <div className="flex h-24 w-full flex-col items-center justify-center">
                                    <div className="flex h-1/2 w-full items-end justify-center border-b border-white/20">
                                        {row.net_cents > 0 && (
                                            <span
                                                className="w-4 max-w-full rounded-t bg-success-500"
                                                style={{ height: height + '%' }}
                                            />
                                        )}
                                    </div>
                                    <div className="flex h-1/2 w-full items-start justify-center">
                                        {row.net_cents < 0 && (
                                            <span
                                                className="w-4 max-w-full rounded-b bg-danger-500"
                                                style={{ height: height + '%' }}
                                            />
                                        )}
                                    </div>
                                </div>
                                <span className="text-xs text-white/60 capitalize">
                                    {monthLabel(row.month, true)}
                                </span>
                            </button>
                        );
                    })}
                </div>
                <div className="mt-5 grid grid-cols-2 gap-3">
                    <Metric
                        label="Mejor mes"
                        value={
                            bestMonth ? money(bestMonth.net_cents, true) : '—'
                        }
                        color={balanceColor(bestMonth?.net_cents ?? null)}
                        detail={
                            bestMonth
                                ? monthLabel(bestMonth.month)
                                : 'Sin liquidaciones'
                        }
                    />
                    <Metric
                        label="Peor mes"
                        value={
                            worstMonth ? money(worstMonth.net_cents, true) : '—'
                        }
                        color={balanceColor(worstMonth?.net_cents ?? null)}
                        detail={
                            worstMonth
                                ? monthLabel(worstMonth.month)
                                : 'Sin liquidaciones'
                        }
                    />
                </div>
            </Panel>
            <div className="grid gap-5 2xl:grid-cols-2">
                <Panel
                    title="Rendimiento por deporte"
                    subtitle={'Año ' + month.slice(0, 4)}
                >
                    <BreakdownTable rows={bySport} />
                </Panel>
                <Panel
                    title="Individuales y parlays"
                    subtitle={'Año ' + month.slice(0, 4)}
                >
                    <BreakdownTable rows={byType} />
                </Panel>
            </div>
        </div>
    );
}
