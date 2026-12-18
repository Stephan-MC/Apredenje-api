<?php

namespace App\Http\Requests;

use App\Models\Admin;
use Illuminate\Contracts\Validation\ValidationRule;

class StoreAdminRequest extends StoreUserRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Admin::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            //
        ]);
    }
}
