<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class UpdateTrainerRequest extends UpdateUserRequest
{
    public function authorize(): bool
    {
        $trainer = $this->route('trainer');

        return $trainer ? ($this->user()?->can('update', $trainer) ?? false) : false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'current_password' => [
                Rule::excludeIf(fn (): bool => ($this->user()?->isA('super-admin', 'admin') ?? false) || blank($this->input('current_password'))),
                'required',
                'required_with_all:password,password_confirmation',
                'current_password',
            ],
            'password' => [
                Rule::excludeIf(fn (): bool => blank($this->input('current_password'))),
                'required',
                'string',
                'min:8',
                Rule::when(blank($this->input('current_password')), 'confirmed'),
                'required_with:current_password',
            ],
            'password_confirmation' => ['same:password'],
        ]);
    }


    protected function routeParameter(): string
    {
        return 'trainer';
    }
}
