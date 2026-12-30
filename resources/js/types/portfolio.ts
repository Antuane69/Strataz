export type BetStatus = 'pending' | 'won' | 'lost' | 'void' | 'cashout';
export type BetType = 'individual' | 'parlay';

export type PersonalBet = {
    id: number;
    bet_date: string;
    sport: string;
    type: BetType;
    description: string;
    stake_cents: number;
    odds: string | null;
    return_cents: number | null;
    status: BetStatus;
    settled_date: string | null;
    net_cents: number | null;
};

export type PortfolioSummary = {
    count: number;
    stake_cents: number;
    settled_stake_cents: number;
    recovered_cents: number;
    net_cents: number;
    pending_cents: number;
    pending_count: number;
    settled_count: number;
    won: number;
    lost: number;
    void: number;
    cashout: number;
    evaluated: number;
    accuracy: number | null;
    roi: number | null;
    average_stake_cents: number | null;
    average_return_cents: number | null;
};

export type MonthSummary = PortfolioSummary & { month: string };
export type Breakdown = PortfolioSummary & { key: string; label: string };

export type PortfolioBudget = {
    limit_cents: number | null;
    spent_cents: number;
    remaining_cents: number | null;
    percent_used: number | null;
};

export type PortfolioFilters = { sport: string | null; type: string | null };

export type PortfolioProps = {
    month: string;
    today: string;
    timezone: string;
    currentYear: number;
    years: number[];
    filters: PortfolioFilters;
    sports: Record<string, string>;
    types: Record<BetType, string>;
    statuses: Record<BetStatus, string>;
    bets: PersonalBet[];
    days: Record<string, PortfolioSummary>;
    monthly: PortfolioSummary;
    annual: PortfolioSummary;
    lifetime: PortfolioSummary;
    bySport: Breakdown[];
    byType: Breakdown[];
    months: MonthSummary[];
    bestMonth: MonthSummary | null;
    worstMonth: MonthSummary | null;
    budget: PortfolioBudget;
};
