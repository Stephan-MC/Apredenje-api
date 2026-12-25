<?php

namespace App\Http\Requests;

use App\Models\Enrollment;
use App\Models\Trainee;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTraineeEnrollmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Enrollment::class) ?? false;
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
                Rule::unique('enrollments', 'training_id')
                    ->where('trainee_id', $traineeId)
                    ->where('academic_period_id', $this->input('academic_period_id')),
            ],
            'academic_period_id' => ['required', 'ulid', 'exists:academic_periods,id'],
            'fee' => ['sometimes', 'required_with:fee_reason', 'numeric', 'min:0'],
            'fee_reason' => ['sometimes', 'nullable', 'string', 'max:255', 'required_with:fee'],

        ];
    }
}
