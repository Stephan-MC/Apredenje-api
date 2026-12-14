<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAdminRequest extends FormRequest
{
    public function authorize(): bool
    {
        $admin = $this->route('admin');

        return $admin ? ($this->user()?->can('update', $admin) ?? false) : false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $admin = $this->route('admin');
        $adminId = is_object($admin) ? $admin->id : $admin;

        return [
            'first_name' => ['sometimes', 'required', 'string', 'max:255'],
            'last_name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($adminId)],
            'current_password' => [
                'sometimes',
                Rule::excludeIf( fn (): bool => $this->user()->isA('super-admin')),
                'required_with_all:password,password_confirmation',
                'current_password',
            ],
            'password' => [
                'sometimes',
                'string',
                'min:8',
                'confirmed',
                'required_with:current_password'
            ],
            'password_confirmation' => ['same:password']
        ];
    }
}
