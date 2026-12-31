import type { Quote, SportsGame } from '@/types/nfl';

const marketNames: Record<string, string> = {
    moneyline: 'Ganador (Moneyline)',
    spread: 'Spread',
    total: 'Total de puntos',
    parlay: 'Parlay del mismo partido',
    result_1x2: 'Resultado final (1X2)',
    goals_total: 'Total de goles',
    both_score: 'Ambos equipos marcan',
    corners_total: 'Total de tiros de esquina',
    team_corners: 'Tiros de esquina del equipo',
    corners_1x2: 'Ganador de tiros de esquina',
    shots_total: 'Total de tiros',
    team_shots: 'Tiros del equipo',
    shots_1x2: 'Equipo con más tiros',
    shots_on_target_total: 'Total de tiros a puerta',
    team_shots_on_target: 'Tiros a puerta del equipo',
    shots_on_target_1x2: 'Equipo con más tiros a puerta',
    player_shots: 'Tiros del jugador',
    player_shots_on_target: 'Tiros a puerta del jugador',
    player_goals: 'Goles del jugador',
    'Player Passing Completions': 'Pases completos',
    'Player Passing Touchdowns': 'Touchdowns por pase',
    'Player Passing Yards': 'Yardas por pase',
    'Player Interceptions': 'Intercepciones lanzadas',
    'Player Kicking Points': 'Puntos del pateador',
};

const statuses: Record<string, string> = {
    NS: 'Programado',
    TBD: 'Por confirmar',
    Q1: '1.er cuarto',
    Q2: '2.º cuarto',
    HT: 'Medio tiempo',
    Q3: '3.er cuarto',
    Q4: '4.º cuarto',
    OT: 'Tiempo extra',
    BT: 'Descanso',
    LIVE: 'En curso',
    FT: 'Finalizado',
    AOT: 'Finalizado (TE)',
    CANC: 'Cancelado',
    ABD: 'Suspendido',
    POST: 'Pospuesto',
    SUSP: 'Suspendido',
    '1H': 'Primer tiempo',
    '2H': 'Segundo tiempo',
    PST: 'Pospuesto',
    INT: 'Interrumpido',
    AWD: 'Resultado adjudicado',
    WO: 'Victoria por incomparecencia',
};

const outcomes: Record<string, string> = {
    pending: 'Pendiente',
    won: 'Ganado',
    lost: 'Perdido',
    push: 'Reembolso (push)',
    void: 'Anulado',
    unresolved: 'Sin liquidar',
    retrospective: 'Retrospectivo',
};

export function marketLabel(market: string): string {
    return marketNames[market] ?? market;
}

export function statusLabel(game: SportsGame): string {
    return statuses[game.status] ?? game.status_label ?? game.status;
}

export function resultLabel(result: string): string {
    return outcomes[result] ?? result;
}

export function selectionLabel(
    game: { home: { name: string }; away: { name: string } },
    selection: string,
    line: number | null,
    subject?: Pick<Quote, 'team_side' | 'player_name'>,
): string {
    const prefix =
        subject?.player_name ??
        (subject?.team_side ? game[subject.team_side].name : '');

    if (selection === 'at_least' && line !== null) {
        return (prefix ? prefix + ' · ' : '') + line + '+';
    }

    const name =
        selection === 'home'
            ? game.home.name
            : selection === 'away'
              ? game.away.name
              : selection === 'over'
                ? 'Más de'
                : selection === 'under'
                  ? 'Menos de'
                  : selection === 'draw'
                    ? 'Empate'
                    : selection === 'yes'
                      ? 'Sí'
                      : selection === 'no'
                        ? 'No'
                        : selection;

    const label =
        line === null
            ? name
            : name +
              ' ' +
              ((selection === 'home' || selection === 'away') && line > 0
                  ? '+'
                  : '') +
              line;

    return prefix ? prefix + ' · ' + label : label;
}

export function dateTime(value: string, timezone?: string): string {
    return new Intl.DateTimeFormat('es-MX', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: timezone,
    }).format(new Date(value));
}

export function matchTime(value: string, timezone?: string): string {
    return new Intl.DateTimeFormat('es-MX', {
        hour: 'numeric',
        minute: '2-digit',
        timeZone: timezone,
    }).format(new Date(value));
}

export function dateLabel(value: string): string {
    return new Intl.DateTimeFormat('es-MX', {
        dateStyle: 'long',
        timeZone: 'UTC',
    }).format(new Date(value + 'T12:00:00Z'));
}
