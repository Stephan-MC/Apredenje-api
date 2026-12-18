<?php

namespace App\Http\Requests;

use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\Trainee;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StorePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Payment::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'payable_type' => ['required', 'string', Rule::in(['trainee', 'enrollment'])],
            'payable_id' => ['required', 'ulid'],
            'amount' => ['required', 'numeric', 'gt:0'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['payable_type', 'payable_id'])) {
                    return;
                }

                $type = $this->input('payable_type');
                $id = $this->input('payable_id');

                $exists = match ($type) {
                    'trainee' => Trainee::query()->whereKey($id)->exists(),
                    'enrollment' => Enrollment::query()->whereKey($id)->exists(),
                    default => false,
                };

                if (! $exists) {
                    $validator->errors()->add('payable_id', "The selected {$type} does not exist.");
                }
            },
        ];
    }
}
