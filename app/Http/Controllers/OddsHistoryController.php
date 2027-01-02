<?php

namespace App\Http\Controllers;

use App\Models\FootballFixture;
use App\Models\NflGame;
use App\Services\OddsHistoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OddsHistoryController extends Controller
{
    public function show(Request $request, string $league, int $match, OddsHistoryService $history): JsonResponse
    {
        $game = $league === 'nfl'
            ? NflGame::findOrFail($match)
            : FootballFixture::where('league_id', config('pixelstats.football.league'))->findOrFail($match);
        $selection = $request->input('selection');
        if ($selection !== null) {
            if (! is_string($selection) || preg_match('/^[a-f0-9]{64}$/D', $selection) !== 1) {
                return response()->json(['message' => 'Selección inválida.'], 422);
            }

            return response()->json($history->series($game, $selection));
        }

        return response()->json(['selections' => $history->catalog($game)]);
    }
}
