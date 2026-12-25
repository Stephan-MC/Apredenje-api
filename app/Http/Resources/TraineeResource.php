<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property-read \App\Models\Trainee $resource
 */
class TraineeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'first_name' => $this->resource->first_name,
            'last_name' => $this->last_name,
            'email' => $this->when($request->user()?->isA('admin', 'super-admin') || $request->user()->id === $this->resource->id, $this->email),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'enrollments' => EnrollmentResource::collection($this->whenLoaded('enrollments')),
            'registration' => RegistrationResource::make($this->whenLoaded('registration')),
        ];
    }
}
