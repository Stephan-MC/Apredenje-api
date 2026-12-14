<?php

namespace App\Http\Requests;

use App\Models\Student;
use App\Models\Trainee;
use App\Models\Training;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateTrainingTraineeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $training = $this->route('training');
        $trainee = $this->route('trainee');

        if (! $training instanceof Training || ! $trainee instanceof Trainee) {
            return false;
        }

        $student = $trainee->pivot instanceof Student
            ? $trainee->pivot
            : $training->students()->where('trainee_id', $trainee->id)->first();

        return $student ? ($this->user()?->can('update', $student) ?? false) : false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'current_academic_period_id' => ['sometimes', 'nullable', 'ulid', 'exists:academic_periods,id'],
            'academic_period_id' => ['sometimes', 'required', 'ulid', 'exists:academic_periods,id'],
            'fee' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'fee_reason' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
