<?php

namespace App\Http\Controllers;

use App\Services\PickPerformanceService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StatisticsController extends Controller
{
    public function index(Request $request, PickPerformanceService $performance): Response
    {
        $timezone = $this->timezone($request);
        $request->session()->put('pixelstats.timezone', $timezone);
        $from = $this->date($request->query('from'));
        $to = $this->date($request->query('to'));
        $rangeError = $from !== null && $to !== null && $from > $to;
        if ($rangeError) {
            $from = $to = null;
        }
        $market = $request->query('market');
        $filters = [
            'league' => $this->choice($request->query('league'), ['all', 'nfl', 'football']),
            'origin' => $this->choice($request->query('origin'), ['all', 'pregame', 'retrospective']),
            'type' => $this->choice($request->query('type'), ['all', 'individual', 'parlay']),
            'market' => is_string($market) && filled($market) && mb_strlen($market) <= 128 ? $market : null,
            'from' => $from, 'to' => $to,
            'period' => $this->choice($request->query('period'), ['day', 'week', 'month']),
        ];
        $leagues = $filters['league'] === 'all' ? ['nfl', 'football'] : [$filters['league']];
        $reports = [];
        foreach ($leagues as $league) {
            $page = filter_var($request->query('page_'.$league), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
            $reports[] = $performance->report($league, $filters, $timezone, $page);
        }

        return Inertia::render('public/estadisticas/page', [
            'filters' => $filters, 'reports' => $reports, 'timezone' => $timezone,
            'minimumCalibrationSample' => PickPerformanceService::MIN_CALIBRATION_SAMPLE,
            'rangeError' => $rangeError ? 'El rango de fechas era inválido y se restableció.' : null,
        ]);
    }

    private function choice(mixed $value, array $allowed): string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : $allowed[0];
    }

    private function date(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts) !== 1
            || (int) $parts[1] < 1900 || (int) $parts[1] > 9998 || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }

        return $value;
    }
}
