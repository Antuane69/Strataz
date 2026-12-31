import type { Team } from '@/types/nfl';
import type { RecommendationLeague } from '@/types/portfolio';

export type ParlayMatch = {
    league: RecommendationLeague;
    id: number;
    kickoff_at: string;
    home: Team;
    away: Team;
    updated_at: string | null;
};

export type ParlayReference = {
    league: RecommendationLeague;
    match_id: number;
    selection_id: string;
};

export type ParlayEstimate = {
    version: string;
    win_probability: number;
    push_probability: number;
    loss_probability: number;
    conditional_win_probability: number | null;
    expected_return: number;
    sample_home?: number;
    sample_away?: number;
    sample_player?: number;
    calibrated?: boolean;
    conditional_on_playing?: boolean;
    projection?: number;
};

export type ParlayQuote = {
    selection_id: string;
    market: string;
    selection: string;
    line: number | null;
    player_name?: string;
    player_id?: number;
    team_side?: 'home' | 'away' | null;
    odds: number;
    bookmaker: string;
    observed_at: string;
    stale: boolean;
    estimate: ParlayEstimate | null;
    market_probability: number | null;
    recommended: boolean;
    reasoning: string | null;
};

export type ParlayLeg = ParlayReference &
    ParlayQuote & { match: ParlayMatch; label?: string };
export type ParlayCatalog = {
    match: ParlayMatch;
    quotes: ParlayQuote[];
    analysis: { headline: string | null; generated_at: string } | null;
};
export type ParlayDistribution = {
    win: number;
    loss: number;
    refund: number;
    partial: number;
};
export type ParlayIssue = {
    level: 'error' | 'warning' | 'info';
    message: string;
    league?: RecommendationLeague;
    match_id?: number;
};
export type ParlayGroup = {
    league: RecommendationLeague;
    match_id: number;
    match: string;
    leg_count: number;
    method: string;
    sample: number | null;
    distribution: ParlayDistribution | null;
    dependency?: { independent_reference: number; difference: number };
};
export type ParlayEvaluation = {
    version: string;
    legs: ParlayLeg[];
    groups: ParlayGroup[];
    issues: ParlayIssue[];
    compatible: boolean;
    distribution: ParlayDistribution | null;
    bounds: { min: number; max: number } | null;
    conditional_on_playing: boolean;
    method: string | null;
    combined_odds: number | null;
    implied_probability: number | null;
    fair_odds: number | null;
    conservative_fair_odds: number | null;
    expected_return: number | null;
    return_range: { min: number; max: number } | null;
    value: 'positive' | 'negative' | 'neutral' | 'undetermined';
    evaluated_at: string;
};
export type CustomParlaySnapshot = {
    fingerprint: string;
    legs: ParlayLeg[];
    evaluation: Omit<ParlayEvaluation, 'legs'>;
};
export type CustomParlayResults = {
    legs: {
        index: number;
        result: string;
        confirmed_at: string | null;
        reason: string | null;
    }[];
    complete: boolean;
    resolution: 'pending' | 'won' | 'lost' | 'void' | 'mixed_refund';
};
