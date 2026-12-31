<?php

namespace App\Http\Requests;

use App\Services\PortfolioRecommendationService;

class StoreRecommendationBetRequest extends SavePersonalBetRequest
{
    private array $recommendation;

    protected function prepareForValidation(): void
    {
        $this->recommendation = app(PortfolioRecommendationService::class)->resolve(
            (string) $this->route('league'), (int) $this->route('pick'),
        );
        $this->merge([
            'sport' => $this->recommendation['sport'], 'type' => $this->recommendation['type'],
            'description' => $this->recommendation['description'], 'status' => 'pending',
            'return_amount' => null, 'settled_date' => null,
        ]);
    }

    public function recommendation(): array
    {
        return $this->recommendation;
    }
}
