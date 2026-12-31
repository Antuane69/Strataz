<?php

namespace App\Services;

use App\Models\NflGame;

class NflWeatherService
{
    public function __construct(private ProviderClient $providers) {}

    /** Venue coordinates and roof types, including neutral sites. See https://en.wikipedia.org/wiki/List_of_current_NFL_stadiums and https://www.datawithbliss.com/weather-data. */
    private const VENUES = [
        ['Paycor Stadium|Paul Brown Stadium', 39.095, -84.516, 'outdoor'],
        ['Acrisure Stadium|Heinz Field', 40.447, -80.016, 'outdoor'],
        ['M&T Bank Stadium', 39.278, -76.623, 'outdoor'],
        ['Huntington Bank Field|Cleveland Browns Stadium|FirstEnergy Stadium', 41.506, -81.700, 'outdoor'],
        ['Highmark Stadium|New Era Field|Ralph Wilson Stadium', 42.774, -78.787, 'outdoor'],
        ['Gillette Stadium', 42.091, -71.264, 'outdoor'],
        ['MetLife Stadium', 40.813, -74.074, 'outdoor'],
        ['Hard Rock Stadium', 25.958, -80.239, 'outdoor'],
        ['EverBank Stadium|TIAA Bank Field|EverBank Field', 30.324, -81.638, 'outdoor'],
        ['Lucas Oil Stadium', 39.760, -86.164, 'retractable'],
        ['NRG Stadium|Reliant Stadium', 29.685, -95.411, 'retractable'],
        ['Nissan Stadium', 36.166, -86.771, 'outdoor'],
        ['Arrowhead Stadium|GEHA Field at Arrowhead Stadium', 39.049, -94.484, 'outdoor'],
        ['Empower Field at Mile High|Mile High Stadium', 39.744, -105.020, 'outdoor'],
        ['Allegiant Stadium', 36.091, -115.183, 'fixed'],
        ['SoFi Stadium', 33.953, -118.339, 'covered_open_sides'],
        ['AT&T Stadium', 32.748, -97.093, 'retractable'],
        ['Lincoln Financial Field', 39.901, -75.168, 'outdoor'],
        ['Northwest Stadium|FedExField|Commanders Field', 38.908, -76.865, 'outdoor'],
        ['Soldier Field', 41.862, -87.617, 'outdoor'],
        ['Lambeau Field', 44.501, -88.062, 'outdoor'],
        ['Ford Field', 42.340, -83.046, 'fixed'],
        ['U.S. Bank Stadium|US Bank Stadium', 44.974, -93.258, 'fixed'],
        ['Bank of America Stadium', 35.226, -80.853, 'outdoor'],
        ['Mercedes-Benz Stadium', 33.755, -84.401, 'retractable'],
        ['Caesars Superdome|Mercedes-Benz Superdome|Superdome', 29.951, -90.081, 'fixed'],
        ['Raymond James Stadium', 27.976, -82.503, 'outdoor'],
        ['State Farm Stadium|University of Phoenix Stadium', 33.528, -112.263, 'retractable'],
        ["Levi's Stadium|Levi’s Stadium", 37.403, -121.970, 'outdoor'],
        ['Lumen Field|CenturyLink Field', 47.595, -122.332, 'outdoor'],
        ['Wembley Stadium', 51.556, -0.279, 'outdoor'],
        ['Tottenham Hotspur Stadium', 51.604, -0.067, 'outdoor'],
        ['Allianz Arena', 48.218, 11.625, 'outdoor'],
        ['Estadio Azteca|Estadio Banorte', 19.303, -99.150, 'outdoor'],
        ['Santiago Bernabéu|Estadio Santiago Bernabeu', 40.453, -3.688, 'retractable'],
    ];

    public function venue(?string $name): ?array
    {
        foreach (self::VENUES as [$names, $latitude, $longitude, $roof]) {
            if (in_array(mb_strtolower(trim($name ?? '')), array_map('mb_strtolower', explode('|', $names)), true)) {
                return ['latitude' => $latitude, 'longitude' => $longitude, 'roof' => $roof];
            }
        }

        return null;
    }

    public function forecast(NflGame $game, bool $forceRefresh = false): array
    {
        $venue = $this->venue($game->venue);
        $weather = ['roof' => $venue['roof'] ?? 'unknown', 'forecast' => null];
        if (! $venue || ! $game->isPregame() || $game->kickoff_at->gt(now()->addDays(7))) {
            return $weather;
        }

        $hour = $game->kickoff_at->utc()->startOfHour();
        $result = $this->providers->weather($venue['latitude'], $venue['longitude'], $hour->toDateString(), $forceRefresh);
        $hourly = $result['data']['hourly'] ?? [];
        $index = array_search($hour->format('Y-m-d\TH:i'), $hourly['time'] ?? [], true);
        if ($index === false || ! is_numeric($hourly['temperature_2m'][$index] ?? null)) {
            return $weather;
        }

        $forecast = ['time' => $hour->toIso8601String(), 'observed_at' => $result['fetched_at']];
        foreach ([
            'temperature_c' => 'temperature_2m', 'wind_kmh' => 'wind_speed_10m',
            'wind_gust_kmh' => 'wind_gusts_10m', 'wind_direction' => 'wind_direction_10m',
            'precipitation_probability' => 'precipitation_probability', 'weather_code' => 'weather_code',
        ] as $key => $field) {
            $forecast[$key] = is_numeric($hourly[$field][$index] ?? null) ? (float) $hourly[$field][$index] : null;
        }

        return [...$weather, 'forecast' => $forecast];
    }
}
