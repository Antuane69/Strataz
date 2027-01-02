<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCustomParlayRequest;
use App\Models\PersonalBet;
use App\Services\ParlayCatalogService;
use App\Services\ParlayEvaluationService;
use App\Services\PortfolioRecommendationService;
use App\Services\PortfolioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ParlayBuilderController extends Controller
{
    public function index(Request $request, ParlayCatalogService $catalog): Response
    {
        $timezone = $this->timezone($request);
        $request->session()->put('pixelstats.timezone', $timezone);
        $league = $request->query('league');
        $match = filter_var($request->query('match'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return Inertia::render('public/parlays/page', [
            'matches' => $catalog->matches(), 'timezone' => $timezone, 'maxLegs' => ParlayEvaluationService::MAX_LEGS,
            'initialMatch' => in_array($league, ['nfl', 'football'], true) && $match !== false ? ['league' => $league, 'match_id' => $match] : null,
        ]);
    }

    public function markets(string $league, int $match, ParlayCatalogService $catalog): JsonResponse
    {
        $game = $catalog->find($league, $match);
        if ($game === null) {
            return response()->json(['message' => 'El encuentro dejó de estar disponible.'], 404);
        }
        $data = $catalog->catalog($game);
        unset($data['model']);

        return response()->json($data);
    }

    public function evaluate(Request $request, ParlayEvaluationService $evaluation): JsonResponse
    {
        $validator = Validator::make($request->query(), StoreCustomParlayRequest::evaluationRules());
        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }
        $data = $validator->validated();
        try {
            $result = $evaluation->evaluate($data['legs'], isset($data['odds']) ? (float) $data['odds'] : null);
        } catch (ValidationException $exception) {
            return response()->json(['message' => $exception->validator->errors()->first(), 'errors' => $exception->errors()], 422);
        }

        return response()->json($result);
    }

    public function store(StoreCustomParlayRequest $request, ParlayEvaluationService $evaluation, PortfolioRecommendationService $labels): RedirectResponse
    {
        $data = $request->validated();
        $timezone = $this->timezone($request);
        $references = collect($data['legs'])->map(fn (array $ref): string => $ref['league'].'|'.(int) $ref['match_id'].'|'.$ref['selection_id'])->sort()->values()->all();
        $fingerprint = hash('sha256', json_encode($references, JSON_THROW_ON_ERROR));
        $bet = DB::transaction(function () use ($request, $data, $timezone, $fingerprint, $evaluation, $labels): PersonalBet {
            $existing = $request->user()->personalBets()->where('client_id', $data['client_id'])->lockForUpdate()->first();
            if ($existing !== null) {
                $this->checkFingerprint($existing, $fingerprint);

                return $existing;
            }
            $review = $evaluation->evaluate($data['legs'], isset($data['odds']) ? (float) $data['odds'] : null, true);
            if (! $review['compatible']) {
                throw ValidationException::withMessages(['legs' => 'Corrige las selecciones incompatibles antes de registrar la apuesta.']);
            }
            $legs = array_map(function (array $leg) use ($labels): array {
                return [...$leg, 'label' => $labels->label($leg, $leg['match']['home']['name'], $leg['match']['away']['name'])];
            }, $review['legs']);
            unset($review['legs']);
            $leagues = collect($legs)->pluck('league')->unique();
            $sport = $leagues->count() > 1 ? 'mixed' : ($leagues->first() === 'nfl' ? 'american_football' : 'football');
            $description = collect($legs)->map(fn (array $leg): string => $leg['match']['home']['name'].' vs '.$leg['match']['away']['name'].' · '.$leg['label'])->implode(' / ');
            $bet = $request->user()->personalBets()->firstOrCreate(['client_id' => $data['client_id']], [
                'bet_date' => now($timezone)->toDateString(), 'sport' => $sport, 'type' => count($legs) > 1 ? 'parlay' : 'individual',
                'description' => Str::limit($description, 1000, ''), 'stake_cents' => PortfolioService::toCents($data['stake']),
                'odds' => $data['odds'] ?? null, 'placed_bookmaker' => filled($data['placed_bookmaker'] ?? null) ? trim($data['placed_bookmaker']) : null,
                'status' => 'pending', 'bet_timezone' => $timezone,
                'custom_parlay_snapshot' => ['fingerprint' => $fingerprint, 'legs' => $legs, 'evaluation' => $review],
            ]);
            $this->checkFingerprint($bet, $fingerprint);
            foreach (collect($legs)->unique(fn (array $leg): string => $leg['league'].'|'.$leg['match_id']) as $leg) {
                DB::table('personal_bet_parlay_matches')->insertOrIgnore(['personal_bet_id' => $bet->id, 'league' => $leg['league'], 'match_id' => $leg['match_id']]);
            }

            return $bet;
        }, 3);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Selección personalizada registrada en el portafolio.']);

        return to_route('portfolio.index', ['month' => $bet->bet_date->format('Y-m'), 'day' => $bet->bet_date->toDateString()]);
    }

    private function checkFingerprint(PersonalBet $bet, string $fingerprint): void
    {
        if (data_get($bet->custom_parlay_snapshot, 'fingerprint') !== $fingerprint) {
            throw ValidationException::withMessages(['client_id' => 'Esta solicitud ya corresponde a otra apuesta.']);
        }
    }
}
