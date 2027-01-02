import { useForm } from '@inertiajs/react';
import { Button, InputNumber, Progress } from 'antd';
import { Panel } from '@/components/nfl-ui';
import { balanceColor, centsInput, money, percent } from '@/lib/portfolio';
import { budget as budgetRoute } from '@/routes/portfolio';
import type { PortfolioBudget as Budget } from '@/types/portfolio';

export default function PortfolioBudget({
    month,
    budget,
}: {
    month: string;
    budget: Budget;
}) {
    const form = useForm<{ month: string; amount: string | null }>({
        month,
        amount: centsInput(budget.limit_cents),
    });
    const over = (budget.remaining_cents ?? 0) < 0;

    return (
        <Panel
            title="Presupuesto mensual"
            subtitle="Incluye todas las apuestas del mes, incluso al aplicar filtros."
        >
            <div className="mb-3 flex items-end justify-between gap-3">
                <div>
                    <p className="text-xs text-white/50">Total apostado</p>
                    <p className="text-2xl font-bold tabular-nums">
                        {money(budget.spent_cents)}
                    </p>
                </div>
                <div className="text-right text-sm text-white/60">
                    {budget.limit_cents === null
                        ? 'Sin límite'
                        : percent(budget.percent_used) + ' utilizado'}
                </div>
            </div>
            {budget.limit_cents !== null && (
                <>
                    <Progress
                        percent={Math.min(100, budget.percent_used ?? 0)}
                        showInfo={false}
                        strokeColor={over ? 'var(--color-danger-400)' : 'var(--color-success-400)'}
                    />
                    <div className="mb-4 flex justify-between gap-3 text-xs text-white/60">
                        <span>Límite {money(budget.limit_cents)}</span>
                        <span className={balanceColor(budget.remaining_cents)}>
                            {over
                                ? 'Excedido ' +
                                  money(Math.abs(budget.remaining_cents ?? 0))
                                : 'Disponible ' + money(budget.remaining_cents)}
                        </span>
                    </div>
                </>
            )}
            <form
                className="flex flex-wrap items-center gap-2"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.put(budgetRoute.url(), { preserveScroll: true });
                }}
            >
                <InputNumber<string>
                    aria-label="Presupuesto mensual en MXN"
                    stringMode
                    min="0.01"
                    max="99999999.99"
                    precision={2}
                    step="0.01"
                    prefix="$"
                    placeholder="Límite (MXN)"
                    value={form.data.amount || null}
                    onChange={(value) => form.setData('amount', value ?? '')}
                    className="min-w-0 flex-1"
                />
                <Button
                    htmlType="submit"
                    type="primary"
                    loading={form.processing}
                >
                    Guardar
                </Button>
                {budget.limit_cents !== null && (
                    <Button
                        onClick={() => {
                            form.transform(() => ({ month, amount: null }));
                            form.put(budgetRoute.url(), {
                                preserveScroll: true,
                                onFinish: () => form.transform((data) => data),
                            });
                        }}
                        disabled={form.processing}
                    >
                        Quitar
                    </Button>
                )}
            </form>
            {(form.errors.amount || form.errors.month) && (
                <p className="mt-2 text-xs text-danger-400">
                    {form.errors.amount || form.errors.month}
                </p>
            )}
        </Panel>
    );
}
