<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentResource extends JsonResource
{
    /**
     * The resource instance.
     *
     * @var \App\Models\Payment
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
            'registration_id' => $this->resource->registration_id,
            'registrar_id' => $this->resource->registrar_id,
            'amount' => $this->resource->amount,
            'training' => new TrainingResource($this->whenLoaded('training')),
            'registration' => RegistrationResource::make($this->whenLoaded('registration')),
            'created_at' => $this->resource->created_at,
            'updated_at' => $this->resource->updated_at,
        ];
    }
}
