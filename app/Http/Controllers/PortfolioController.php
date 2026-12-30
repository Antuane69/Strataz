<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveBettingBudgetRequest;
use App\Http\Requests\SavePersonalBetRequest;
use App\Models\PersonalBet;
use App\Services\PortfolioService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PortfolioController extends Controller
{
    public function index(Request $request, PortfolioService $portfolio): Response
    {
        $user = $request->user();
        $timezone = $this->timezone($request);
        $request->session()->put('strataz.timezone', $timezone);
        $today = now($timezone);
        $currentYear = $today->year;
        $requestedMonth = $request->query('month');
        $month = is_string($requestedMonth) && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/D', $requestedMonth, $parts)
            && (int) $parts[1] >= 1900 && (int) $parts[1] <= $currentYear
            ? $requestedMonth : $today->format('Y-m');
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
        $yearBets = (clone $filtered)
            ->whereBetween('bet_date', [$yearStart->toDateString(), $yearEnd->toDateString()])
            ->orderByDesc('bet_date')->orderByDesc('id')->get();
        $monthBets = $yearBets->filter(fn (PersonalBet $bet): bool => $bet->bet_date->format('Y-m') === $month);
        $lifetimeBets = (clone $filtered)->get(['id', 'status', 'stake_cents', 'return_cents']);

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
        $minimumYear = min($currentYear, (int) substr((string) $earliest, 0, 4));
        $spent = (int) $user->personalBets()->whereBetween('bet_date', [$monthStart->toDateString(), $monthEnd->toDateString()])->sum('stake_cents');
        $limit = $user->bettingBudgets()->where('month', $monthStart->toDateString())->value('limit_cents');
        $limit = $limit === null ? null : (int) $limit;

        return Inertia::render('portfolio/index', [
            'month' => $month,
            'today' => $today->toDateString(),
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

    public function update(SavePersonalBetRequest $request, PersonalBet $bet): RedirectResponse
    {
        $bet->update($request->betAttributes());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Apuesta actualizada.']);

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
