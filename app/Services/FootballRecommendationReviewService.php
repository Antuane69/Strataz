<?php

namespace App\Services;

use App\Models\FootballAnalysis;
use App\Models\FootballFixture;
use App\Models\FootballPick;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FootballRecommendationReviewService
{
    private const MAX_QUOTE_AGE_MINUTES = 180;

    private const SIGNIFICANT_ODDS_MOVEMENT_PERCENT = 5.0;

    private const SIGNIFICANT_PROBABILITY_MOVEMENT_POINTS = 5.0;

    public function __construct(
        private FootballGoalModel $goals,
        private FootballMarketService $markets,
        private OddsHistoryService $history,
    ) {}

    /** @return array{as_of: ?string, picks: array<int, array>} */
    public function review(FootballFixture $fixture, FootballAnalysis $analysis): array
    {
        if (! $fixture->isPregame() || $analysis->generated_at->gte($fixture->kickoff_at)
            || data_get($analysis->content, 'mode') === 'retrospective') {
            return ['as_of' => null, 'picks' => []];
        }

        $scheduleReason = MatchSchedule::reviewReason($fixture, MatchSchedule::originalKickoff($analysis));
        $data = $scheduleReason === null ? $this->currentData($fixture) : [
            'quotes' => collect(), 'as_of' => null, 'available' => false, 'reason' => $scheduleReason,
        ];
        $model = ! $data['available'] ? null : Cache::remember(
            config('pixelstats.cache_namespace').':football:recommendation-review-model:'.$fixture->id.':'.$fixture->kickoff_at->timestamp,
            now()->addMinutes(5),
            fn (): ?array => $this->goals->predict($fixture, now()->toImmutable()),
        );
        $reviews = [];
        foreach ($analysis->picks as $pick) {
            $reviews[$pick->id] = $this->reviewPick($pick, $data['quotes'], $model, $data['as_of'], $data['available'], $data['reason']);
        }

        return ['as_of' => $data['as_of']?->toIso8601String(), 'picks' => $reviews];
    }

    /** @return array{quotes: Collection<int, array>, as_of: ?CarbonImmutable, available: bool, reason: ?string} */
    private function currentData(FootballFixture $fixture): array
    {
        $detail = $fixture->detail ?? [];
        $detailQuotes = collect(MatchSchedule::detailOddsCurrent($fixture, $detail, $fixture->latestAnalysis) ? data_get($detail, 'odds.markets', []) : [])
            ->filter(fn ($quote): bool => is_array($quote))
            ->map(fn (array $quote): ?array => $this->normalizeQuote($quote, $fixture))
            ->filter()->values();
        $detailSourceAt = $detailQuotes->map(fn (array $quote): CarbonImmutable => $quote['_observed'])->max();
        $detailReceivedAt = $detailQuotes->isEmpty() ? null : ($this->timestamp(data_get($detail, 'updates.odds')) ?? $detailSourceAt);

        $capture = $this->history->captures($fixture)->where('origin', 'provider')
            ->where('received_at', '<', $fixture->kickoff_at->utc()->toDateTimeString())
            ->latest('received_at')->latest('id')->first();
        $captureReceivedAt = $this->timestamp($capture?->received_at);
        if ($capture !== null && $captureReceivedAt !== null && ($detailReceivedAt === null || $captureReceivedAt->gte($detailReceivedAt))) {
            $rows = DB::table('odds_observations')->where('capture_id', $capture->id)
                ->get(['market', 'selection', 'line', 'team_side', 'player_name', 'player_id', 'odds', 'bookmaker', 'observed_at']);
            $quotes = $rows->map(fn ($quote): ?array => $this->normalizeQuote((array) $quote, $fixture))->filter()->values();
            $sourceAt = $this->timestamp($capture->last_source_at);
        } else {
            $quotes = $detailQuotes;
            $sourceAt = $detailSourceAt;
        }

        if ($quotes->isEmpty()) {
            return ['quotes' => collect(), 'as_of' => $sourceAt, 'available' => false, 'reason' => 'No hay una captura local reciente con cuotas utilizables.'];
        }
        if ($sourceAt === null || $sourceAt->gt(now()->utc()) || $sourceAt->lt(now()->utc()->subMinutes(self::MAX_QUOTE_AGE_MINUTES))) {
            return ['quotes' => $quotes, 'as_of' => $sourceAt, 'available' => false, 'reason' => 'La última captura local de cuotas tiene más de tres horas.'];
        }

        return ['quotes' => $quotes, 'as_of' => $sourceAt, 'available' => true, 'reason' => null];
    }

    private function normalizeQuote(array $quote, FootballFixture $fixture): ?array
    {
        $selectionKey = $quote['selection_key'] ?? OddsHistoryService::selectionKey($quote);
        $observed = $this->timestamp($quote['observed_at'] ?? null);
        if ($selectionKey === null || ! is_numeric($quote['odds'] ?? null) || (float) $quote['odds'] <= 1
            || blank($quote['bookmaker'] ?? null) || $observed === null || $observed->gt(now()->utc())
            || $observed->gte($fixture->kickoff_at->utc())) {
            return null;
        }

        return [
            'selection_id' => $selectionKey,
            'market' => $quote['market'], 'selection' => $quote['selection'],
            'line' => isset($quote['line']) ? (float) $quote['line'] : null,
            'team_side' => $quote['team_side'] ?? null, 'player_name' => $quote['player_name'] ?? null,
            'player_id' => isset($quote['player_id']) && is_numeric($quote['player_id']) ? (int) $quote['player_id'] : null,
            'odds' => (float) $quote['odds'], 'bookmaker' => trim((string) $quote['bookmaker']),
            'observed_at' => $observed->toIso8601String(), '_observed' => $observed,
        ];
    }

    private function reviewPick(FootballPick $pick, Collection $quotes, ?array $model, ?CarbonImmutable $asOf, bool $available, ?string $reason): array
    {
        $legs = $pick->type === 'parlay'
            ? ($pick->legs ?? [])
            : [[...$pick->only(['market', 'selection', 'line', 'odds', 'bookmaker']), ...($pick->legs[0] ?? [])]];
        $reviews = collect($legs)->map(fn (array $leg): array => $this->reviewLeg($leg, $quotes, $model, $available, $reason))->values();
        $statuses = $reviews->pluck('status');
        $status = match (true) {
            $reviews->isEmpty() => 'unknown',
            $statuses->every(fn (string $value): bool => $value === 'current') => 'current',
            $statuses->contains('unknown') => 'unknown',
            $statuses->contains('market_unavailable') => 'market_unavailable',
            $statuses->contains('line_changed') => 'line_changed',
            $statuses->contains('selection_changed') => 'selection_changed',
            $statuses->contains('bookmaker_changed') => 'bookmaker_changed',
            $statuses->contains('model_unavailable') => 'model_unavailable',
            default => 'changed',
        };

        return [
            'status' => $status, 'label' => $this->label($status), 'message' => ($status === 'unknown' && $reason !== null) ? $reason : $this->message($status, $pick->type === 'parlay'),
            'as_of' => $asOf?->toIso8601String(), 'legs' => $reviews->all(),
        ];
    }

    private function reviewLeg(array $leg, Collection $quotes, ?array $model, bool $available, ?string $reason): array
    {
        $selectionKey = OddsHistoryService::selectionKey($leg);
        $base = [
            'market' => $leg['market'] ?? '', 'selection' => $leg['selection'] ?? '', 'line' => isset($leg['line']) ? (float) $leg['line'] : null,
            'team_side' => $leg['team_side'] ?? null, 'player_name' => $leg['player_name'] ?? null,
            'current_offer' => null, 'movement_percent' => null, 'current_probability' => null,
            'probability_change_points' => null, 'current_expected_return' => null, 'observed_at' => null,
        ];
        if (! $available || $selectionKey === null) {
            return [...$base, 'status' => 'unknown', 'label' => $this->label('unknown'), 'message' => $reason ?? 'No se puede identificar la selección original.'];
        }

        $quotes = $quotes->filter(fn (array $quote): bool => $this->sameSubject($leg, $quote));
        $exact = $quotes->where('selection_id', $selectionKey);
        if ($exact->isNotEmpty()) {
            $originalBook = $this->normalizeBook((string) ($leg['bookmaker'] ?? ''));
            $sameBook = $exact->filter(fn (array $quote): bool => $this->normalizeBook($quote['bookmaker']) === $originalBook);
            $chosen = ($sameBook->isNotEmpty() ? $sameBook : $exact)
                ->sortByDesc(fn (array $quote): string => $quote['observed_at'].'|'.sprintf('%012.3f', $quote['odds']))->first();
            $observed = $this->timestamp($chosen['observed_at']);
            if ($observed === null || $observed->lt(now()->utc()->subMinutes(self::MAX_QUOTE_AGE_MINUTES))) {
                return [...$base, 'status' => 'unknown', 'label' => $this->label('unknown'), 'message' => 'La cuota de esta selección no se actualizó en las últimas tres horas.'];
            }
            $atSameTime = $exact->filter(fn (array $quote): bool => $this->normalizeBook($quote['bookmaker']) === $this->normalizeBook($chosen['bookmaker']) && $quote['observed_at'] === $chosen['observed_at']);
            if ($atSameTime->pluck('odds')->unique()->count() > 1 || $atSameTime->pluck('player_id')->filter()->unique()->count() > 1) {
                return [...$base, 'status' => 'unknown', 'label' => $this->label('unknown'), 'message' => 'La última captura contiene ofertas contradictorias para esta selección.'];
            }

            $currentEstimate = $this->goals->quoteEstimate($chosen, $model, expandTotals: true);
            $publishedOdds = is_numeric($leg['odds'] ?? null) ? (float) $leg['odds'] : null;
            $publishedEstimate = is_array($leg['estimate'] ?? null) ? $leg['estimate'] : [];
            $movement = $publishedOdds !== null && $publishedOdds > 1
                ? round(($chosen['odds'] / $publishedOdds - 1) * 100, 2) : null;
            $currentProbability = is_numeric($currentEstimate['conditional_win_probability'] ?? null)
                ? (float) $currentEstimate['conditional_win_probability'] : null;
            $publishedProbability = is_numeric($publishedEstimate['conditional_win_probability'] ?? null)
                ? (float) $publishedEstimate['conditional_win_probability'] : null;
            $probabilityChange = $currentProbability !== null && $publishedProbability !== null
                ? round(($currentProbability - $publishedProbability) * 100, 2) : null;
            $publishedReturn = is_numeric($publishedEstimate['expected_return'] ?? null) ? (float) $publishedEstimate['expected_return'] : null;
            $currentReturn = is_numeric($currentEstimate['expected_return'] ?? null) ? (float) $currentEstimate['expected_return'] : null;
            $returnCrossedZero = $publishedReturn !== null && $currentReturn !== null && (($publishedReturn < 0) !== ($currentReturn < 0));
            $significantChange = ($movement !== null && abs($movement) >= self::SIGNIFICANT_ODDS_MOVEMENT_PERCENT)
                || ($probabilityChange !== null && abs($probabilityChange) >= self::SIGNIFICANT_PROBABILITY_MOVEMENT_POINTS)
                || $returnCrossedZero;
            $bookChanged = $originalBook !== '' && $this->normalizeBook($chosen['bookmaker']) !== $originalBook;
            $modelUnavailable = $currentEstimate === null && $publishedProbability !== null;
            $status = $bookChanged ? 'bookmaker_changed' : ($modelUnavailable ? 'model_unavailable' : ($significantChange ? 'changed' : 'current'));

            return [...$base, 'status' => $status, 'label' => $this->label($status),
                'message' => $this->legMessage($status, $movement, $probabilityChange, $returnCrossedZero),
                'current_offer' => collect($chosen)->except(['selection_id', '_observed'])->all(),
                'movement_percent' => $movement, 'current_probability' => $currentProbability,
                'probability_change_points' => $probabilityChange, 'current_expected_return' => $currentReturn,
                'observed_at' => $chosen['observed_at']];
        }

        $scope = $this->markets->scope($leg);
        $alternatives = $quotes->filter(fn (array $quote): bool => $this->markets->scope($quote) === $scope);
        $freshAlternatives = $alternatives->filter(fn (array $quote): bool => $quote['_observed']->gte(now()->utc()->subMinutes(self::MAX_QUOTE_AGE_MINUTES)));
        if ($alternatives->isNotEmpty() && $freshAlternatives->isEmpty()) {
            return [...$base, 'status' => 'unknown', 'label' => $this->label('unknown'), 'message' => 'Las líneas alternativas de este mercado no se actualizaron en las últimas tres horas.'];
        }
        $alternatives = $freshAlternatives;
        if ($alternatives->isEmpty()) {
            $status = 'market_unavailable';
            $alternative = null;
        } else {
            $sameSelection = $alternatives->where('selection', $leg['selection'] ?? null);
            $status = $sameSelection->isNotEmpty() ? 'line_changed' : 'selection_changed';
            $pool = $sameSelection->isNotEmpty() ? $sameSelection : $alternatives;
            $targetLine = is_numeric($leg['line'] ?? null) ? (float) $leg['line'] : null;
            $alternative = $pool->sortBy(fn (array $quote): float => $targetLine === null || ! is_numeric($quote['line'] ?? null)
                ? 0.0 : abs((float) $quote['line'] - $targetLine))->first();
        }

        $currentEstimate = $alternative === null ? null : $this->goals->quoteEstimate($alternative, $model, expandTotals: true);
        $currentOffer = $alternative === null ? null : collect($alternative)->except(['selection_id', '_observed'])->all();

        return [...$base, 'status' => $status, 'label' => $this->label($status),
            'message' => $alternative === null ? 'La última captura no incluye este mercado ni una alternativa del mismo jugador o equipo.'
                : ($status === 'line_changed' ? 'La línea original ya no aparece; se muestra la línea disponible más cercana.' : 'La selección original ya no aparece; el mercado ofrece una selección distinta.'),
            'current_offer' => $currentOffer,
            'current_probability' => is_numeric($currentEstimate['conditional_win_probability'] ?? null) ? (float) $currentEstimate['conditional_win_probability'] : null,
            'current_expected_return' => is_numeric($currentEstimate['expected_return'] ?? null) ? (float) $currentEstimate['expected_return'] : null,
            'observed_at' => $alternative['observed_at'] ?? null];
    }

    private function sameSubject(array $leg, array $quote): bool
    {
        return (! isset($leg['player_id'], $quote['player_id']) || (int) $leg['player_id'] === (int) $quote['player_id'])
            && (! isset($leg['team_side'], $quote['team_side']) || $leg['team_side'] === $quote['team_side']);
    }

    private function label(string $status): string
    {
        return match ($status) {
            'current' => 'Vigente',
            'changed' => 'Revisar cambio',
            'bookmaker_changed' => 'Cuota en otra casa',
            'model_unavailable' => 'Modelo sin datos actuales',
            'line_changed' => 'Línea cambió',
            'selection_changed' => 'Selección cambió',
            'market_unavailable' => 'Mercado no disponible',
            default => 'Vigencia sin confirmar',
        };
    }

    private function message(string $status, bool $parlay): string
    {
        $message = match ($status) {
            'current' => 'Las selecciones siguen disponibles; la probabilidad y el retorno teórico se recalcularon localmente cuando el modelo lo permite.',
            'changed' => 'La cuota o el valor estimado cambió de forma relevante desde la publicación. Revisa la evaluación actual.',
            'bookmaker_changed' => 'La selección continúa disponible, pero la oferta exacta guardada aparece en otra casa.',
            'model_unavailable' => 'La cuota sigue disponible, pero el modelo local ya no tiene datos suficientes para reevaluar su probabilidad.',
            'line_changed' => 'La línea publicada ya no aparece en la captura actual. El pick original se conserva.',
            'selection_changed' => 'La selección publicada ya no aparece en la captura actual. El pick original se conserva.',
            'market_unavailable' => 'La última captura ya no incluye el mercado publicado. El pick original se conserva.',
            default => 'No hay una captura local reciente suficiente para confirmar la vigencia. El pick original se conserva.',
        };

        return $parlay ? $message.' La probabilidad conjunta no se recalcula por la correlación entre sus piernas.' : $message;
    }

    private function legMessage(string $status, ?float $movement, ?float $probabilityChange, bool $returnCrossedZero): string
    {
        if ($status === 'bookmaker_changed') {
            return 'La selección y la línea siguen disponibles; la oferta exacta guardada aparece en otra casa.';
        }
        if ($status === 'model_unavailable') {
            return 'La cuota sigue disponible, pero no se pudo recalcular la estimación local.';
        }
        if ($status === 'changed') {
            $reasons = [];
            if ($movement !== null && abs($movement) >= self::SIGNIFICANT_ODDS_MOVEMENT_PERCENT) {
                $reasons[] = 'cuota '.($movement > 0 ? '+' : '').$movement.'%';
            }
            if ($probabilityChange !== null && abs($probabilityChange) >= self::SIGNIFICANT_PROBABILITY_MOVEMENT_POINTS) {
                $reasons[] = 'probabilidad '.($probabilityChange > 0 ? '+' : '').$probabilityChange.' puntos';
            }
            if ($returnCrossedZero) {
                $reasons[] = 'el retorno teórico cambió de signo';
            }

            return 'Cambio relevante: '.implode(', ', $reasons).'.';
        }

        return 'La oferta exacta sigue disponible en la casa guardada.';
    }

    private function normalizeBook(string $bookmaker): string
    {
        return Str::lower(trim(preg_replace('/\s+/u', ' ', Str::ascii($bookmaker)) ?? $bookmaker));
    }

    private function timestamp(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || blank($value)) {
            return null;
        }
        try {
            return CarbonImmutable::parse($value, 'UTC')->utc();
        } catch (\Exception) {
            return null;
        }
    }
}
