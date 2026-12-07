<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $session = $this->route('session');

        return $session ? ($this->user()?->can('update', $session) ?? false) : false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'training_id' => ['sometimes', 'required', 'string', 'exists:trainings,id', Rule::prohibitedIf(fn () => $this->user()->isNotA('admin', 'super-admin'))],
            'academic_period_id' => ['sometimes', 'required', 'string', 'exists:academic_periods,id', Rule::prohibitedIf(fn () => $this->user()->isNotA('admin', 'super-admin'))],
            'time' => ['sometimes', 'required', 'date'],
            'duration' => ['sometimes', 'required', 'integer', 'min:1'],
        ];
    }
}
