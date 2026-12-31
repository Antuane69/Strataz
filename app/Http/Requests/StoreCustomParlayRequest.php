<?php

namespace App\Http\Requests;

use App\Services\ParlayEvaluationService;
use Illuminate\Foundation\Http\FormRequest;

class StoreCustomParlayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public static function evaluationRules(): array
    {
        return [
            'legs' => ['required', 'array', 'list', 'min:1', 'max:'.ParlayEvaluationService::MAX_LEGS],
            'legs.*' => ['required', 'array:league,match_id,selection_id'],
            'legs.*.league' => ['required', 'in:nfl,football'],
            'legs.*.match_id' => ['required', 'integer', 'min:1'],
            'legs.*.selection_id' => ['required', 'regex:/^[a-f0-9]{64}$/D'],
            'odds' => ['nullable', 'numeric', 'regex:/^\d{1,6}(?:\.\d{1,2})?$/D', 'min:1.01'],
        ];
    }

    public function rules(): array
    {
        return [...self::evaluationRules(),
            'client_id' => ['required', 'uuid'],
            'stake' => ['required', 'numeric', 'regex:/^\d{1,8}(?:\.\d{1,2})?$/D', 'min:0.01'],
            'placed_bookmaker' => ['nullable', 'string', 'max:128'],
        ];
    }
}
