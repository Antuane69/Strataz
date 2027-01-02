import type { Page } from '@inertiajs/core';
import { useForm } from '@inertiajs/react';
import { Input, InputNumber, Modal, Select } from 'antd';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { centsInput, options, previousCalendarDay } from '@/lib/portfolio';
import { store, update } from '@/routes/portfolio';
import { store as storeRecommendation } from '@/routes/portfolio/recommendation';
import type {
    BetStatus,
    BetType,
    PersonalBet,
    PortfolioRecommendation,
    PortfolioProps,
} from '@/types/portfolio';

function Field({
    label,
    error,
    children,
}: {
    label: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <label className="block min-w-0 space-y-1.5">
            <span className="block text-sm font-medium text-white/80">
                {label}
            </span>
            {children}
            {error && (
                <span className="block text-xs text-danger-400">{error}</span>
            )}
        </label>
    );
}

export default function BetEditor({
    bet,
    date,
    today,
    currentYear,
    sports,
    types,
    statuses,
    filters,
    recommendation,
    onClose,
    onSaved,
}: Pick<
    PortfolioProps,
    'today' | 'currentYear' | 'sports' | 'types' | 'statuses' | 'filters'
> & {
    bet?: PersonalBet;
    recommendation?: PortfolioRecommendation;
    date: string;
    onClose: () => void;
    onSaved: (date: string) => void;
}) {
    const linked = recommendation ?? bet?.recommendation ?? null;
    const custom = bet?.custom_parlay ?? null;
    const [clientId] = useState(() => {
        if (bet) {
            return '';
        }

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
    });
    const form = useForm({
        client_id: clientId,
        bet_date: bet?.bet_date ?? date,
        sport:
            bet?.sport ??
            recommendation?.sport ??
            filters.sport ??
            'american_football',
        type:
            bet?.type ??
            recommendation?.type ??
            (filters.type as BetType | null) ??
            'individual',
        description: bet?.description ?? recommendation?.description ?? '',
        stake: centsInput(bet?.stake_cents ?? null),
        odds: bet?.odds ?? recommendation?.recommended_odds ?? '',
        placed_bookmaker: bet?.placed_bookmaker ?? '',
        status: bet?.status ?? ('pending' as BetStatus),
        return_amount: centsInput(bet?.return_cents ?? null),
        settled_date: bet?.settled_date ?? '',
    });
    const { data, errors, setData } = form;
    const pending = data.status === 'pending';
    const automatic = data.status === 'lost' || data.status === 'void';
    const previousDate = previousCalendarDay(today);
    const firstCurrentYearDate = currentYear + '-01-01';
    const earliestNewBetDate =
        previousDate < firstCurrentYearDate
            ? previousDate
            : firstCurrentYearDate;

    function changeStatus(status: BetStatus) {
        setData({
            ...data,
            status,
            return_amount:
                status === 'lost' ? '0' : status === 'void' ? data.stake : '',
            settled_date:
                status === 'pending' ? '' : data.settled_date || today,
        });
    }

    function save() {
        const visit = {
            preserveScroll: true,
            onSuccess: (page: Page) =>
                onSaved(
                    recommendation &&
                        typeof page.props.selectedDate === 'string'
                        ? page.props.selectedDate
                        : data.bet_date,
                ),
        };

        if (recommendation) {
            form.post(
                storeRecommendation.url({
                    league: recommendation.league,
                    pick: recommendation.pick_id,
                }),
                visit,
            );
        } else if (bet) {
            form.patch(update.url(bet.id), visit);
        } else {
            form.post(store.url(), visit);
        }
    }

    return (
        <Modal
            open
            title={
                recommendation
                    ? 'Agregar al portafolio'
                    : bet
                      ? 'Editar apuesta'
                      : 'Registrar apuesta'
            }
            onCancel={onClose}
            onOk={save}
            okText={recommendation ? 'Confirmar apuesta' : 'Guardar apuesta'}
            cancelText="Cancelar"
            confirmLoading={form.processing}
            width={620}
        >
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    save();
                }}
                className="space-y-4 pt-3"
            >
                {linked && (
                    <div className="rounded-xl border border-brand-500/20 bg-brand-500/5 p-3">
                        <p className="mb-1 text-xs font-semibold text-brand-400">
                            Recomendación de PixelStats · {linked.league_name}
                        </p>
                        <p className="font-semibold text-white">
                            {linked.match}
                        </p>
                        <ul className="mt-2 space-y-1 text-sm text-white/70">
                            {linked.selections.map((selection, i) => (
                                <li key={i}>{selection.label}</li>
                            ))}
                        </ul>
                        {linked.mode === 'retrospective' && (
                            <p className="mt-2 text-xs text-warning-300">
                                Selección retrospectiva.
                            </p>
                        )}
                        <p className="mt-2 text-xs text-white/55">
                            {linked.recommended_odds
                                ? 'Cuota recomendada ' +
                                  linked.recommended_odds +
                                  '. Introduce la cuota que realmente apostaste.'
                                : 'Introduce la cuota combinada real de tu casa de apuestas, si la conoces.'}
                        </p>
                    </div>
                )}
                {custom && (
                    <div className="rounded-xl border border-brand-500/20 bg-brand-500/5 p-3">
                        <p className="mb-2 text-xs font-semibold text-brand-400">
                            Combinación personal guardada
                        </p>
                        <ul className="space-y-1 text-xs text-white/70">
                            {custom.legs.map((leg, index) => (
                                <li key={index}>
                                    {leg.match.home.name} vs{' '}
                                    {leg.match.away.name} · {leg.label}
                                </li>
                            ))}
                        </ul>
                        {bet?.custom_parlay_results?.resolution ===
                            'mixed_refund' && (
                            <p className="mt-2 text-xs text-warning-300">
                                Registra el estado y el retorno real aplicados
                                por tu casa.
                            </p>
                        )}
                    </div>
                )}
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Fecha de apuesta" error={errors.bet_date}>
                        <Input
                            type="date"
                            value={data.bet_date}
                            min={
                                bet?.bet_date.slice(0, 4)
                                    ? bet.bet_date.slice(0, 4) + '-01-01'
                                    : earliestNewBetDate
                            }
                            max={currentYear + '-12-31'}
                            onChange={(event) =>
                                setData('bet_date', event.target.value)
                            }
                        />
                    </Field>
                    <Field label="Deporte" error={errors.sport}>
                        <Select
                            className="w-full"
                            value={data.sport}
                            disabled={linked !== null || custom !== null}
                            options={options(sports)}
                            onChange={(value) => setData('sport', value)}
                        />
                    </Field>
                    <Field label="Tipo de apuesta" error={errors.type}>
                        <Select
                            className="w-full"
                            value={data.type}
                            disabled={linked !== null || custom !== null}
                            options={options(types)}
                            onChange={(value: BetType) =>
                                setData('type', value)
                            }
                        />
                    </Field>
                    <Field label="Estado" error={errors.status}>
                        <Select
                            className="w-full"
                            value={data.status}
                            disabled={recommendation !== undefined}
                            options={options(statuses)}
                            onChange={changeStatus}
                        />
                    </Field>
                </div>
                <Field label="Descripción" error={errors.description}>
                    <Input.TextArea
                        rows={3}
                        maxLength={1000}
                        value={data.description}
                        readOnly={recommendation !== undefined}
                        placeholder="Partido, mercado o selección"
                        onChange={(event) =>
                            setData('description', event.target.value)
                        }
                    />
                </Field>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Cantidad apostada (MXN)" error={errors.stake}>
                        <InputNumber<string>
                            className="!w-full"
                            stringMode
                            min="0.01"
                            max="99999999.99"
                            step="0.01"
                            precision={2}
                            prefix="$"
                            value={data.stake || null}
                            onChange={(value) =>
                                setData({
                                    ...data,
                                    stake: value ?? '',
                                    return_amount:
                                        data.status === 'void'
                                            ? (value ?? '')
                                            : data.return_amount,
                                })
                            }
                        />
                    </Field>
                    <Field
                        label={
                            linked
                                ? 'Cuota decimal real (opcional)'
                                : 'Cuota decimal (opcional)'
                        }
                        error={errors.odds}
                    >
                        <InputNumber<string>
                            className="!w-full"
                            stringMode
                            min="1.01"
                            max="999999.99"
                            step="0.01"
                            precision={2}
                            value={data.odds || null}
                            onChange={(value) => setData('odds', value ?? '')}
                        />
                    </Field>
                    <Field
                        label="Casa donde apostaste (opcional)"
                        error={errors.placed_bookmaker}
                    >
                        <Input
                            value={data.placed_bookmaker}
                            maxLength={128}
                            placeholder="Nombre de la casa de apuestas"
                            onChange={(event) =>
                                setData('placed_bookmaker', event.target.value)
                            }
                        />
                    </Field>
                    {!pending && (
                        <>
                            <Field
                                label="Retorno total cobrado (MXN)"
                                error={errors.return_amount}
                            >
                                <InputNumber<string>
                                    className="!w-full"
                                    stringMode
                                    min="0"
                                    max="99999999.99"
                                    step="0.01"
                                    precision={2}
                                    prefix="$"
                                    value={data.return_amount || null}
                                    disabled={automatic}
                                    onChange={(value) =>
                                        setData('return_amount', value ?? '')
                                    }
                                />
                            </Field>
                            <Field
                                label="Fecha de liquidación"
                                error={errors.settled_date}
                            >
                                <Input
                                    type="date"
                                    value={data.settled_date}
                                    min={data.bet_date}
                                    max={today}
                                    onChange={(event) =>
                                        setData(
                                            'settled_date',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                        </>
                    )}
                </div>
                <p className="text-xs leading-relaxed text-white/50">
                    {pending
                        ? linked
                            ? 'El importe quedará comprometido hasta que PixelStats confirme el resultado y pueda liquidar tu apuesta automáticamente.'
                            : 'El importe quedará comprometido hasta que liquides la apuesta.'
                        : 'El retorno incluye el dinero recuperado de la apuesta inicial. El balance neto se calcula automáticamente.'}
                </p>
                {errors.client_id && (
                    <p className="text-sm text-danger-400">{errors.client_id}</p>
                )}
            </form>
        </Modal>
    );
}
