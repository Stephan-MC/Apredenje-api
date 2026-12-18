<?php

namespace App\Http\Requests;

use App\Models\Registration;
use App\Models\Trainee;
use App\Models\Training;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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
            'registration_fee' => ['required', 'numeric', 'min:0'],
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
                if ($validator->errors()->hasAny(['training_id', 'registration_fee'])) {
                    return;
                }

                $training = Training::find($this->input('training_id'));

                if (! $training instanceof Training) {
                    return;
                }

                $submitted = round((float) $this->input('registration_fee'), 2);
                $expected = round((float) $training->registration_fee, 2);

                if ($submitted !== $expected) {
                    $validator->errors()->add(
                        'registration_fee',
                        "The registration fee must equal the training's registration fee ({$expected}).",
                    );
                }
            },
        ];
    }
}
