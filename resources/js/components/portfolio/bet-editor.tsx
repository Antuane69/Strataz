import { useForm } from '@inertiajs/react';
import { Input, InputNumber, Modal, Select } from 'antd';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { centsInput, options } from '@/lib/portfolio';
import { store, update } from '@/routes/portfolio';
import type {
    BetStatus,
    BetType,
    PersonalBet,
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
                <span className="block text-xs text-red-400">{error}</span>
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
    onClose,
    onSaved,
}: Pick<
    PortfolioProps,
    'today' | 'currentYear' | 'sports' | 'types' | 'statuses' | 'filters'
> & {
    bet?: PersonalBet;
    date: string;
    onClose: () => void;
    onSaved: (date: string) => void;
}) {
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
        sport: bet?.sport ?? filters.sport ?? 'american_football',
        type: bet?.type ?? (filters.type as BetType | null) ?? 'individual',
        description: bet?.description ?? '',
        stake: centsInput(bet?.stake_cents ?? null),
        odds: bet?.odds ?? '',
        status: bet?.status ?? ('pending' as BetStatus),
        return_amount: centsInput(bet?.return_cents ?? null),
        settled_date: bet?.settled_date ?? '',
    });
    const { data, errors, setData } = form;
    const pending = data.status === 'pending';
    const automatic = data.status === 'lost' || data.status === 'void';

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
            onSuccess: () => onSaved(data.bet_date),
        };

        if (bet) {
            form.patch(update.url(bet.id), visit);
        } else {
            form.post(store.url(), visit);
        }
    }

    return (
        <Modal
            open
            title={bet ? 'Editar apuesta' : 'Registrar apuesta'}
            onCancel={onClose}
            onOk={save}
            okText="Guardar apuesta"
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
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Fecha de apuesta" error={errors.bet_date}>
                        <Input
                            type="date"
                            value={data.bet_date}
                            min={
                                (bet?.bet_date.slice(0, 4) ?? currentYear) +
                                '-01-01'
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
                            options={options(sports)}
                            onChange={(value) => setData('sport', value)}
                        />
                    </Field>
                    <Field label="Tipo de apuesta" error={errors.type}>
                        <Select
                            className="w-full"
                            value={data.type}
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
                    <Field label="Cuota decimal (opcional)" error={errors.odds}>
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
                        ? 'El importe quedará comprometido hasta que liquides la apuesta.'
                        : 'El retorno incluye el dinero recuperado de la apuesta inicial. El balance neto se calcula automáticamente.'}
                </p>
            </form>
        </Modal>
    );
}
