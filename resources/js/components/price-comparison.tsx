import { dateTime } from '@/lib/nfl';
import type { PriceComparison } from '@/types/odds-history';

export function signedPercent(value: number): string {
    return (value > 0 ? '+' : '') + value.toFixed(2) + '%';
}

export function PriceComparisonInfo({
    comparison,
}: {
    comparison?: PriceComparison | null;
}) {
    if (!comparison) {
        return null;
    }

    if (comparison.status === 'available' && comparison.clv != null) {
        const origin =
            comparison.closing_origin === 'observed'
                ? 'Captura prepartido'
                : comparison.closing_origin === 'recovered'
                  ? 'Historial del proveedor'
                  : 'Archivo guardado';

        return (
            <div className="mt-2 rounded-lg border border-white/10 bg-white/[0.03] p-2 text-xs">
                <p
                    className={
                        comparison.clv > 0
                            ? 'font-semibold text-success-400'
                            : comparison.clv < 0
                              ? 'font-semibold text-danger-300'
                              : 'font-semibold text-white/70'
                    }
                >
                    CLV {signedPercent(comparison.clv)}
                </p>
                <p className="mt-1 text-white/65">
                    {comparison.reference_odds?.toFixed(2)} →{' '}
                    {comparison.closing_odds?.toFixed(2)} ·{' '}
                    {comparison.reference_bookmaker}
                </p>
                <p className="mt-1 text-white/45">
                    {origin}
                    {comparison.closing_observed_at
                        ? ' · ' + dateTime(comparison.closing_observed_at)
                        : ''}
                </p>
                {comparison.bookmaker_basis === 'recommendation' && (
                    <p className="mt-1 text-white/45">
                        Casa de referencia de la recomendación.
                    </p>
                )}
                {comparison.bookmaker_basis === 'catalog' && (
                    <p className="mt-1 text-white/45">
                        Casa de referencia de la selección guardada.
                    </p>
                )}
            </div>
        );
    }

    if (
        comparison.status === 'pending' &&
        comparison.latest_odds != null &&
        comparison.movement != null
    ) {
        return (
            <div className="mt-2 rounded-lg border border-white/10 bg-white/[0.03] p-2 text-xs text-white/65">
                <p>
                    Última cuota {comparison.latest_odds.toFixed(2)} ·{' '}
                    {comparison.reference_bookmaker}
                </p>
                <p className="mt-1">
                    Variación {signedPercent(comparison.movement)} · CLV
                    pendiente de cierre
                </p>
                {Math.abs(comparison.movement) >= 5 && (
                    <p className="mt-1 font-medium text-warning-300">
                        Movimiento de cuota de al menos 5%.
                    </p>
                )}
                {comparison.latest_observed_at && (
                    <p className="mt-1 text-white/45">
                        {dateTime(comparison.latest_observed_at)}
                    </p>
                )}
            </div>
        );
    }

    return (
        <p className="mt-2 text-xs text-white/45">
            {comparison.reason ?? 'CLV pendiente de una referencia comparable.'}
        </p>
    );
}
