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
        $canCollect = $request->user()->hasAnyRole(['mesero', 'gerente', 'administrador']);
        $products = $request->user()->hasRole('administrador') ? $this->resource['products'] : $this->resource['products']->where('orderable', true)->values();

        return ['tables' => DiningTableResource::collection($this->resource['tables']), 'tickets' => TicketResource::collection($this->resource['tickets']), 'products' => ProductResource::collection($products), 'installments' => $this->when($canCollect, $this->resource['installments']), 'shiftId' => $this->when($canCollect, $this->resource['shiftId']), 'payroll' => $this->when(isset($this->resource['payroll']), fn () => $this->resource['payroll'])];
    }
}
