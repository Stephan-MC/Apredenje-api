<?php

namespace App\Http\Requests;

use App\Models\Setting;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $setting = $this->route('setting');

        return $setting ? ($this->user()?->can('update', $setting) ?? false) : false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $setting = $this->route('setting');
        $key = $setting instanceof Setting ? $setting->key : $setting;

        $valueRules = match ($key) {
            'registration_fee' => ['required', 'numeric', 'min:0'],
            default => ['nullable', 'string'],
        };

        return [
            'value' => $valueRules,
        ];
    }
}
