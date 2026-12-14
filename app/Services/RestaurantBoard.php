<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class RestaurantBoard
{
    public const CATALOG_KEY = 'restaurant:catalog:v2';

    public function snapshot(): array
    {
        $tables = DB::table('restaurant_tables as r')->leftJoin('visits as v', 'v.id', '=', 'r.visit_id')->orderBy('r.number')->get(['r.*', 'v.sent_to_register_at']);
        $tickets = DB::table('tickets as t')->join('users as w', 'w.id', '=', 't.waiter_id')->leftJoin('users as c', 'c.id', '=', 't.cook_id')->whereIn('t.visit_id', $tables->pluck('visit_id')->filter())->orderBy('t.id')->get(['t.*', 'w.name as waiter', 'c.name as cook']);
        $lines = DB::table('ticket_lines as l')->join('products as p', 'p.id', '=', 'l.product_id')->whereIn('ticket_id', $tickets->pluck('id'))->select('l.*')->selectRaw('COALESCE(l.product_name, p.name) as name, COALESCE(l.product_category, p.category) as category')->get()->groupBy('ticket_id');
        foreach ($tickets as $ticket) {
            $ticket->items = $lines->get($ticket->id, collect());
            $ticket->total = $ticket->items->sum(fn ($line) => $line->price * $line->quantity);
        }
        [$rows,$parts] = Cache::remember(self::CATALOG_KEY, now()->addMinutes(10), fn () => [
            DB::table('products as p')->leftJoin('menu_categories as c', 'c.id', '=', 'p.category_id')->orderByRaw('COALESCE(c.position, 100)')->orderBy('p.category')->orderBy('p.name')->get(['p.*'])->map(fn ($row) => (array) $row)->all(),
            DB::table('recipes as r')->join('ingredients as i', 'i.id', '=', 'r.ingredient_id')->get(['r.*', 'i.unit', 'i.name'])->map(fn ($row) => (array) $row)->all(),
        ]);
        $products = collect($rows)->map(fn ($row) => (object) $row);
        $recipes = collect($parts)->map(fn ($row) => (object) $row)->groupBy('product_id');
        $stock = DB::table('ingredients')->get(['id', 'stock', 'status'])->keyBy('id');
        $statuses = DB::table('products')->pluck('status', 'id');
        foreach ($products as $product) {
            $product->recipe = $recipes->get($product->id, collect());
            $product->status = $statuses->get($product->id, 'archived');
            $product->recipeReady = $product->recipe->isNotEmpty() && $product->recipe->every(fn ($r) => $stock->get($r->ingredient_id)?->status === 'active');
            $product->orderable = $product->status === 'active' && $product->recipeReady;
            $product->available = $product->orderable ? $product->recipe->map(fn ($r) => intdiv($stock[$r->ingredient_id]->stock, $r->quantity))->min() : 0;
        }

        $installments = DB::table('visit_installments as i')->join('cash_entries as e', 'e.id', '=', 'i.entry_id')->join('restaurant_tables as r', 'r.id', '=', 'i.table_id')->whereIn('i.visit_id', $tables->pluck('visit_id')->filter())->orderBy('e.id')->get(['i.visit_id', 'e.id', 'e.amount', 'e.created_at', 'r.number']);
        $shiftId = DB::table('register_state')->where('id', 1)->value('shift_id');

        return compact('tables', 'tickets', 'products', 'installments', 'shiftId');
    }
}
