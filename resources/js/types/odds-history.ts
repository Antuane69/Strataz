export type PriceComparison = {
    status: 'pending' | 'available' | 'unavailable' | 'retrospective';
    reference_odds?: number | null;
    reference_bookmaker?: string | null;
    closing_odds?: number | null;
    closing_observed_at?: string | null;
    closing_received_at?: string | null;
    closing_origin?: 'observed' | 'recovered' | 'saved' | null;
    clv: number | null;
    latest_odds?: number | null;
    latest_observed_at?: string | null;
    movement?: number | null;
    reason?: string | null;
    bookmaker_basis?: 'placed' | 'recommendation' | 'catalog';
};

export type HistorySelection = {
    id: string;
    market: string;
    selection: string;
    line: number | null;
    team_side: 'home' | 'away' | null;
    player_name: string | null;
};

export type OddsPoint = {
    time: string;
    received_at: string;
    odds: number;
    origin: 'provider' | 'saved' | 'analysis';
};

export type BookmakerSeries = {
    id: string;
    bookmaker: string;
    first_odds: number | null;
    last_odds: number | null;
    last_observed_at: string;
    movement: number | null;
    in_latest_capture: boolean;
    closing_odds: number | null;
    points: OddsPoint[];
};

export type OddsHistory = {
    series: BookmakerSeries[];
    latest_received_at: string | null;
    closing_received_at: string | null;
};
