import { Head, Link, router, usePage } from '@inertiajs/react';
import { Button, ConfigProvider, Popconfirm, Select, Tag } from 'antd';
import {
    ChevronLeft,
    ChevronRight,
    Pencil,
    Plus,
    Trash2,
    Wallet,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { EmptyState, Panel } from '@/components/nfl-ui';
import BetEditor from '@/components/portfolio/bet-editor';
import PortfolioAnalytics, {
    Metric,
} from '@/components/portfolio/portfolio-analytics';
import PortfolioBudget from '@/components/portfolio/portfolio-budget';
import { PriceComparisonInfo } from '@/components/price-comparison';
import { useFlashToast } from '@/hooks/use-flash-toast';
import { resultLabel } from '@/lib/nfl';
import {
    balanceColor,
    calendarDays,
    dayLabel,
    money,
    monthLabel,
    options,
    previousCalendarDay,
    shiftMonth,
} from '@/lib/portfolio';
import { pixelStatsTheme } from '@/lib/theme';
import { show as footballShow } from '@/routes/football';
import { destroy, index } from '@/routes/portfolio';
import { detalle } from '@/routes/public';
import type {
    BetStatus,
    PersonalBet,
    PortfolioFilters,
    PortfolioProps,
} from '@/types/portfolio';

const statusColors: Record<BetStatus, string> = {
    pending: 'default',
    won: 'green',
    lost: 'red',
    void: 'default',
    cashout: 'blue',
};
const weekdays = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];

export default function Portfolio(props: PortfolioProps) {
    const {
        month,
        today,
        selectedDate: initialSelectedDate,
        recommendation,
        timezone,
        currentYear,
        years,
        filters,
        sports,
        types,
        statuses,
        bets,
        days,
        monthly,
        budget,
    } = props;
    const { url } = usePage();
    const [selected, setSelected] = useState(
        initialSelectedDate ??
            (today.startsWith(month) ? today : month + '-01'),
    );
    const [editor, setEditor] = useState<{
        date: string;
        bet?: PersonalBet;
    } | null>(null);
    const requestedTimezone = useRef<string | null>(null);
    useFlashToast();

    useEffect(() => {
        const localZone = Intl.DateTimeFormat().resolvedOptions().timeZone;

        if (localZone === timezone) {
            requestedTimezone.current = null;
        } else if (localZone && requestedTimezone.current !== localZone) {
            requestedTimezone.current = localZone;
            router.get(
                index.url(),
                Object.fromEntries(
                    new URLSearchParams(url.split('?')[1] ?? ''),
                ),
                {
                    headers: { 'X-PixelStats-Timezone': localZone },
                    replace: true,
                    preserveScroll: true,
                    preserveState: true,
                },
            );
        }
    }, [timezone, url]);

    const year = Number(month.slice(0, 4));
    const selectedDate = selected.startsWith(month)
        ? selected
        : today.startsWith(month)
          ? today
          : month + '-01';
    const selectedBets = bets.filter((bet) => bet.bet_date === selectedDate);
    const selectedSummary = days[selectedDate];
    const canAdd =
        year === currentYear || selectedDate === previousCalendarDay(today);

    function navigate(
        nextMonth: string,
        nextFilters: PortfolioFilters = filters,
        replace = false,
    ) {
        router.get(
            index.url(),
            {
                month: nextMonth,
                ...(nextFilters.sport ? { sport: nextFilters.sport } : {}),
                ...(nextFilters.type ? { type: nextFilters.type } : {}),
            },
            { preserveScroll: true, preserveState: true, replace },
        );
    }

    function addBet(date: string) {
        setEditor({ date });
    }

    return (
        <ConfigProvider
            theme={pixelStatsTheme(true, 8)}
        >
            <Head title="Portafolio de apuestas" />
            <div className="mx-auto max-w-[1500px] space-y-5 px-3 pt-5 pb-12 sm:px-5">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div className="flex items-start gap-3">
                        <div className="grid size-12 shrink-0 place-items-center rounded-xl bg-brand-500/10 text-brand-400">
                            <Wallet size={24} />
                        </div>
                        <div>
                            <h1 className="text-2xl font-bold">
                                Portafolio de apuestas
                            </h1>
                            <p className="mt-1 text-sm text-white/55">
                                Registra tus apuestas y consulta tu rendimiento
                                personal en MXN.
                            </p>
                        </div>
                    </div>
                    <Button
                        type="primary"
                        size="large"
                        icon={<Plus size={17} />}
                        onClick={() => addBet(canAdd ? selectedDate : today)}
                    >
                        Registrar apuesta
                    </Button>
                </header>
                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <Metric
                        label="Balance del mes"
                        value={money(monthly.net_cents, true)}
                        color={balanceColor(monthly.net_cents)}
                        detail={monthLabel(month)}
                    />
                    <Metric
                        label="Total apostado"
                        value={money(monthly.stake_cents)}
                        detail={monthly.count + ' apuestas'}
                    />
                    <Metric
                        label="Total recuperado"
                        value={money(monthly.recovered_cents)}
                        detail={monthly.settled_count + ' liquidadas'}
                    />
                    <Metric
                        label="Dinero pendiente"
                        value={money(monthly.pending_cents)}
                        detail={monthly.pending_count + ' apuestas pendientes'}
                    />
                </div>
                <div className="flex flex-wrap items-end gap-3 rounded-xl border border-white/5 bg-surface p-3">
                    <label className="flex min-w-24 flex-col gap-1 text-xs text-white/60">
                        Año
                        <Select
                            value={year}
                            options={years.map((value) => ({
                                value,
                                label: String(value),
                            }))}
                            onChange={(value) =>
                                navigate(String(value) + month.slice(4))
                            }
                        />
                    </label>
                    <label className="flex min-w-32 flex-col gap-1 text-xs text-white/60">
                        Mes
                        <Select
                            value={month}
                            options={Array.from({ length: 12 }, (_, i) => {
                                const value =
                                    String(year) +
                                    '-' +
                                    String(i + 1).padStart(2, '0');

                                return {
                                    value,
                                    label: monthLabel(value, true),
                                };
                            })}
                            onChange={(value) => navigate(value)}
                        />
                    </label>
                    <label className="flex min-w-36 flex-1 flex-col gap-1 text-xs text-white/60">
                        Deporte
                        <Select
                            value={filters.sport ?? ''}
                            options={[
                                { value: '', label: 'Todos los deportes' },
                                ...options(sports),
                            ]}
                            onChange={(value) =>
                                navigate(month, {
                                    ...filters,
                                    sport: value || null,
                                })
                            }
                        />
                    </label>
                    <label className="flex min-w-32 flex-1 flex-col gap-1 text-xs text-white/60">
                        Tipo de apuesta
                        <Select
                            value={filters.type ?? ''}
                            options={[
                                { value: '', label: 'Todos los tipos' },
                                ...options(types),
                            ]}
                            onChange={(value) =>
                                navigate(month, {
                                    ...filters,
                                    type: value || null,
                                })
                            }
                        />
                    </label>
                    <Button
                        onClick={() =>
                            navigate(today.slice(0, 7), {
                                sport: null,
                                type: null,
                            })
                        }
                    >
                        Restablecer
                    </Button>
                </div>
                <div className="grid min-w-0 gap-5 2xl:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)]">
                    <Panel
                        title="Calendario"
                        subtitle="Selecciona un día para consultar o registrar apuestas."
                    >
                        <div className="mb-4 flex items-center justify-between gap-3">
                            <Button
                                aria-label="Mes anterior"
                                icon={<ChevronLeft size={16} />}
                                disabled={
                                    month ===
                                    String(years[years.length - 1]) + '-01'
                                }
                                onClick={() => navigate(shiftMonth(month, -1))}
                            />
                            <h3 className="font-semibold capitalize">
                                {monthLabel(month)}
                            </h3>
                            <Button
                                aria-label="Mes siguiente"
                                icon={<ChevronRight size={16} />}
                                disabled={month === String(currentYear) + '-12'}
                                onClick={() => navigate(shiftMonth(month, 1))}
                            />
                        </div>
                        <div className="grid grid-cols-7 gap-1 sm:gap-2">
                            {weekdays.map((day) => (
                                <div
                                    key={day}
                                    className="pb-1 text-center text-xs text-white/50"
                                >
                                    {day}
                                </div>
                            ))}
                            {calendarDays(month).map((date, i) => {
                                if (!date) {
                                    return <div key={'empty-' + i} />;
                                }

                                const summary = days[date];
                                const net = summary?.settled_count
                                    ? summary.net_cents
                                    : null;
                                const active = date === selectedDate;

                                return (
                                    <button
                                        key={date}
                                        type="button"
                                        aria-label={
                                            dayLabel(date) +
                                            (summary
                                                ? ', ' +
                                                  summary.count +
                                                  ' apuestas, neto ' +
                                                  money(net, true)
                                                : ', sin apuestas')
                                        }
                                        aria-pressed={active}
                                        onClick={() => setSelected(date)}
                                        className={
                                            'flex min-h-16 min-w-0 flex-col items-start justify-between gap-0.5 rounded-lg border p-1 text-left transition sm:min-h-20 sm:p-2 ' +
                                            (active
                                                ? 'border-brand-500 bg-brand-500/10'
                                                : 'border-white/5 bg-white/[0.025] hover:bg-white/[0.06]')
                                        }
                                    >
                                        <span
                                            className={
                                                'text-xs font-semibold ' +
                                                (date === today
                                                    ? 'text-brand-400'
                                                    : 'text-white/80')
                                            }
                                        >
                                            {Number(date.slice(-2))}
                                            {date === today && (
                                                <span className="ml-1 inline-block size-1.5 rounded-full bg-brand-400" />
                                            )}
                                        </span>
                                        {summary && (
                                            <div className="w-full min-w-0">
                                                <span
                                                    className={
                                                        'block text-[10px] font-bold break-all tabular-nums sm:text-xs ' +
                                                        balanceColor(net)
                                                    }
                                                >
                                                    {net === null
                                                        ? '—'
                                                        : money(net, true)}
                                                </span>
                                                <span className="block text-[10px] text-white/45">
                                                    {summary.count} ap.
                                                    {summary.pending_count > 0
                                                        ? ' · ' +
                                                          summary.pending_count +
                                                          ' pend.'
                                                        : ''}
                                                </span>
                                            </div>
                                        )}
                                    </button>
                                );
                            })}
                        </div>
                        <div className="mt-4 flex flex-wrap gap-4 text-xs text-white/55">
                            {[
                                ['bg-success-400', 'Ganancia'],
                                ['bg-danger-400', 'Pérdida'],
                                ['bg-muted-400', 'Pendiente / sin balance'],
                            ].map(([color, label]) => (
                                <span
                                    key={label}
                                    className="flex items-center gap-1.5"
                                >
                                    <i
                                        className={
                                            'size-2 rounded-full ' + color
                                        }
                                    />
                                    {label}
                                </span>
                            ))}
                        </div>
                    </Panel>
                    <div className="min-w-0 space-y-5">
                        <Panel
                            title="Apuestas del día"
                            subtitle={dayLabel(selectedDate)}
                        >
                            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <span className="text-xs text-white/50">
                                        Balance liquidado
                                    </span>
                                    <p
                                        className={
                                            'text-xl font-bold ' +
                                            balanceColor(
                                                selectedSummary?.net_cents ??
                                                    null,
                                            )
                                        }
                                    >
                                        {money(
                                            selectedSummary?.net_cents ?? 0,
                                            true,
                                        )}
                                    </p>
                                </div>
                                <Button
                                    icon={<Plus size={15} />}
                                    disabled={!canAdd}
                                    onClick={() => addBet(selectedDate)}
                                >
                                    Agregar apuesta
                                </Button>
                            </div>
                            {!canAdd && (
                                <p className="mb-3 text-xs text-white/50">
                                    Puedes consultar y actualizar los registros
                                    de este año histórico.
                                </p>
                            )}
                            {selectedBets.length ? (
                                <div className="max-h-[36rem] space-y-2 overflow-y-auto">
                                    {selectedBets.map((bet) => (
                                        <article
                                            key={bet.id}
                                            className="rounded-xl border border-white/5 bg-white/[0.025] p-3"
                                        >
                                            <div className="flex items-start justify-between gap-3">
                                                <div className="min-w-0">
                                                    <Tag
                                                        color={
                                                            statusColors[
                                                                bet.status
                                                            ]
                                                        }
                                                    >
                                                        {bet.automatic_result ===
                                                        'push'
                                                            ? 'Reembolso (push)'
                                                            : statuses[
                                                                  bet.status
                                                              ]}
                                                    </Tag>
                                                    {bet.recommendation && (
                                                        <Tag color="success">
                                                            PixelStats ·{' '}
                                                            {
                                                                bet
                                                                    .recommendation
                                                                    .league_name
                                                            }
                                                        </Tag>
                                                    )}
                                                    {bet.automatic_settled_at && (
                                                        <Tag color="processing">
                                                            Liquidación
                                                            automática
                                                        </Tag>
                                                    )}
                                                    {bet.custom_parlay && (
                                                        <Tag color="processing">
                                                            Combinación personal
                                                        </Tag>
                                                    )}
                                                    <p className="mt-2 text-sm font-semibold break-words">
                                                        {bet.description}
                                                    </p>
                                                    {bet.custom_parlay && (
                                                        <details className="mt-2 rounded-lg border border-white/10 p-2 text-xs text-white/65">
                                                            <summary className="cursor-pointer font-medium text-white/75">
                                                                Selecciones y
                                                                resultados (
                                                                {
                                                                    bet
                                                                        .custom_parlay
                                                                        .legs
                                                                        .length
                                                                }
                                                                )
                                                            </summary>
                                                            <div className="mt-2 space-y-2">
                                                                {bet.custom_parlay.legs.map(
                                                                    (
                                                                        leg,
                                                                        index,
                                                                    ) => {
                                                                        const outcome =
                                                                            bet.custom_parlay_results?.legs.find(
                                                                                (
                                                                                    item,
                                                                                ) =>
                                                                                    item.index ===
                                                                                    index,
                                                                            );
                                                                        const result =
                                                                            outcome?.result ??
                                                                            'pending';

                                                                        return (
                                                                            <div
                                                                                key={
                                                                                    index
                                                                                }
                                                                                className="rounded-lg bg-white/[0.035] p-2"
                                                                            >
                                                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                                                    <Link
                                                                                        href={
                                                                                            leg.league ===
                                                                                            'nfl'
                                                                                                ? detalle.url(
                                                                                                      leg.match_id,
                                                                                                  )
                                                                                                : footballShow.url(
                                                                                                      leg.match_id,
                                                                                                  )
                                                                                        }
                                                                                        className="!text-brand-400"
                                                                                    >
                                                                                        {
                                                                                            leg
                                                                                                .match
                                                                                                .home
                                                                                                .name
                                                                                        }{' '}
                                                                                        vs{' '}
                                                                                        {
                                                                                            leg
                                                                                                .match
                                                                                                .away
                                                                                                .name
                                                                                        }
                                                                                    </Link>
                                                                                    <Tag
                                                                                        color={
                                                                                            result ===
                                                                                            'won'
                                                                                                ? 'green'
                                                                                                : result ===
                                                                                                    'lost'
                                                                                                  ? 'red'
                                                                                                  : result ===
                                                                                                      'unresolved'
                                                                                                    ? 'gold'
                                                                                                    : 'default'
                                                                                        }
                                                                                    >
                                                                                        {resultLabel(
                                                                                            result,
                                                                                        )}
                                                                                    </Tag>
                                                                                </div>
                                                                                <p className="mt-1">
                                                                                    {
                                                                                        leg.label
                                                                                    }
                                                                                </p>
                                                                                {outcome?.reason && (
                                                                                    <p className="mt-1 text-warning-300">
                                                                                        {
                                                                                            outcome.reason
                                                                                        }
                                                                                    </p>
                                                                                )}
                                                                            </div>
                                                                        );
                                                                    },
                                                                )}
                                                            </div>
                                                            {bet.custom_parlay
                                                                .evaluation
                                                                .distribution && (
                                                                <p className="mt-2 text-white/45">
                                                                    Probabilidad
                                                                    de acertar
                                                                    todas al
                                                                    registrar{' '}
                                                                    {(
                                                                        bet
                                                                            .custom_parlay
                                                                            .evaluation
                                                                            .distribution
                                                                            .win *
                                                                        100
                                                                    ).toFixed(
                                                                        1,
                                                                    )}
                                                                    %.
                                                                </p>
                                                            )}
                                                        </details>
                                                    )}
                                                    {bet.status === 'pending' &&
                                                        bet
                                                            .custom_parlay_results
                                                            ?.resolution ===
                                                            'mixed_refund' && (
                                                            <p className="mt-2 text-xs text-warning-300">
                                                                Combinación con
                                                                devolución
                                                                parcial. Edita
                                                                la apuesta para
                                                                registrar el
                                                                resultado y
                                                                retorno
                                                                confirmado por
                                                                tu casa.
                                                            </p>
                                                        )}
                                                    {bet.status === 'pending' &&
                                                        bet
                                                            .custom_parlay_results
                                                            ?.resolution ===
                                                            'won' &&
                                                        !bet.odds && (
                                                            <p className="mt-2 text-xs text-warning-300">
                                                                Todas las
                                                                selecciones
                                                                fueron ganadas.
                                                                Introduce la
                                                                cuota real para
                                                                liquidar la
                                                                apuesta.
                                                            </p>
                                                        )}
                                                    {bet.recommendation && (
                                                        <div className="mt-2 flex flex-wrap items-center gap-2 text-xs text-white/50">
                                                            <span>
                                                                Análisis #
                                                                {
                                                                    bet
                                                                        .recommendation
                                                                        .analysis_id
                                                                }
                                                            </span>
                                                            {bet.recommendation
                                                                .match_url && (
                                                                <Link
                                                                    href={
                                                                        bet
                                                                            .recommendation
                                                                            .match_url
                                                                    }
                                                                    className="!text-brand-400 hover:underline"
                                                                >
                                                                    Ver partido
                                                                </Link>
                                                            )}
                                                        </div>
                                                    )}
                                                    {bet.status === 'pending' &&
                                                        !bet.settlement_reason &&
                                                        bet.linked_result ===
                                                            'won' &&
                                                        !bet.odds && (
                                                            <p className="mt-2 text-xs text-warning-300">
                                                                El pick fue
                                                                ganado.
                                                                Introduce la
                                                                cuota real para
                                                                liquidarlo
                                                                automáticamente.
                                                            </p>
                                                        )}
                                                    {bet.status === 'pending' &&
                                                        !bet.settlement_reason &&
                                                        bet.linked_result ===
                                                            'unresolved' && (
                                                            <p className="mt-2 text-xs text-white/55">
                                                                El resultado de
                                                                PixelStats todavía
                                                                requiere
                                                                confirmación.
                                                            </p>
                                                        )}
                                                    {bet.settlement_reason && (
                                                        <p className="mt-2 text-xs text-warning-300">
                                                            {
                                                                bet.settlement_reason
                                                            }
                                                        </p>
                                                    )}
                                                    <p className="mt-1 text-xs text-white/55">
                                                        {sports[bet.sport]} ·{' '}
                                                        {types[bet.type]}
                                                        {bet.odds &&
                                                            ' · Cuota ' +
                                                                bet.odds}
                                                        {bet.placed_bookmaker &&
                                                            ' · ' +
                                                                bet.placed_bookmaker}
                                                    </p>
                                                    <PriceComparisonInfo
                                                        comparison={
                                                            bet.price_comparison
                                                        }
                                                    />
                                                </div>
                                                <span
                                                    className={
                                                        'shrink-0 text-sm font-bold tabular-nums ' +
                                                        balanceColor(
                                                            bet.net_cents,
                                                        )
                                                    }
                                                >
                                                    {money(bet.net_cents, true)}
                                                </span>
                                            </div>
                                            <div className="mt-3 flex flex-wrap items-end justify-between gap-2">
                                                <div className="text-xs text-white/55">
                                                    <p>
                                                        Apostado{' '}
                                                        {money(bet.stake_cents)}{' '}
                                                        · Retorno{' '}
                                                        {money(
                                                            bet.return_cents,
                                                        )}
                                                    </p>
                                                    {bet.settled_date && (
                                                        <p className="mt-1">
                                                            Liquidada el{' '}
                                                            {dayLabel(
                                                                bet.settled_date,
                                                            )}
                                                        </p>
                                                    )}
                                                </div>
                                                <div className="flex gap-1">
                                                    <Button
                                                        size="small"
                                                        aria-label="Editar apuesta"
                                                        icon={
                                                            <Pencil size={14} />
                                                        }
                                                        onClick={() =>
                                                            setEditor({
                                                                date: bet.bet_date,
                                                                bet,
                                                            })
                                                        }
                                                    />
                                                    <Popconfirm
                                                        title="¿Eliminar esta apuesta?"
                                                        description="Se actualizarán tus balances."
                                                        okText="Eliminar"
                                                        cancelText="Cancelar"
                                                        onConfirm={() =>
                                                            router.delete(
                                                                destroy.url(
                                                                    bet.id,
                                                                ),
                                                                {
                                                                    preserveScroll: true,
                                                                },
                                                            )
                                                        }
                                                    >
                                                        <Button
                                                            size="small"
                                                            danger
                                                            aria-label="Eliminar apuesta"
                                                            icon={
                                                                <Trash2
                                                                    size={14}
                                                                />
                                                            }
                                                        />
                                                    </Popconfirm>
                                                </div>
                                            </div>
                                        </article>
                                    ))}
                                </div>
                            ) : (
                                <EmptyState>
                                    No hay apuestas para este día con los
                                    filtros seleccionados.
                                </EmptyState>
                            )}
                        </Panel>
                        <PortfolioBudget
                            key={month + '-' + budget.limit_cents}
                            month={month}
                            budget={budget}
                        />
                    </div>
                </div>
                <PortfolioAnalytics
                    {...props}
                    onMonthChange={(value) => navigate(value)}
                />
            </div>
            {(editor || recommendation) && (
                <BetEditor
                    key={
                        recommendation
                            ? recommendation.league +
                              '-' +
                              recommendation.pick_id +
                              '-' +
                              today
                            : (editor?.bet?.id ?? editor?.date)
                    }
                    {...props}
                    date={
                        recommendation ? today : (editor?.date ?? selectedDate)
                    }
                    bet={recommendation ? undefined : editor?.bet}
                    recommendation={recommendation ?? undefined}
                    onClose={() => {
                        if (recommendation) {
                            navigate(month, filters, true);
                        } else {
                            setEditor(null);
                        }
                    }}
                    onSaved={(date) => {
                        setEditor(null);
                        setSelected(date);

                        if (!recommendation && !date.startsWith(month)) {
                            navigate(date.slice(0, 7));
                        }
                    }}
                />
            )}
        </ConfigProvider>
    );
}
