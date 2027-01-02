import { Head } from '@inertiajs/react';
import DashboardLayout from '@/components/layout/DashboardLayout';
import SportsSummary from '@/components/sports-summary';
import type { SportsSummaryProps } from '@/components/sports-summary';
import { home } from '@/routes';

type WelcomeProps = SportsSummaryProps & {
    footballSummary: SportsSummaryProps;
    selectedSport: 'both' | 'nfl';
};

export default function Welcome({
    footballSummary,
    selectedSport,
    ...nflSummary
}: WelcomeProps) {
    if (selectedSport === 'nfl') {
        return (
            <SportsSummary
                {...nflSummary}
                sport="nfl"
                summaryUrl={home.url({ query: { sport: 'nfl' } })}
            />
        );
    }

    return (
        <>
            <Head title="Resumen" />
            <DashboardLayout
                sportsCount={{
                    nfl: nflSummary.matches.length,
                    football: footballSummary.matches.length,
                }}
            >
                <div className="space-y-5">
                    <header className="px-5 pt-5">
                        <p className="text-xs font-semibold tracking-[0.18em] text-brand-400 uppercase">
                            NFL · Premier League
                        </p>
                        <h1 className="mt-1 text-2xl font-bold">Resumen</h1>
                        <p className="mt-1 text-sm text-white/55">
                            Partidos y análisis de ambos deportes.
                        </p>
                    </header>
                    <SportsSummary {...nflSummary} sport="nfl" embedded />
                    <SportsSummary
                        {...footballSummary}
                        sport="football"
                        embedded
                        syncTimezone={false}
                    />
                </div>
            </DashboardLayout>
        </>
    );
}
