import type { Performance } from '@/types/nfl';

export type PerformanceLeague = 'nfl' | 'football';
export type PerformanceOrigin = 'pregame' | 'retrospective';
export type PerformanceType = 'individual' | 'parlay';
export type PerformancePeriod = 'day' | 'week' | 'month';

export type PerformanceFilters = {
    league: PerformanceLeague | 'all';
    origin: PerformanceOrigin | 'all';
    type: PerformanceType | 'all';
    market: string | null;
    from: string | null;
    to: string | null;
    period: PerformancePeriod;
};

export type PerformanceStats = Performance & { evaluated: number };
export type PerformanceBreakdown = PerformanceStats & { key: string };

export type PerformanceTrend = {
    period: string;
    evaluated: number;
    quoted: number;
    accuracy: number | null;
    profit: number | null;
    cumulative_profit: number | null;
    cumulative_accuracy: number | null;
};

export type CalibrationBin = {
    from: number;
    to: number;
    count: number;
    expected: number;
    observed: number;
};

export type ModelCalibration = {
    version: string;
    published: number;
    sample: number;
    brier: number | null;
    bins: CalibrationBin[];
    evolution: {
        period: string;
        count: number;
        cumulative_count: number;
        brier: number | null;
    }[];
};

export type PerformanceRecord = {
    id: number;
    match_id: number;
    league: PerformanceLeague;
    home: { name: string };
    away: { name: string };
    kickoff_at: string;
    generated_at: string;
    settled_at: string | null;
    type: PerformanceType;
    market: string;
    result: string;
    origin: PerformanceOrigin;
    odds: number | null;
    bookmaker: string | null;
    profit: number | null;
    legs: {
        market?: string;
        selection?: string;
        line?: number | null;
        player_name?: string;
        team_side?: 'home' | 'away' | null;
    }[];
    probability: number | null;
    model_version: string | null;
};

export type PerformanceReport = {
    league: PerformanceLeague;
    market_options: string[];
    stats: PerformanceStats;
    by_market: PerformanceBreakdown[];
    by_type: PerformanceBreakdown[];
    by_origin: PerformanceBreakdown[];
    trend: PerformanceTrend[];
    models: ModelCalibration[];
    records: {
        data: PerformanceRecord[];
        total: number;
        page: number;
        last_page: number;
        per_page: number;
    };
};

export type StatisticsProps = {
    filters: PerformanceFilters;
    reports: PerformanceReport[];
    timezone: string;
    minimumCalibrationSample: number;
    rangeError: string | null;
};
