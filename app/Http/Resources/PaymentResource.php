<?php

namespace App\Http\Resources;

use App\Models\Enrollment;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentResource extends JsonResource
{
    /**
     * The resource instance.
     *
     * @var Payment
     */
    public $resource;

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'payable_type' => $this->resource->payable_type,
            'payable_id' => $this->resource->payable_id,
            'registrar_id' => $this->resource->registrar_id,
            'amount' => $this->resource->amount,
            'payable' => $this->whenLoaded('payable', function () {
                if ($this->resource->payable instanceof Enrollment) {
                    return EnrollmentResource::make($this->resource->payable);
                }

                return TraineeResource::make($this->resource->payable);
            }),
            'training' => $this->when(
                $this->resource->relationLoaded('payable')
                && $this->resource->payable instanceof Enrollment
                && $this->resource->payable->relationLoaded('training'),
                fn () => new TrainingResource($this->resource->payable->training),
            ),
            'created_at' => $this->resource->created_at,
            'updated_at' => $this->resource->updated_at,
        ];
    }
}
