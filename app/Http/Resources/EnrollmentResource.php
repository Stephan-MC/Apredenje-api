<?php

namespace App\Http\Resources;

use App\Models\Enrollment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property-read Enrollment $resource
 */
class EnrollmentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'trainee_id' => $this->resource->trainee_id,
            'trainee' => TraineeResource::make($this->whenLoaded('trainee')),
            'training_id' => $this->resource->training_id,
            'training' => TrainingResource::make($this->whenLoaded('training')),
            'academic_period_id' => $this->resource->academic_period_id,
            'academic_period' => AcademicPeriodResource::make($this->whenLoaded('academicPeriod')),
            'registrar_id' => $this->resource->registrar_id,
            'registrar' => StaffResource::make($this->whenLoaded('registrar')),
            'fee' => $this->resource->fee,
            'fee_reason' => $this->resource->fee_reason,
            'created_at' => $this->resource->created_at,
            'updated_at' => $this->resource->updated_at,
        ];
    }
}
