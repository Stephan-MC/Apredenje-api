<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTraineeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $trainee = $this->route('trainee');

        return $trainee ? ($this->user()?->can('update', $trainee) ?? false) : false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $trainee = $this->route('trainee');
        $traineeId = is_object($trainee) ? $trainee->id : $trainee;

        return [
            'first_name' => ['sometimes', 'required', 'string', 'max:255'],
            'last_name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($traineeId)],
            'current_password' => [
                Rule::excludeIf( fn (): bool => $this->user()->isA('super-admin', 'admin') || blank($this->input('current_password'))),
                'required',
                'required_with_all:password,password_confirmation',
                'current_password',
            ],
            'password' => [
                Rule::excludeIf(fn () => blank($this->input('current_password'))),
                'required',
                'string',
                'min:8',
                Rule::when(blank($this->input('current_password')), 'confirmed'),
                'required_with:current_password'
            ],
            'password_confirmation' => ['same:password']
        ];
    }
}
