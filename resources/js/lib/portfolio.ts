const currency = new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
    currencyDisplay: 'narrowSymbol',
});

export function money(cents: number | null, signed = false): string {
    if (cents === null) {
        return '—';
    }

    return (signed && cents > 0 ? '+' : '') + currency.format(cents / 100);
}

export function centsInput(cents: number | null): string {
    if (cents === null) {
        return '';
    }

    return (cents / 100).toFixed(2);
}

export function percent(value: number | null): string {
    return value === null
        ? '—'
        : new Intl.NumberFormat('es-MX', { maximumFractionDigits: 2 }).format(
              value,
          ) + '%';
}

export function balanceColor(cents: number | null): string {
    return cents === null || cents === 0
        ? 'text-white/65'
        : cents > 0
          ? 'text-success-400'
          : 'text-danger-400';
}

export function monthLabel(month: string, short = false): string {
    return new Intl.DateTimeFormat('es-MX', {
        month: short ? 'short' : 'long',
        ...(short ? {} : { year: 'numeric' }),
        timeZone: 'UTC',
    }).format(new Date(month + '-01T12:00:00Z'));
}

export function dayLabel(date: string): string {
    return new Intl.DateTimeFormat('es-MX', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        timeZone: 'UTC',
    }).format(new Date(date + 'T12:00:00Z'));
}

export function shiftMonth(month: string, offset: number): string {
    const [year, number] = month.split('-').map(Number);
    const date = new Date(Date.UTC(year, number - 1 + offset, 1));

    return date.toISOString().slice(0, 7);
}

export function previousCalendarDay(date: string): string {
    const previousDate = new Date(date + 'T00:00:00Z');
    previousDate.setUTCDate(previousDate.getUTCDate() - 1);

    return previousDate.toISOString().slice(0, 10);
}

export function calendarDays(month: string): (string | null)[] {
    const [year, number] = month.split('-').map(Number);
    const first = new Date(Date.UTC(year, number - 1, 1));
    const offset = (first.getUTCDay() + 6) % 7;
    const count = new Date(Date.UTC(year, number, 0)).getUTCDate();
    const days: (string | null)[] = Array(offset).fill(null);

    for (let day = 1; day <= count; day++) {
        days.push(month + '-' + String(day).padStart(2, '0'));
    }

    while (days.length % 7 !== 0) {
        days.push(null);
    }

    return days;
}

export function options(labels: Record<string, string>) {
    return Object.entries(labels).map(([value, label]) => ({ value, label }));
}
