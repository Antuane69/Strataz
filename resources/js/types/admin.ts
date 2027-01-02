export type AdminSport = 'nfl' | 'football';

export type MatchState =
    | 'all'
    | 'pending-analysis'
    | 'issues'
    | 'queued'
    | 'closing'
    | 'archived'
    | 'unresolved';

export type AdminFilters = {
    sport: AdminSport;
    state: MatchState;
    search: string;
};

type SportOverview = {
    total: number;
    pending_analysis: number;
    issues: number;
    closing: number;
    archived: number;
    pending_settlement: number;
    calendar_updated_at: string | null;
    detail_updated_at: string | null;
    calendar_run: {
        status: string;
        occurred_at: string;
        message: string | null;
    } | null;
};

export type AdminOverview = {
    nfl: SportOverview;
    football: SportOverview;
    portfolio_pending: number;
    analyses_today: number;
    analyses_failed_today: number;
};

export type Integration = {
    provider: string;
    label: string;
    configured: boolean;
    period: 'daily' | 'monthly' | null;
    limit: number | null;
    used: number | null;
    remaining: number | null;
    reported_remaining: number | null;
    tracked: boolean;
    status: string;
    last_success: string | null;
    historical_success: boolean;
    last_attempt: string | null;
    last_error: string | null;
    last_error_at: string | null;
    duration_ms: number | null;
    events_24h: number;
    errors_24h: number;
};

type Team = { id: number; name: string; logo: string | null };

export type AdminMatch = {
    id: number;
    external_id: number;
    sport: AdminSport;
    home: Team;
    away: Team;
    kickoff_at: string;
    status: string;
    status_label: string;
    detail_status: string;
    final_sync_status: string | null;
    calendar_updated_at: string | null;
    detail_updated_at: string | null;
    finalized_at: string | null;
    archive_version: number | null;
    archive_corrections: {
        version: number;
        confirmed_at: string;
        before: {
            home: number | null;
            away: number | null;
            status: string | null;
        };
        after: {
            home: number | null;
            away: number | null;
            status: string | null;
        };
    }[];
    next_refresh_at: string | null;
    analysis_at: string | null;
    picks: number;
    unresolved: boolean;
    warnings: { field: string; message: string }[];
    retry_kind: 'analysis' | 'settlement' | 'close' | 'refresh' | null;
    url: string;
};

export type AdminAnalysis = {
    id: number;
    match_id: number;
    sport: AdminSport;
    match: string;
    model: string;
    picks: number;
    mode: string;
    generated_at: string;
    url: string;
};

export type AdminEvent = {
    id: number;
    category: string;
    source: string;
    operation: string;
    status: string;
    message: string | null;
    duration_ms: number | null;
    match_id: number | null;
    occurred_at: string;
};

export type AnalysisFailure = Pick<
    AdminEvent,
    'id' | 'source' | 'match_id' | 'message' | 'duration_ms' | 'occurred_at'
>;

export type AdminJob = {
    id: string;
    queue: string;
    label: string;
    sport: AdminSport | null;
    match_id: number | null;
    retry_kind: 'match' | 'calendar' | 'portfolio' | 'correction' | null;
    status: string;
    at: string;
    attempts: number | null;
};

export type QueueStatus = {
    driver: string;
    ready: number;
    running: number;
    delayed: number;
    failed: number;
    jobs: AdminJob[];
};

export type AdminProps = {
    filters: AdminFilters;
    overview: AdminOverview;
    integrations: Integration[];
    matches: {
        data: AdminMatch[];
        total: number;
        current_page: number;
        per_page: number;
    };
    analyses: AdminAnalysis[];
    analysisFailures: AnalysisFailure[];
    queues: QueueStatus;
    events: AdminEvent[];
    updatedAt: string;
};
