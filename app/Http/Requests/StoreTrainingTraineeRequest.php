<?php

namespace App\Http\Requests;

use App\Models\Enrollment;
use App\Models\Training;
use App\Rules\TraineeExists;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTrainingTraineeRequest extends FormRequest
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
        $training = $this->route('training');
        $trainingId = $training instanceof Training ? $training->id : $training;

        return [
            'trainee_id' => [
                'required',
                'ulid',
                new TraineeExists,
                Rule::unique('enrollments', 'trainee_id')
                    ->where('training_id', $trainingId)
                    ->where('academic_period_id', $this->input('academic_period_id')),
            ],
            'academic_period_id' => ['required', 'ulid', 'exists:academic_periods,id'],
            'fee' => ['sometimes', 'required_with:fee_reason', 'numeric', 'lte:' . $training->fee],
            'fee_reason' => ['sometimes', 'nullable', 'string', 'max:255', 'required_with:fee'],
        ];
    }
}
