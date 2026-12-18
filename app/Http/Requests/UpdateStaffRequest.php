<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;

class UpdateStaffRequest extends UpdateUserRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            //
        ]);
    }

    protected function routeParameter(): string
    {
        return 'staff';
    }
}
