<?php

namespace App\Http\Resources;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property-read Payment $resource
 */
class RegistrationResource extends JsonResource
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
            'registrar_id' => $this->when($request->user()->isA('super-admin', 'admin'), $this->resource->registrar_id),
            'registrar' => $this->when($request->user()->isA('super-admin', 'admin'), StaffResource::make($this->whenLoaded('registrar'))),
            'amount' => $this->resource->amount,
            'created_at' => $this->resource->created_at,
            'updated_at' => $this->resource->updated_at,
        ];
    }
}
