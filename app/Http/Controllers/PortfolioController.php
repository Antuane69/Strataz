<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveBettingBudgetRequest;
use App\Http\Requests\SavePersonalBetRequest;
use App\Http\Requests\StoreRecommendationBetRequest;
use App\Models\PersonalBet;
use App\Services\PortfolioBetSettlementService;
use App\Services\PortfolioRecommendationService;
use App\Services\PortfolioService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PortfolioController extends Controller
{
    public function index(Request $request, PortfolioService $portfolio, PortfolioRecommendationService $recommendations): Response
    {
        $user = $request->user();
        $timezone = $this->timezone($request);
        $request->session()->put('pixelstats.timezone', $timezone);
        $today = now($timezone);
        $currentYear = $today->year;
        $requestedMonth = $request->query('month');
        $month = is_string($requestedMonth) && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/D', $requestedMonth, $parts)
            && (int) $parts[1] >= 1900 && (int) $parts[1] <= $currentYear
            ? $requestedMonth : $today->format('Y-m');
        $day = $request->query('day');
        $selectedDate = is_string($day) && str_starts_with($day, $month.'-')
            && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $day, $dateParts)
            && checkdate((int) $dateParts[2], (int) $dateParts[3], (int) $dateParts[1])
            ? $day : null;

        $recommendation = null;
        if ($request->query->has('recommendation_league') || $request->query->has('recommendation_pick')) {
            $league = $request->query('recommendation_league');
            $pick = $request->query('recommendation_pick');
            abort_unless(is_string($league) && in_array($league, ['nfl', 'football'], true)
                && (is_string($pick) || is_int($pick)) && filter_var($pick, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false, 404);
            $recommendation = $recommendations->resolve($league, (int) $pick);
        }
        $monthStart = CarbonImmutable::parse($month.'-01', $timezone);
        $monthEnd = $monthStart->endOfMonth();
        $yearStart = $monthStart->startOfYear();
        $yearEnd = $monthStart->endOfYear();

        $sport = $request->query('sport');
        $type = $request->query('type');
        $filters = [
            'sport' => is_string($sport) && array_key_exists($sport, PersonalBet::SPORTS) ? $sport : null,
            'type' => is_string($type) && array_key_exists($type, PersonalBet::TYPES) ? $type : null,
        ];
        $filtered = $user->personalBets()
            ->when($filters['sport'], fn ($query, $sport) => $query->where('sport', $sport))
            ->when($filters['type'], fn ($query, $type) => $query->where('type', $type));
        $recommendationRelations = [
            'nflPick:id,game_analysis_id,result', 'nflPick.gameAnalysis:id,nfl_game_id,input_snapshot', 'nflPick.gameAnalysis.nflGame:id,kickoff_at,status',
            'footballPick:id,football_analysis_id,result', 'footballPick.footballAnalysis:id,football_fixture_id,input_snapshot', 'footballPick.footballAnalysis.footballFixture:id,kickoff_at,status',
        ];
        $yearBets = (clone $filtered)->with($recommendationRelations)
            ->whereBetween('bet_date', [$yearStart->toDateString(), $yearEnd->toDateString()])
            ->orderByDesc('bet_date')->orderByDesc('id')->get();
        $monthBets = $yearBets->filter(fn (PersonalBet $bet): bool => $bet->bet_date->format('Y-m') === $month);
        $lifetimeBets = (clone $filtered)->with($recommendationRelations)->get([
            'id', 'status', 'stake_cents', 'return_cents', 'type', 'odds', 'bet_date', 'bet_timezone',
            'price_recorded_at', 'placed_bookmaker', 'recommendation_snapshot', 'custom_parlay_snapshot', 'nfl_pick_id', 'football_pick_id',
        ]);

        $byMonth = $yearBets->groupBy(fn (PersonalBet $bet): string => $bet->bet_date->format('Y-m'));
        $months = collect(range(1, 12))->map(function (int $number) use ($portfolio, $monthStart, $byMonth): array {
            $key = $monthStart->setMonth($number)->format('Y-m');

            return ['month' => $key, ...$portfolio->summary($byMonth->get($key, collect()))];
        });
        $evaluatedMonths = $months->filter(fn (array $row): bool => $row['settled_count'] > 0);

        $earliest = collect([
            $user->personalBets()->min('bet_date'),
            $user->bettingBudgets()->min('month'),
            $monthStart->toDateString(),
        ])->filter()->min();
        $previousYear = max(1900, $today->copy()->subDay()->year);
        $minimumYear = min($currentYear, $previousYear, (int) substr((string) $earliest, 0, 4));
        $spent = (int) $user->personalBets()->whereBetween('bet_date', [$monthStart->toDateString(), $monthEnd->toDateString()])->sum('stake_cents');
        $limit = $user->bettingBudgets()->where('month', $monthStart->toDateString())->value('limit_cents');
        $limit = $limit === null ? null : (int) $limit;

        return Inertia::render('portfolio/index', [
            'month' => $month,
            'today' => $today->toDateString(),
            'selectedDate' => $selectedDate,
            'recommendation' => $recommendation,
            'timezone' => $timezone,
            'currentYear' => $currentYear,
            'years' => range($currentYear, max(1900, $minimumYear)),
            'filters' => $filters,
            'sports' => PersonalBet::SPORTS,
            'types' => PersonalBet::TYPES,
            'statuses' => PersonalBet::STATUSES,
            'bets' => $monthBets->map(fn (PersonalBet $bet): array => $portfolio->bet($bet))->values(),
            'days' => $monthBets->groupBy(fn (PersonalBet $bet): string => $bet->bet_date->toDateString())
                ->map(fn ($bets): array => $portfolio->summary($bets)),
            'monthly' => $portfolio->summary($monthBets),
            'annual' => $portfolio->summary($yearBets),
            'lifetime' => $portfolio->summary($lifetimeBets),
            'bySport' => $portfolio->breakdown($yearBets, 'sport', PersonalBet::SPORTS),
            'byType' => $portfolio->breakdown($yearBets, 'type', PersonalBet::TYPES),
            'months' => $months,
            'bestMonth' => $evaluatedMonths->sortByDesc('net_cents')->first(),
            'worstMonth' => $evaluatedMonths->sortBy('net_cents')->first(),
            'budget' => [
                'limit_cents' => $limit,
                'spent_cents' => $spent,
                'remaining_cents' => $limit === null ? null : $limit - $spent,
                'percent_used' => $limit === null || $limit === 0 ? null : round($spent / $limit * 100, 1),
            ],
        ]);
    }

    public function store(SavePersonalBetRequest $request): RedirectResponse
    {
        $request->user()->personalBets()->firstOrCreate(
            ['client_id' => $request->validated('client_id')],
            $request->betAttributes(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Apuesta registrada.']);

        return back();
    }

    public function storeRecommendation(StoreRecommendationBetRequest $request, PortfolioBetSettlementService $settlements): RedirectResponse
    {
        $recommendation = $request->recommendation();
        $bet = $request->user()->personalBets()->firstOrCreate(
            ['client_id' => $request->validated('client_id')],
            [
                ...$request->betAttributes(),
                'nfl_pick_id' => $recommendation['league'] === 'nfl' ? $recommendation['pick_id'] : null,
                'football_pick_id' => $recommendation['league'] === 'football' ? $recommendation['pick_id'] : null,
                'recommendation_snapshot' => $recommendation,
                'bet_timezone' => $this->timezone($request),
            ],
        );
        if (data_get($bet->recommendation_snapshot, 'league') !== $recommendation['league']
            || data_get($bet->recommendation_snapshot, 'pick_id') !== $recommendation['pick_id']) {
            throw ValidationException::withMessages(['client_id' => 'Esta solicitud ya corresponde a otra apuesta. Vuelve a abrir el formulario.']);
        }
        $settlements->settleBet($bet->id);
        $bet->refresh();
        Inertia::flash('toast', ['type' => 'success', 'message' => $bet->automatic_settled_at !== null
            ? 'Apuesta registrada y liquidada automáticamente.' : 'Recomendación agregada a tu portafolio.']);

        return to_route('portfolio.index', ['month' => $bet->bet_date->format('Y-m'), 'day' => $bet->bet_date->toDateString()]);
    }

    public function update(SavePersonalBetRequest $request, PersonalBet $bet, PortfolioBetSettlementService $settlements): RedirectResponse
    {
        DB::transaction(function () use ($request, $bet): void {
            $current = PersonalBet::whereKey($bet->id)->lockForUpdate()->firstOrFail();
            $current->fill($request->betAttributes());
            if ($current->automatic_settled_at !== null && $current->isDirty(['stake_cents', 'odds', 'status', 'return_cents', 'settled_date'])) {
                $current->automatic_settled_at = null;
                $current->automatic_result = null;
            }
            $current->save();
        }, 3);
        $automatic = $settlements->settleBet($bet->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => $automatic
            ? 'Apuesta actualizada y liquidada automáticamente.' : 'Apuesta actualizada.']);

        return back();
    }

    public function destroy(Request $request, PersonalBet $bet): RedirectResponse
    {
        abort_unless($bet->user_id === $request->user()->id, 403);
        $bet->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Apuesta eliminada.']);

        return back();
    }

    public function updateBudget(SaveBettingBudgetRequest $request): RedirectResponse
    {
        $month = $request->validated('month').'-01';
        $amount = $request->validated('amount');

        if ($amount === null) {
            $request->user()->bettingBudgets()->where('month', $month)->delete();
        } else {
            $request->user()->bettingBudgets()->updateOrCreate(
                ['month' => $month],
                ['limit_cents' => PortfolioService::toCents($amount)],
            );
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Presupuesto actualizado.']);

        return back();
    }
}
