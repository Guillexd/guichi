<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DiningTableResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'number' => $this->number, 'seats' => $this->seats, 'zone' => $this->zone, 'status' => $this->status, 'visit_id' => $this->visit_id, 'last_paid_at' => $this->last_paid_at, 'sent_to_register_at' => $this->resource->sent_to_register_at ?? null];
    }
}
