<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;
use Throwable;

class ProviderClient
{
    /** @return array{data: array, error: ?string, fetched_at: string} */
    public function sports(string $endpoint, array $query, int $minutes, bool $forceRefresh = false, string $purpose = 'detail'): array
    {
        return $this->sportsApi('sports', $endpoint, $query, $minutes, $forceRefresh, $purpose);
    }

    public function football(string $endpoint, array $query, int $minutes, bool $forceRefresh = false, string $purpose = 'detail'): array
    {
        return $this->sportsApi('football', $endpoint, $query, $minutes, $forceRefresh, $purpose);
    }

    public function weather(float $latitude, float $longitude, string $date, bool $forceRefresh = false): array
    {
        return $this->cached('weather:'.$latitude.':'.$longitude.':'.$date, 60, function () use ($latitude, $longitude, $date): array {
            try {
                $response = $this->http()->connectTimeout(5)->timeout(10)->get('https://api.open-meteo.com/v1/forecast', [
                    'latitude' => $latitude, 'longitude' => $longitude, 'start_date' => $date, 'end_date' => $date,
                    'hourly' => 'temperature_2m,weather_code,precipitation_probability,wind_speed_10m,wind_gusts_10m,wind_direction_10m',
                    'timezone' => 'UTC', 'wind_speed_unit' => 'kmh',
                ]);
            } catch (ConnectionException) {
                return $this->result([], 'Pronóstico meteorológico temporalmente no disponible.');
            }

            return $response->successful() && is_array($response->json('hourly'))
                ? $this->result($response->json()) : $this->result([], 'Pronóstico meteorológico no disponible.');
        }, $forceRefresh, 'forecast');
    }

    private function sportsApi(string $provider, string $endpoint, array $query, int $minutes, bool $forceRefresh, string $purpose): array
    {
        ksort($query);
        $minutes = $forceRefresh ? 0 : $minutes;

        return $this->cached($provider.':'.hash('sha256', $endpoint.json_encode($query)), $minutes, function () use ($provider, $endpoint, $query, $purpose): array {
            if (! config("pixelstats.$provider.key")) {
                return $this->result([], 'API-Sports sin configurar.');
            }
            if ($provider === 'football' && Cache::has(config('pixelstats.cache_namespace').':football:provider-minute-limit')) {
                return $this->result([], 'Límite por minuto de API-Football alcanzado.');
            }
            if (! $this->reserve($provider, $this->sportsQuotaCeiling($provider, $purpose), minuteLimit: $provider === 'football' ? 10 : null)) {
                if ($provider === 'football' && $this->sportsQuotaAvailable($provider, $purpose) && RateLimiter::tooManyAttempts(config('pixelstats.cache_namespace').':football:minute', 10)) {
                    return $this->result([], 'Límite por minuto de API-Football alcanzado.');
                }

                return $this->result([], $this->quotaSnapshot($provider)['remaining'] > 0
                    ? 'Cuota de API-Sports reservada para calendario y cierre.'
                    : 'Cuota diaria de API-Sports agotada.');
            }

            try {
                $response = $this->http()->withHeaders(['x-apisports-key' => config("pixelstats.$provider.key")])
                    ->connectTimeout(5)->timeout(20)->get(config("pixelstats.$provider.url").'/'.$endpoint, $query);
            } catch (ConnectionException) {
                return $this->result([], 'API-Sports no está disponible temporalmente.');
            }

            $remaining = $response->header('x-ratelimit-requests-remaining');
            if (is_numeric($remaining)) {
                $this->recordSportsUsage($provider, (int) $remaining);
            }

            if ($response->status() === 429) {
                if ($provider === 'sports' || (is_numeric($remaining) && (int) $remaining === 0)) {
                    $this->recordSportsUsage($provider, 0);
                } else {
                    Cache::put(config('pixelstats.cache_namespace').':football:provider-minute-limit', true, now()->addMinute());

                    return $this->result([], 'Límite por minuto de API-Football alcanzado.');
                }

                return $this->result([], 'Cuota de API-Sports agotada temporalmente.');
            }

            $body = $response->json();
            if (! $response->successful() || ! is_array($body)) {
                return $this->result([], 'API-Sports no pudo devolver los datos.');
            }
            if (! empty($body['errors'])) {
                return $this->result([], isset($body['errors']['plan'])
                    ? 'Información restringida por el plan de API-Sports.'
                    : 'Datos no disponibles en API-Sports.');
            }

            return $this->result(is_array($body['response'] ?? null) ? $body['response'] : []);
        }, $forceRefresh, $endpoint);
    }

    /** @return array{data: array, error: ?string, fetched_at: string} */
    public function search(string $query, ?string $beforeDate = null): array
    {
        return $this->cached('tavily:'.hash('sha256', $query.($beforeDate ? '|'.$beforeDate : '')), 180, function () use ($query, $beforeDate): array {
            if (! config('pixelstats.tavily.key') || ! $this->reserve('tavily', config('pixelstats.tavily.monthly_limit'), true)) {
                return $this->result([], 'Búsqueda web sin configurar o cuota mensual agotada.');
            }

            try {
                $filters = $beforeDate ? ['end_date' => $beforeDate, 'include_published_date' => true, 'filter_by_published_date' => true] : [];
                $response = $this->http()->withToken(config('pixelstats.tavily.key'))
                    ->connectTimeout(5)->timeout(25)->post(config('pixelstats.tavily.url').'/search', [
                        'query' => $query, 'search_depth' => 'basic', 'max_results' => 5,
                        'include_answer' => false, 'include_raw_content' => false, ...$filters,
                    ]);
            } catch (ConnectionException) {
                return $this->result([], 'Tavily no está disponible temporalmente.');
            }

            if (! $response->successful()) {
                return $this->result([], 'Tavily no pudo completar la búsqueda.');
            }

            $results = collect($response->json('results', []))
                ->filter(fn ($row): bool => is_array($row) && filter_var($row['url'] ?? '', FILTER_VALIDATE_URL)
                    && in_array(parse_url($row['url'], PHP_URL_SCHEME), ['https', 'http'], true))
                ->filter(function (array $row) use ($beforeDate): bool {
                    if ($beforeDate === null) {
                        return true;
                    }
                    if (empty($row['published_date'])) {
                        return false;
                    }

                    try {
                        return CarbonImmutable::parse($row['published_date'])->utc()->toDateString() <= $beforeDate;
                    } catch (\Exception) {
                        return false;
                    }
                })->map(fn (array $row): array => [
                    'title' => mb_substr((string) ($row['title'] ?? 'Fuente web'), 0, 240),
                    'url' => $row['url'],
                    'content' => mb_substr((string) ($row['content'] ?? ''), 0, 2200),
                    'consulted_at' => now()->toIso8601String(),
                ])->values()->all();

            return $this->result($results);
        }, operation: 'search');
    }

    public function generate(string $instructions, array $context, array $schema): array
    {
        return app(PlatformMonitor::class)->provider('gemini', 'generate', fn (): array => $this->generateResponse($instructions, $context, $schema));
    }

    private function generateResponse(string $instructions, array $context, array $schema): array
    {
        if (! config('pixelstats.gemini.key') || ! $this->reserve('gemini', config('pixelstats.gemini.daily_limit'))) {
            throw new RuntimeException('Gemini sin configurar o cuota diaria agotada.');
        }

        try {
            $response = $this->http()->withHeaders(['x-goog-api-key' => config('pixelstats.gemini.key')])
                ->connectTimeout(5)->timeout(75)
                ->retry(3, fn (int $attempt): int => $attempt * 500, function (Throwable $exception, PendingRequest $request): bool {
                    $retryable = $exception instanceof ConnectionException
                        || ($exception instanceof RequestException
                            && in_array($exception->response->status(), [408, 429, 500, 502, 503, 504], true));

                    return $retryable && $this->reserve('gemini', config('pixelstats.gemini.daily_limit'));
                }, throw: false)->post(
                    config('pixelstats.gemini.url').'/models/'.config('pixelstats.gemini.model').':generateContent',
                    [
                        'systemInstruction' => ['parts' => [['text' => $instructions]]],
                        'contents' => [['role' => 'user', 'parts' => [['text' => json_encode($context, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]]]],
                        'generationConfig' => [
                            'responseMimeType' => 'application/json', 'responseJsonSchema' => $schema,
                            'maxOutputTokens' => 8192, 'temperature' => 0.2,
                        ],
                    ]
                );
        } catch (ConnectionException) {
            throw new RuntimeException('Gemini no está disponible temporalmente.');
        }

        if (! $response->successful()) {
            $message = (string) $response->json('error.message', '');
            $key = (string) config('pixelstats.gemini.key');
            Log::warning('Gemini rechazó el análisis de PixelStats.', [
                'status' => $response->status(),
                'message' => mb_substr($key !== '' ? str_replace($key, '[redacted]', $message) : $message, 0, 500),
            ]);
            throw new RuntimeException('Gemini no pudo generar el análisis.');
        }

        $parts = $response->json('candidates.0.content.parts', []);
        $text = collect($parts)->reject(fn ($part): bool => (bool) ($part['thought'] ?? false))->pluck('text')->implode('');
        $decoded = json_decode($text, true);

        if (! is_array($decoded) || $response->json('candidates.0.finishReason') !== 'STOP') {
            Log::warning('Gemini devolvió una respuesta incompleta.', ['finish_reason' => $response->json('candidates.0.finishReason')]);
            throw new RuntimeException('Respuesta incompleta de Gemini.');
        }

        return $decoded;
    }

    private function cached(string $name, int $minutes, callable $callback, bool $forceRefresh = false, string $operation = 'fetch'): array
    {
        $key = config('pixelstats.cache_namespace').':'.$name;
        $cached = Cache::get($key);
        if (! $forceRefresh && $this->isFresh($cached, $minutes)) {
            return $cached;
        }

        $lock = Cache::lock($key.':lock', 45);
        if ($forceRefresh) {
            $lock->block(30);
        } elseif (! $lock->get()) {
            return $cached ?? $this->result([], 'Información en actualización.');
        }

        try {
            $cached = Cache::get($key);
            if (! $forceRefresh && $this->isFresh($cached, $minutes)) {
                return $cached;
            }

            $fresh = app(PlatformMonitor::class)->provider(explode(':', $name, 2)[0], $operation, $callback);
            if (! self::sportsQuotaError($fresh['error'])) {
                Cache::put($key, $fresh, now()->addDays(2));
            }

            return $fresh;
        } finally {
            $lock->release();
        }
    }

    private function http(): PendingRequest
    {
        return Http::withOptions(['verify' => config('pixelstats.ca_bundle') ?: true]);
    }

    private function isFresh(?array $cached, int $minutes): bool
    {
        if ($cached === null || self::sportsQuotaError($cached['error'])) {
            return false;
        }

        if ($cached['error'] !== null) {
            $minutes = str_contains($cached['error'], 'restringida') || str_contains($cached['error'], 'Cuota')
                ? 360 : 15;
        }

        return Carbon::parse($cached['fetched_at'])->gt(now()->subMinutes($minutes));
    }

    private function result(array $data, ?string $error = null): array
    {
        return ['data' => $data, 'error' => $error, 'fetched_at' => now()->toIso8601String()];
    }

    private function quotaKey(string $provider, bool $monthly = false): string
    {
        return config('pixelstats.cache_namespace').':quota:'.$provider.':'.now('UTC')->format($monthly ? 'Y-m' : 'Y-m-d');
    }

    private function sportsQuotaCeiling(string $provider, string $purpose): int
    {
        $limit = (int) config("pixelstats.$provider.daily_limit");
        $closing = (int) floor($limit * config('pixelstats.closing_quota_percent') / 100);
        $calendar = (int) floor($limit * config('pixelstats.calendar_quota_percent') / 100);

        return max(0, match ($purpose) {
            'closing' => $limit,
            'calendar' => $limit - $closing,
            default => $limit - $closing - $calendar,
        });
    }

    public function sportsQuotaAvailable(string $provider, string $purpose = 'detail'): bool
    {
        $quota = $this->quotaSnapshot($provider);

        return $quota['configured'] && $quota['remaining'] > 0 && $quota['used'] < $this->sportsQuotaCeiling($provider, $purpose);
    }

    public static function sportsQuotaError(?string $error): bool
    {
        return in_array($error, [
            'Cuota de API-Sports reservada para calendario y cierre.', 'Cuota diaria de API-Sports agotada.',
            'Límite por minuto de API-Football alcanzado.', 'Cuota de API-Sports agotada temporalmente.',
        ], true);
    }

    private function reserve(string $provider, int $limit, bool $monthly = false, ?int $minuteLimit = null): bool
    {
        $key = $this->quotaKey($provider, $monthly);
        try {
            return Cache::lock($key.':lock', 10)->block(3, function () use ($key, $limit, $monthly, $provider, $minuteLimit): bool {
                $used = (int) Cache::get($key, 0);
                if ($used >= $limit) {
                    return false;
                }
                if ($minuteLimit !== null && ! RateLimiter::attempt(config('pixelstats.cache_namespace').':'.$provider.':minute', $minuteLimit, fn (): bool => true, 60)) {
                    return false;
                }

                Cache::put($key, $used + 1, $monthly ? now()->addMonths(2) : now()->addDays(2));

                return true;
            });
        } catch (LockTimeoutException) {
            return false;
        }
    }

    private function recordSportsUsage(string $provider, int $remaining): void
    {
        $key = $this->quotaKey($provider);
        try {
            Cache::lock($key.':lock', 10)->block(3, function () use ($provider, $key, $remaining): void {
                $limit = (int) config("pixelstats.$provider.daily_limit");
                Cache::put($key, max((int) Cache::get($key, 0), $limit - max(0, $remaining)), now()->addDays(2));
                Cache::put($key.':remaining', max(0, $remaining), now()->addDays(2));
            });
        } catch (LockTimeoutException) {
            return;
        }
    }

    public function quotaSnapshot(string $provider): array
    {
        $monthly = $provider === 'tavily';
        $limit = config('pixelstats.'.$provider.'.'.($monthly ? 'monthly_limit' : 'daily_limit'));
        $key = $this->quotaKey($provider, $monthly);
        $used = $limit === null ? null : (int) Cache::get($key, 0);
        $reported = in_array($provider, ['sports', 'football'], true) ? Cache::get($key.':remaining') : null;
        $remaining = $limit === null ? null : max(0, (int) $limit - $used);
        if (is_numeric($reported) && $remaining !== null) {
            $remaining = min($remaining, (int) $reported);
        }

        return [
            'provider' => $provider, 'configured' => $limit === null || filled(config('pixelstats.'.$provider.'.key')),
            'period' => $limit === null ? null : ($monthly ? 'monthly' : 'daily'),
            'limit' => $limit === null ? null : (int) $limit, 'used' => $used, 'remaining' => $remaining,
            'reported_remaining' => is_numeric($reported) ? (int) $reported : null,
            'tracked' => $limit !== null && Cache::has($key),
        ];
    }
}
