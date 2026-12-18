<?php

namespace App\Http\Requests;

use App\Models\Registration;
use App\Models\Trainee;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateTraineeRegistrationRequest extends FormRequest
{
    public function authorize(): Response|bool
    {
        $registration = $this->route('registration');

        if (! $registration instanceof Registration || ! $this->user()) {
            return false;
        }

        return Gate::forUser($this->user())->inspect('update', $registration);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $trainee = $this->route('trainee');
        $registration = $this->route('registration');

        $traineeId = $trainee instanceof Trainee ? $trainee->id : $trainee;
        $registrationId = $registration instanceof Registration ? $registration->id : $registration;

        $effectiveTrainingId = $this->input(
            'training_id',
            $registration instanceof Registration ? $registration->training_id : null,
        );
        $effectiveAcademicPeriodId = $this->input(
            'academic_period_id',
            $registration instanceof Registration ? $registration->academic_period_id : null,
        );

        return [
            'training_id' => [
                'sometimes',
                'required',
                'ulid',
                'exists:trainings,id',
                Rule::unique('registrations', 'training_id')
                    ->where('trainee_id', $traineeId)
                    ->where('academic_period_id', $effectiveAcademicPeriodId)
                    ->ignore($registrationId),
            ],
            'academic_period_id' => [
                'sometimes',
                'required',
                'ulid',
                'exists:academic_periods,id',
                Rule::unique('registrations', 'academic_period_id')
                    ->where('trainee_id', $traineeId)
                    ->where('training_id', $effectiveTrainingId)
                    ->ignore($registrationId),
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

                $registration = $this->route('registration');

                if (! $registration instanceof Registration) {
                    return;
                }

                $totalPaid = round((float) $registration->payments()->sum('amount'), 2);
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
