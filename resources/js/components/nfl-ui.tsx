import type { ReactNode } from 'react';
import type { Team } from '@/types/nfl';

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
                'rounded-2xl border border-white/5 bg-[#111820] p-5 shadow-xl shadow-black/20 ' +
                className
            }
        >
            <div className="mb-4 flex items-start gap-3">
                <span className="mt-0.5 h-5 w-1 shrink-0 rounded-full bg-green-500" />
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
}: {
    team: Team;
    size?: string;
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
            🏈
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
