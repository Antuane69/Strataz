import type { Stat } from '@/types/nfl';

export type ReviewMode = 'pregame' | 'retrospective' | 'rescheduled' | 'none';

export type ReviewLeg = {
    market: string;
    selection: string;
    line?: number | null;
    team_side?: 'home' | 'away' | null;
    player_name?: string;
    result: string;
    observed: number | string | null;
    observed_label: string;
    reference_value: number | null;
    line_difference: number | null;
    odds?: number | null;
    probability: number | null;
    model_version: string | null;
    expected_return: number | null;
    projection: number | null;
};

export type ReviewPick = {
    pick_id: number;
    type: 'individual' | 'parlay';
    market: string;
    result: string;
    reasoning: string;
    risk: string | null;
    odds: number | null;
    bookmaker: string | null;
    legs: ReviewLeg[];
    settled_at: string | null;
    eligible_for_learning: boolean;
    eligible_for_calibration: boolean;
    brier: number | null;
};

export type ReviewMetric = {
    side: 'home' | 'away' | 'match';
    label: string;
    expected: number;
    actual: number;
    difference: number;
    source: 'model' | 'recent';
    sample: number | null;
};

export type PostMatchReview = {
    version: number;
    mode: ReviewMode;
    confirmed_at: string;
    reviewed_at: string | null;
    score: {
        home: number;
        away: number;
        total: number;
        winner: 'home' | 'away' | 'draw';
    };
    forecast: {
        analysis_id: number;
        generated_at: string;
        mode: ReviewMode;
        headline: string | null;
        summary: string | null;
        factors: string[];
        model_version: string | null;
        sample_home: number | null;
        sample_away: number | null;
    } | null;
    counts: {
        won: number;
        lost: number;
        push: number;
        void: number;
        unresolved: number;
    };
    picks: ReviewPick[];
    statistics: Stat[];
    observations: {
        label: string;
        home: number;
        away: number;
        leader: 'home' | 'away';
        lower_is_better: boolean;
        relation: 'aligned' | 'contrast' | 'draw';
    }[];
    metrics: ReviewMetric[];
    learning: {
        eligible: boolean;
        individual_results: number;
        calibration_count: number;
        mean_brier: number | null;
    };
};
