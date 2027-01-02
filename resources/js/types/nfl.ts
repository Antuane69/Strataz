import type { PriceComparison } from '@/types/odds-history';

export type Team = { id: number; name: string; logo: string | null };

export type MarketEstimate = {
    version: string;
    sample_home: number;
    sample_away: number;
    win_probability: number;
    push_probability: number;
    conditional_win_probability: number | null;
    expected_return: number;
    calibrated?: boolean;
    sample_player?: number;
    projection?: number;
    conditional_on_playing?: boolean;
};

export type NflPointModel = {
    version: string;
    as_of: string;
    latest_result_at: string;
    sample_home: number;
    sample_away: number;
    sample_league: number;
    training_games: number;
    home: NflTeamProjection;
    away: NflTeamProjection;
    home_efficiency: number;
    away_efficiency: number;
    home_defensive_efficiency: number;
    away_defensive_efficiency: number;
    home_rest: number;
    away_rest: number;
    weather_applied: boolean;
    advanced_weight?: number;
    probabilities: { home: NflOutcomeProbability; away: NflOutcomeProbability };
    player_projections: Record<
        string,
        {
            player_name: string;
            team: string;
            sample_player: number;
            means: Record<string, number>;
            injury_status: string | null;
            available: boolean;
        }
    >;
};

type NflTeamProjection = {
    points: number;
    passing_yards: number;
    rushing_yards: number;
    touchdowns: number;
};

type NflOutcomeProbability = Pick<
    MarketEstimate,
    'win_probability' | 'push_probability' | 'conditional_win_probability'
>;

export type FootballGoalModel = {
    version: string;
    as_of: string;
    latest_result_at: string;
    sample_league: number;
    sample_home: number;
    sample_away: number;
    effective_home: number;
    effective_away: number;
    prior_games: number;
    expected_home_goals: number;
    expected_away_goals: number;
    probabilities: {
        result_1x2: { home: number; draw: number; away: number };
        goals_total: Record<string, { over: number; under: number }>;
        both_score: { yes: number; no: number };
    };
};

export type Quote = {
    id: string;
    market: string;
    selection: string;
    line: number | null;
    odds: number;
    bookmaker: string;
    observed_at: string;
    team_side?: 'home' | 'away' | null;
    player_name?: string;
    player_id?: number;
    recommended?: boolean;
    archived?: boolean;
    estimate?: MarketEstimate | null;
    comparison_estimate?: MarketEstimate | null;
    market_estimate?: {
        probability: number;
        expected_return: number;
        bookmakers: number;
    };
    ranking?: {
        method: 'statistical' | 'market' | 'implied';
        probability: number;
        expected_return: number | null;
    };
};

export type PlayerQuote = Quote;

export type NflWeather = {
    roof:
        | 'outdoor'
        | 'fixed'
        | 'retractable'
        | 'covered_open_sides'
        | 'unknown';
    forecast: {
        time: string;
        observed_at: string;
        temperature_c: number | null;
        wind_kmh: number | null;
        wind_gust_kmh: number | null;
        wind_direction: number | null;
        precipitation_probability: number | null;
        weather_code: number | null;
    } | null;
};

export type ScoringEvent = {
    type: 'TD' | 'FG' | 'SAF' | 'XP' | '2PT';
    points: number;
    player: string | null;
    quarter: string | null;
    minute: string | null;
    comment: string;
    score: { home: number | null; away: number | null };
};

export type MatchPickOutcome = {
    status: 'all_won' | 'partial' | 'all_lost';
    total: number;
    won: number;
    lost: number;
    push: number;
    void: number;
};

export type SportsGame = {
    id: number;
    external_id: number;
    home: Team;
    away: Team;
    kickoff_at: string;
    season: number;
    stage: string | null;
    week: string | null;
    status: string;
    status_label: string | null;
    venue: string | null;
    city: string | null;
    scores: {
        home: { total: number | null };
        away: { total: number | null };
    } | null;
    updated_at: string;
    moneyline: Quote[];
    analysisAvailable: boolean;
    pregame: boolean;
    autoRefresh: boolean;
    archived: boolean;
    finalSyncStatus: string | null;
    pickOutcome: MatchPickOutcome | null;
};

export type NflGame = SportsGame;

export type HistoricalGame = {
    id: number;
    season: number;
    kickoff_at: string;
    home_id: number;
    away_id: number;
    home: string;
    away: string;
    home_score: number;
    away_score: number;
    stage: string | null;
};

export type Form = {
    sample: number;
    results: string[];
    points_for: number | null;
    points_against: number | null;
};
export type Injury = {
    name: string;
    status: string | null;
    description: string | null;
    date: string | null;
};
export type Standing = {
    position: number | null;
    group: string | null;
    won: number | null;
    lost: number | null;
    ties: number | null;
};
export type Stat = {
    label: string;
    home: string | number | null;
    away: string | number | null;
};
export type Sides<T> = { home?: T; away?: T };

export type GameDetail = {
    point_model?: NflPointModel;
    weather?: NflWeather;
    scoring?: Sides<ScoringEvent[]>;
    game_stats?: Stat[];
    odds?: { markets: Quote[]; player: PlayerQuote[] };
    h2h?: HistoricalGame[];
    recent?: Sides<HistoricalGame[]>;
    form?: Sides<Form>;
    injuries?: Sides<Injury[]>;
    standings?: Sides<Standing | null>;
    updates?: Record<string, string>;
};

export type Source = {
    id: string;
    title: string;
    url: string;
    consulted_at: string;
};
export type ResearchContext = {
    title: string;
    text: string;
    source_refs: string[];
};
export type ResearchComparison = {
    label: string;
    home: string;
    away: string;
    period: string;
    source_refs: string[];
};
export type ResearchGame = {
    team: 'home' | 'away';
    date: string;
    opponent: string;
    points_for: number;
    points_against: number;
    source_refs: string[];
};

export type GamePick = {
    price_comparison?: PriceComparison | null;
    recommendation_review?: RecommendationMarketReview | null;
    settlement_reason?: string | null;
    id: number;
    type: 'individual' | 'parlay';
    market: string;
    selection: string;
    line: number | null;
    odds: number | null;
    approximate_odds: number | null;
    bookmaker: string | null;
    legs: Quote[] | null;
    reasoning: string;
    risk: string | null;
    source_refs: string[] | null;
    result: string;
};

export type RecommendationMarketReview = {
    status:
        | 'current'
        | 'changed'
        | 'bookmaker_changed'
        | 'model_unavailable'
        | 'line_changed'
        | 'selection_changed'
        | 'market_unavailable'
        | 'unknown';
    label: string;
    message: string;
    as_of: string | null;
    legs: RecommendationMarketReviewLeg[];
};

export type RecommendationMarketReviewLeg = {
    market: string;
    selection: string;
    line: number | null;
    team_side: 'home' | 'away' | null;
    player_name: string | null;
    status: RecommendationMarketReview['status'];
    label: string;
    message: string;
    current_offer: {
        market: string;
        selection: string;
        line: number | null;
        team_side: 'home' | 'away' | null;
        player_name: string | null;
        player_id: number | null;
        odds: number;
        bookmaker: string;
        observed_at: string;
    } | null;
    movement_percent: number | null;
    current_probability: number | null;
    probability_change_points: number | null;
    current_expected_return: number | null;
    observed_at: string | null;
};

export type Analysis = {
    id: number;
    generated_at: string;
    marketDataAvailable: boolean;
    goalModel?: FootballGoalModel | null;
    pointModel?: NflPointModel | null;
    content: {
        mode?: 'pregame' | 'context_only' | 'retrospective';
        headline: string;
        summary: string;
        factors: string[];
        risks: string[];
        context: ResearchContext[];
        comparisons: ResearchComparison[];
        recent_games: ResearchGame[];
    };
    sources: Source[];
    picks: GamePick[];
};

export type Performance = {
    clv_count: number;
    clv_average: number | null;
    clv_positive: number;
    total: number;
    won: number;
    lost: number;
    push: number;
    void: number;
    pending: number;
    pregame: number;
    retrospective: number;
    accuracy: number | null;
    quoted: number;
    profit: number | null;
    roi: number | null;
    calibration_count: number;
    brier: number | null;
};
export type PerformanceHistory = {
    all: Performance;
    markets: Record<string, Performance>;
    from: string | null;
    to: string | null;
};
