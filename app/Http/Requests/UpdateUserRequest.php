<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->targetUser();

        return $user ? ($this->user()?->can('update', $user) ?? false) : false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['sometimes', 'required', 'string', 'max:255'],
            'last_name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->targetUserId())],
            'current_password' => [
                'sometimes',
                Rule::excludeIf(fn (): bool => $this->user()?->isA('super-admin') ?? false),
                'required_with_all:password,password_confirmation',
                'current_password',
            ],
            'password' => [
                'sometimes',
                'string',
                'min:8',
                'confirmed',
                'required_with:current_password',
            ],
            'password_confirmation' => ['same:password'],
        ];
    }

    protected function routeParameter(): string
    {
        return 'user';
    }

    protected function targetUser(): mixed
    {
        return $this->route($this->routeParameter());
    }

    protected function targetUserId(): mixed
    {
        $user = $this->targetUser();

        return is_object($user) ? $user->id : $user;
    }
}
