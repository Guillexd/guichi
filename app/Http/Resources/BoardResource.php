<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BoardResource extends JsonResource
{
    public static $wrap = null;

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = $this->resource;
        if (isset($data['tables'])) {
            $tables = $request->user()->hasRole('administrador') ? $data['tables'] : $data['tables']->where('status', 'active')->values();
            $data['tables'] = DiningTableResource::collection($tables);
            $data['tickets'] = TicketResource::collection($data['tickets']);
        }
        if (isset($data['products'])) {
            $products = $request->user()->hasRole('administrador') ? $data['products'] : $data['products']->where('orderable', true)->values();
            $data['products'] = ProductResource::collection($products);
        }

        return $data;
    }
}
