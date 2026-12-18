<?php

namespace App\Http\Requests;

use App\Models\Enrollment;
use App\Models\Trainee;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateTraineeEnrollmentRequest extends FormRequest
{
    public function authorize(): Response|bool
    {
        $enrollment = $this->route('enrollment');

        if (! $enrollment instanceof Enrollment || ! $this->user()) {
            return false;
        }

        return Gate::forUser($this->user())->inspect('update', $enrollment);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $trainee = $this->route('trainee');
        $enrollment = $this->route('enrollment');

        $traineeId = $trainee instanceof Trainee ? $trainee->id : $trainee;
        $enrollmentId = $enrollment instanceof Enrollment ? $enrollment->id : $enrollment;

        $effectiveTrainingId = $this->input(
            'training_id',
            $enrollment instanceof Enrollment ? $enrollment->training_id : null,
        );
        $effectiveAcademicPeriodId = $this->input(
            'academic_period_id',
            $enrollment instanceof Enrollment ? $enrollment->academic_period_id : null,
        );

        return [
            'training_id' => [
                'sometimes',
                'required',
                'ulid',
                'exists:trainings,id',
                Rule::unique('enrollments', 'training_id')
                    ->where('trainee_id', $traineeId)
                    ->where('academic_period_id', $effectiveAcademicPeriodId)
                    ->ignore($enrollmentId),
            ],
            'academic_period_id' => [
                'sometimes',
                'required',
                'ulid',
                'exists:academic_periods,id',
                Rule::unique('enrollments', 'academic_period_id')
                    ->where('trainee_id', $traineeId)
                    ->where('training_id', $effectiveTrainingId)
                    ->ignore($enrollmentId),
            ],
            'fee' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'fee_reason' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('fee') || ! $this->filled('fee')) {
                    return;
                }

                $enrollment = $this->route('enrollment');

                if (! $enrollment instanceof Enrollment) {
                    return;
                }

                $totalPaid = round((float) $enrollment->payments()->sum('amount'), 2);
                $submittedFee = round((float) $this->input('fee'), 2);

                if ($submittedFee < $totalPaid) {
                    $validator->errors()->add(
                        'fee',
                        "The fee cannot be less than the total amount already paid ({$totalPaid}).",
                    );
                }
            },
        ];
    }
}
