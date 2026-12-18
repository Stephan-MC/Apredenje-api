<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property-read \App\Models\Training $resource
 */
class TraineeTrainingPaymentsResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $payments = $this->resource->payments;

        return [
            'training' => new TrainingResource($this->resource),
            'total_paid' => (float) $payments->sum('amount'),
            'payments_count' => $payments->count(),
            'payments' => PaymentResource::collection($payments),
        ];
    }
}
