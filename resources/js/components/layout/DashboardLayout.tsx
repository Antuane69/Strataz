import { ConfigProvider } from 'antd';
import type { ReactNode } from 'react';
import { pixelStatsTheme } from '@/lib/theme';
import DashboardFooter from './DashboardFooter';
import DashboardHeader from './DashboardHeader';
import DashboardSidebar from './DashboardSiderbar';

export default function DashboardLayout({
    children,
    sportsCount,
}: {
    children: ReactNode;
    sportsCount?: { nfl: number; football: number };
}) {
    return (
        <ConfigProvider theme={pixelStatsTheme(true)}>
            <main className="pixelstats-dark pixelstats-shell flex min-h-screen flex-col text-white">
                <div className="flex min-h-0 flex-1">
                    <DashboardSidebar sportsCount={sportsCount} />

                    <section className="min-w-0 flex-1">
                        <DashboardHeader />

                        {children}
                        {/* <div className="grid grid-cols-1 gap-5 px-5 pb-8 pt-5 xl:grid-cols-[1fr_360px]">
            <section className="space-y-5">
              <FeaturedMatches matches={dashboardData.featuredMatches} />

              <LiveNow matches={dashboardData.liveMatches} />

              <HighlightedStats stats={dashboardData.highlightStats} />
            </section>

            <aside className="space-y-5">
              <PickOfDay data={dashboardData.pickOfDay} />

              <Trends trends={dashboardData.trends} />

              <CommunityPicks picks={dashboardData.communityPicks} />
            </aside>
          </div> */}
                    </section>
                </div>

                <DashboardFooter />
            </main>
        </ConfigProvider>
    );
}
