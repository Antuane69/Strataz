import type { ReactNode } from 'react';
import type { MatchPickOutcome, Team } from '@/types/nfl';

export function Panel({
    title,
    subtitle,
    children,
    className = '',
}: {
    title: string;
    subtitle?: string;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section
            className={
                'rounded-2xl border border-white/5 bg-surface p-5 shadow-xl shadow-black/20 ' +
                className
            }
        >
            <div className="mb-4 flex items-start gap-3">
                <span className="mt-0.5 h-5 w-1 shrink-0 rounded-full bg-brand-500" />
                <div>
                    <h2 className="text-base font-bold tracking-wide uppercase">
                        {title}
                    </h2>
                    {subtitle && (
                        <p className="mt-1 text-xs text-white/50">{subtitle}</p>
                    )}
                </div>
            </div>
            {children}
        </section>
    );
}

export function TeamLogo({
    team,
    size = 'h-16 w-16',
    sport = 'nfl',
}: {
    team: Team;
    size?: string;
    sport?: 'nfl' | 'football';
}) {
    return team.logo ? (
        <img
            src={team.logo}
            alt={team.name}
            className={size + ' shrink-0 rounded-xl object-contain'}
            loading="lazy"
        />
    ) : (
        <span
            className={
                size +
                ' grid shrink-0 place-items-center rounded-xl bg-white/5 text-2xl'
            }
            aria-label={team.name}
        >
            {sport === 'football' ? '⚽' : '🏈'}
        </span>
    );
}

export function EmptyState({ children }: { children: ReactNode }) {
    return (
        <p className="rounded-xl border border-white/5 bg-white/[0.02] px-4 py-5 text-center text-sm text-white/45">
            {children}
        </p>
    );
}

const pickOutcomeStyles = {
    all_won: {
        label: 'Todos acertados',
        color: 'border-success-500/30 bg-success-500/10 text-success-400',
        dot: 'bg-success-400',
    },
    partial: {
        label: 'Parcial acertado',
        color: 'border-warning-400/30 bg-warning-400/10 text-warning-300',
        dot: 'bg-warning-300',
    },
    all_lost: {
        label: 'Sin aciertos',
        color: 'border-danger-500/30 bg-danger-500/10 text-danger-400',
        dot: 'bg-danger-400',
    },
};

export function PickOutcomeTag({
    outcome,
    corner = false,
}: {
    outcome: MatchPickOutcome;
    corner?: boolean;
}) {
    const { label, color, dot } = pickOutcomeStyles[outcome.status];

    return (
        <span
            className={
                'inline-flex items-center gap-1.5 border text-xs font-semibold ' +
                (corner
                    ? 'rounded-tr-2xl rounded-bl-xl border-t-0 border-r-0 px-3 py-2'
                    : 'rounded-md px-2.5 py-1') +
                ' ' +
                color
            }
            title={
                outcome.won +
                ' ganados · ' +
                outcome.lost +
                ' perdidos · ' +
                outcome.push +
                ' push · ' +
                outcome.void +
                ' anulados'
            }
        >
            <span
                className={'size-1.5 rounded-full ' + dot}
                aria-hidden="true"
            />
            {label} · {outcome.won}/{outcome.total}
        </span>
    );
}
