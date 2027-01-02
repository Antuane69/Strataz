<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Throwable;

class PlatformMonitor
{
    public function record(
        string $category,
        string $source,
        string $operation,
        string $status,
        ?string $message = null,
        ?int $duration = null,
        ?int $matchId = null,
        ?int $actorId = null,
    ): void {
        try {
            DB::table('platform_operation_events')->insert([
                'category' => $category, 'source' => $source, 'operation' => $operation,
                'status' => $status, 'message' => $message === null ? null : mb_substr($message, 0, 255),
                'duration_ms' => $duration, 'match_id' => $matchId, 'actor_id' => $actorId,
                'occurred_at' => now('UTC'),
            ]);
        } catch (Throwable) {
            // Monitoring must not interrupt data collection or settlement.
        }
    }

    public function provider(string $source, string $operation, callable $callback): mixed
    {
        $start = hrtime(true);
        try {
            $result = $callback();
            $error = is_array($result) && isset($result['fetched_at']) && array_key_exists('data', $result) ? ($result['error'] ?? null) : null;
            $message = is_string($error) ? $this->safeFailure($error) : null;
            $this->record('provider', $source, $operation, $this->providerStatus($message), $message, $this->elapsed($start));

            return $result;
        } catch (Throwable $exception) {
            $message = $exception instanceof \RuntimeException ? $this->safeFailure($exception->getMessage()) : 'La operación no pudo completarse.';
            $this->record('provider', $source, $operation, $this->providerStatus($message), $message, $this->elapsed($start));

            throw $exception;
        }
    }

    public function analysis(string $sport, int $matchId, callable $callback): mixed
    {
        $start = hrtime(true);
        try {
            $analysis = $callback();
            if ($analysis !== null) {
                $this->record('analysis', $sport, 'generate', 'success', 'Análisis publicado.', $this->elapsed($start), $matchId);
            }

            return $analysis;
        } catch (Throwable $exception) {
            $this->record('analysis', $sport, 'generate', 'error', 'La generación o validación del análisis falló.', $this->elapsed($start), $matchId);

            throw $exception;
        }
    }

    public function calendar(string $sport, string $operation, int $total, int $failed, int $start): void
    {
        $this->record('calendar', $sport, $operation, $failed === 0 ? 'success' : ($failed === $total ? 'error' : 'partial'),
            ($total - $failed).' de '.$total.' fechas sincronizadas.', $this->elapsed($start));
    }

    private function elapsed(int $start): int
    {
        return (int) round((hrtime(true) - $start) / 1_000_000);
    }

    private function providerStatus(mixed $error): string
    {
        if ($error === null) {
            return 'success';
        }
        $message = mb_strtolower((string) $error);

        return match (true) {
            str_contains($message, 'sin configurar') || str_contains($message, 'cuota') || str_contains($message, 'límite') => 'limited',
            str_contains($message, 'restringida') => 'restricted',
            default => 'error',
        };
    }

    private function safeFailure(string $message): string
    {
        return match ($message) {
            'Gemini sin configurar o cuota diaria agotada.', 'Gemini no está disponible temporalmente.',
            'Gemini no pudo generar el análisis.', 'Respuesta incompleta de Gemini.',
            'API-Sports sin configurar.', 'Límite por minuto de API-Football alcanzado.',
            'Cuota diaria de API-Sports agotada.', 'Cuota de API-Sports reservada para calendario y cierre.', 'API-Sports no está disponible temporalmente.',
            'Cuota de API-Sports agotada temporalmente.', 'API-Sports no pudo devolver los datos.',
            'Información restringida por el plan de API-Sports.', 'Datos no disponibles en API-Sports.',
            'Pronóstico meteorológico temporalmente no disponible.', 'Pronóstico meteorológico no disponible.',
            'Búsqueda web sin configurar o cuota mensual agotada.', 'Tavily no está disponible temporalmente.',
            'Tavily no pudo completar la búsqueda.' => $message,
            default => 'La operación no pudo completarse.',
        };
    }
}
