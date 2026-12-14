<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'category' => $this->category, 'price' => $this->price, 'available' => $this->available, 'recipe' => $this->when($request->user()?->hasRole('administrador'), fn () => $this->recipe->map(fn ($r) => ['ingredient_id' => $r->ingredient_id, 'name' => $r->name, 'quantity' => $r->quantity, 'unit' => $r->unit]))];
    }
}
