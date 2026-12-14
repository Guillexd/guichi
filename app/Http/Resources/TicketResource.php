<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TicketResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'visit_id' => $this->visit_id, 'table_id' => $this->table_id, 'status' => $this->status, 'version' => $this->version, 'cook_id' => $this->cook_id, 'waiter_id' => $this->waiter_id, 'cook' => $this->cook, 'waiter' => $this->waiter, 'created_at' => $this->created_at, 'note' => $this->note, 'total' => $this->total, 'items' => $this->items->map(fn ($line) => ['product_id' => $line->product_id, 'name' => $line->name, 'category' => $line->category, 'quantity' => $line->quantity, 'price' => $line->price])];
    }
}
