<?php

namespace App\Http\Requests;

use App\Models\Trainee;
use Illuminate\Contracts\Validation\ValidationRule;

class StoreTraineeRequest extends StoreUserRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Trainee::class) ?? false;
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
