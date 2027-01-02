<?php

namespace App\Http\Requests;

use App\Models\PersonalBet;
use App\Services\PortfolioService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SavePersonalBetRequest extends FormRequest
{
    public function authorize(): bool
    {
        $bet = $this->route('bet');

        return $this->user() !== null && ($bet === null || $bet->user_id === $this->user()->id);
    }

    public function rules(): array
    {
        $today = now($this->session()->get('pixelstats.timezone', $this->session()->get('strataz.timezone', 'UTC')))->toDateString();
        $amount = ['numeric', 'regex:/^\d{1,8}(?:\.\d{1,2})?$/D'];

        return [
            'client_id' => [$this->route('bet') === null ? 'required' : 'nullable', 'uuid'],
            'bet_date' => ['required', 'date_format:Y-m-d'],
            'sport' => ['required', Rule::in(array_keys(PersonalBet::SPORTS))],
            'type' => ['required', Rule::in(array_keys(PersonalBet::TYPES))],
            'description' => ['required', 'string', 'max:1000'],
            'stake' => ['required', ...$amount, 'min:0.01'],
            'odds' => ['nullable', 'numeric', 'regex:/^\d{1,6}(?:\.\d{1,2})?$/D', 'min:1.01'],
            'placed_bookmaker' => ['nullable', 'string', 'max:128'],
            'status' => ['required', Rule::in(array_keys(PersonalBet::STATUSES))],
            'return_amount' => ['nullable', 'required_unless:status,pending', 'prohibited_if:status,pending', ...$amount, 'min:0'],
            'settled_date' => ['nullable', 'required_unless:status,pending', 'prohibited_if:status,pending', 'date_format:Y-m-d', 'after_or_equal:bet_date', 'before_or_equal:'.$today],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $bet = $this->route('bet');
            if ($bet?->recommendation_snapshot !== null) {
                foreach (['sport', 'type'] as $field) {
                    if ($this->input($field) !== $bet->recommendation_snapshot[$field]) {
                        $validator->errors()->add($field, 'Este campo pertenece a la recomendación original de PixelStats.');
                    }
                }
            }
            if ($bet?->custom_parlay_snapshot !== null) {
                foreach (['sport', 'type'] as $field) {
                    if ($this->input($field) !== $bet->$field) {
                        $validator->errors()->add($field, 'Este campo pertenece a la combinación guardada.');
                    }
                }
            }
            $year = now($this->session()->get('pixelstats.timezone', $this->session()->get('strataz.timezone', 'UTC')))->year;
            $betYear = (int) substr($this->input('bet_date'), 0, 4);
            $previousDate = now($this->session()->get('pixelstats.timezone', $this->session()->get('strataz.timezone', 'UTC')))->subDay()->toDateString();
            $isPreviousDate = $bet === null && $this->input('bet_date') === $previousDate;
            if ($betYear !== $year && ($bet === null || $betYear !== $bet->bet_date->year) && ! $isPreviousDate) {
                $validator->errors()->add('bet_date', 'Las apuestas nuevas deben ser del año en curso o del día anterior.');
            }

            if ($this->input('status') === 'pending') {
                return;
            }

            $stake = PortfolioService::toCents($this->input('stake'));
            $returned = PortfolioService::toCents($this->input('return_amount'));
            $roundedEqual = ($bet?->recommendation_snapshot !== null || $bet?->custom_parlay_snapshot !== null) && $returned === $stake
                && PortfolioService::grossReturnCents($stake, $this->input('odds')) === $stake;
            $message = match ($this->input('status')) {
                'won' => $returned <= $stake && ! $roundedEqual ? 'El retorno de una apuesta ganada debe superar la cantidad apostada.' : null,
                'lost' => $returned !== 0 ? 'Una apuesta perdida debe tener un retorno de cero.' : null,
                'void' => $returned !== $stake ? 'Una apuesta anulada devuelve la cantidad apostada.' : null,
                default => null,
            };
            if ($message) {
                $validator->errors()->add('return_amount', $message);
            }
        }];
    }

    public function attributes(): array
    {
        return [
            'bet_date' => 'fecha de apuesta', 'sport' => 'deporte', 'type' => 'tipo de apuesta',
            'description' => 'descripción', 'stake' => 'cantidad apostada', 'odds' => 'cuota',
            'placed_bookmaker' => 'casa de apuestas',
            'status' => 'estado', 'return_amount' => 'retorno', 'settled_date' => 'fecha de liquidación',
        ];
    }

    public function betAttributes(): array
    {
        $data = $this->validated();

        return [
            'bet_date' => $data['bet_date'],
            'sport' => $data['sport'],
            'type' => $data['type'],
            'description' => $data['description'],
            'stake_cents' => PortfolioService::toCents($data['stake']),
            'odds' => $data['odds'] ?? null,
            ...(array_key_exists('placed_bookmaker', $data) ? ['placed_bookmaker' => filled($data['placed_bookmaker']) ? trim($data['placed_bookmaker']) : null] : []),
            'status' => $data['status'],
            'return_cents' => $data['status'] === 'pending' ? null : PortfolioService::toCents($data['return_amount']),
            'settled_date' => $data['status'] === 'pending' ? null : $data['settled_date'],
        ];
    }
}
