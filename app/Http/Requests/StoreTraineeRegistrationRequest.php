<?php

namespace App\Http\Requests;

use App\Models\Registration;
use App\Models\Trainee;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTraineeRegistrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Registration::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $trainee = $this->route('trainee');
        $traineeId = $trainee instanceof Trainee ? $trainee->id : $trainee;

        return [
            'training_id' => [
                'required',
                'ulid',
                'exists:trainings,id',
                Rule::unique('registrations', 'training_id')
                    ->where('trainee_id', $traineeId)
                    ->where('academic_period_id', $this->input('academic_period_id')),
            ],
            'academic_period_id' => ['required', 'ulid', 'exists:academic_periods,id'],
            'fee' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'fee_reason' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
