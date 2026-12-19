<?php

namespace App\Http\Requests;

use App\Models\Enrollment;
use App\Models\Payment;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreEnrollmentPaymentRequest extends FormRequest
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
                if ($validator->errors()->has('amount')) {
                    return;
                }

                $enrollment = $this->route('enrollment');

                if (! $enrollment instanceof Enrollment || $enrollment->fee === null) {
                    return;
                }

                $paid = round((float) $enrollment->payments()->sum('amount'), 2);
                $fee = round((float) $enrollment->fee, 2);
                $amount = round((float) $this->input('amount'), 2);

                if ($paid >= $fee) {
                    $validator->errors()->add('amount', 'The current enrollment has completed all payments');

                    return;
                }

                if ($paid + $amount > $fee) {
                    $remaining = $fee - $paid;
                    $validator->errors()->add('amount', "The current enrollment is required to pay only {$remaining} to complete fees");
                }
            },
        ];
    }
}
