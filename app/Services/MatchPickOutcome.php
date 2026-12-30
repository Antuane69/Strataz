<?php

namespace App\Services;

use Illuminate\Support\Collection;

class MatchPickOutcome
{
    /** @return array{status: string, total: int, won: int, lost: int, push: int, void: int}|null */
    public static function summarize(?Collection $picks): ?array
    {
        if ($picks === null || $picks->isEmpty()) {
            return null;
        }

        $counts = $picks->countBy('result');
        $total = $picks->count();
        $won = $counts->get('won', 0);
        $lost = $counts->get('lost', 0);
        $push = $counts->get('push', 0);
        $void = $counts->get('void', 0);

        if ($won + $lost + $push + $void !== $total) {
            return null;
        }

        $status = match (true) {
            $won === $total => 'all_won',
            $lost === $total => 'all_lost',
            $won > 0 => 'partial',
            default => null,
        };

        return $status === null ? null : [
            'status' => $status, 'total' => $total, 'won' => $won, 'lost' => $lost, 'push' => $push, 'void' => $void,
        ];
    }
}
