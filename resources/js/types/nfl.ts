export type Team = { id: number; name: string; logo: string | null };

export type MarketEstimate = {
    version: string;
    sample_home: number;
    sample_away: number;
    win_probability: number;
    push_probability: number;
    conditional_win_probability: number | null;
    expected_return: number;
};

export type Quote = {
    id: string;
    market: string;
    selection: string;
    line: number | null;
    odds: number;
    bookmaker: string;
    observed_at: string;
    recommended?: boolean;
    archived?: boolean;
    estimate?: MarketEstimate | null;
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

export type PlayerQuote = Pick<
    Quote,
    | 'market'
    | 'selection'
    | 'odds'
    | 'bookmaker'
    | 'observed_at'
    | 'ranking'
    | 'market_estimate'
    | 'recommended'
    | 'archived'
>;

export type ScoringEvent = {
    type: 'TD' | 'FG' | 'SAF' | 'XP' | '2PT';
    points: number;
    player: string | null;
    quarter: string | null;
    minute: string | null;
    comment: string;
    score: { home: number | null; away: number | null };
};

export type NflGame = {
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
};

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

export type Analysis = {
    id: number;
    generated_at: string;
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
    total: number;
    won: number;
    lost: number;
    push: number;
    void: number;
    pending: number;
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
