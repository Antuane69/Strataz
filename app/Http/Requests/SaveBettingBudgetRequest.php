<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SaveBettingBudgetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'month' => ['required', 'date_format:Y-m'],
            'amount' => ['present', 'nullable', 'numeric', 'regex:/^\d{1,8}(?:\.\d{1,2})?$/D', 'min:0.01'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $year = (int) substr($this->input('month'), 0, 4);
            if ($year < 1900 || $year > now($this->session()->get('pixelstats.timezone', $this->session()->get('strataz.timezone', 'UTC')))->year) {
                $validator->errors()->add('month', 'Selecciona un mes del año actual o anterior.');
            }
        }];
    }

    public function attributes(): array
    {
        return ['month' => 'mes', 'amount' => 'presupuesto'];
    }
}
