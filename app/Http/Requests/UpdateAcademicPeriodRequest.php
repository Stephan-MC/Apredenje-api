<?php

namespace App\Http\Requests;

use App\Models\AcademicPeriod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAcademicPeriodRequest extends FormRequest
{
    public function authorize(): bool
    {
        $academicPeriod = $this->route('academic_period');

        return $academicPeriod ? ($this->user()?->can('update', $academicPeriod) ?? false) : false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var AcademicPeriod|null $academicPeriod */
        $academicPeriod = $this->route('academic_period');

        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                Rule::unique('academic_periods', 'name')->ignore($academicPeriod?->id),
            ],
            'start_date' => array_values(array_filter([
                'sometimes',
                'required',
                'date',
                ! $this->has('end_date') && $academicPeriod?->end_date
                    ? 'before:'.$academicPeriod->end_date->toDateString()
                    : null,
            ])),
            'end_date' => array_values(array_filter([
                'sometimes',
                'required',
                'date',
                $this->has('start_date')
                    ? 'after:start_date'
                    : ($academicPeriod?->start_date ? 'after:'.$academicPeriod->start_date->toDateString() : null),
            ])),
        ];
    }
}
