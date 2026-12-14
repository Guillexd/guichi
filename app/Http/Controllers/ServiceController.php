<?php

namespace App\Http\Controllers;

use App\Http\Resources\BoardResource;
use App\Http\Resources\DiningTableResource;
use App\Services\CashRegister;
use App\Services\DiningRoom;
use App\Services\RestaurantBoard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ServiceController extends Controller
{
    public function __construct(private DiningRoom $room) {}

    public function board(RestaurantBoard $board): BoardResource
    {
        return new BoardResource($board->snapshot());
    }

    public function addTable(Request $request): DiningTableResource
    {
        $data = $request->validate(['number' => 'required|integer|between:1,9999|unique:restaurant_tables', 'seats' => 'required|integer|between:1,100', 'zone' => 'required|string|max:60']);
        $id = DB::table('restaurant_tables')->insertGetId($data);

        return new DiningTableResource(DB::table('restaurant_tables')->find($id));
    }

    public function open(Request $request): array
    {
        $data = $request->validate(['tables' => 'required|array|min:1|max:100', 'tables.*' => 'required|integer|distinct|exists:restaurant_tables,id']);

        return ['id' => $this->room->open($data['tables'], $request->user()->id)];
    }

    public function join(Request $request, int $visit): array
    {
        $data = $request->validate(['table_id' => 'required|integer', 'other_visit' => 'present|nullable|integer']);
        $this->room->join($visit, $data['table_id'], isset($data['other_visit']) ? (int) $data['other_visit'] : null);

        return ['ok' => true];
    }

    public function ticket(Request $request, int $visit, ?int $ticket = null): array
    {
        $data = $request->validate(['items' => ($ticket ? 'present' : 'required').'|array|max:80', 'items.*.product_id' => 'required|integer|distinct|exists:products,id', 'items.*.quantity' => 'required|integer|min:1|max:99', 'note' => 'nullable|string|max:240', 'version' => $ticket ? 'required|integer|min:1' : 'prohibited']);

        return ['id' => $this->room->writeTicket($visit, $request->user()->id, $data['items'], $data['note'] ?? '', $ticket, $data['version'] ?? null)];
    }

    public function advance(Request $request, int $ticket, string $action): array
    {
        $data = $request->validate(['version' => 'required|integer|min:1']);
        $this->room->advance($ticket, $action, $request->user()->id, $data['version']);

        return ['ok' => true];
    }

    public function sendToRegister(Request $request, int $visit): array
    {
        $data = $request->validate(['total' => 'required|integer|min:0']);
        $this->room->sendToRegister($visit, $data['total']);

        return ['ok' => true];
    }

    public function checkout(Request $request, int $visit): array
    {
        $data = $request->validate(['total' => 'required|integer|min:1'] + CashRegister::paymentRules());
        $this->room->checkout($visit, $request->user()->id, $data['total'], $data['shift_id'], $data['payments']);

        return ['ok' => true];
    }

    public function payAtTable(Request $request, int $visit): array
    {
        $data = $request->validate(['balance' => 'required|integer|min:1', 'amount' => 'required|integer|min:1', 'table_id' => 'required|integer', 'group' => 'required|array|min:1', 'group.*' => 'required|distinct|integer', 'release' => 'required|boolean', 'operation' => 'required|uuid'] + CashRegister::paymentRules());

        return $this->room->payAtTable($visit, $request->user()->id, $data);
    }

    public function inventory(): array
    {
        return ['ingredients' => DB::table('ingredients')->orderBy('name')->get(), 'movements' => DB::table('stock_movements as m')->join('ingredients as i', 'i.id', '=', 'm.ingredient_id')->join('users as u', 'u.id', '=', 'm.user_id')->latest('m.id')->limit(50)->get(['m.*', 'i.name', 'i.unit', 'u.name as actor'])];
    }

    public function stock(Request $request, int $ingredient): array
    {
        $data = $request->validate(['delta' => 'required|integer|between:-1000000,1000000|not_in:0', 'reason' => 'required|string|max:140']);
        DB::transaction(fn () => $this->room->moveStock($ingredient, $data['delta'], $request->user()->id, $data['reason']), 3);

        return ['ok' => true];
    }

    public function ingredient(Request $request): array
    {
        $data = $request->validate(['name' => 'required|string|max:70|unique:ingredients', 'unit' => 'required|in:unid,g,ml', 'minimum' => 'required|integer|between:0,1000000']);

        return ['id' => DB::table('ingredients')->insertGetId($data + ['stock' => 0])];
    }

    public function product(Request $request): array
    {
        $data = $request->validate(['name' => 'required|string|max:70|unique:products', 'category' => 'required|string|max:50', 'price' => 'required|integer|between:1,1000000', 'recipe' => 'required|array|max:60', 'recipe.*.ingredient_id' => 'required|integer|distinct|exists:ingredients,id', 'recipe.*.quantity' => 'required|integer|between:1,100000']);

        return DB::transaction(function () use ($data) {
            $id = DB::table('products')->insertGetId(['name' => $data['name'], 'category' => $data['category'], 'price' => $data['price']]);
            foreach ($data['recipe'] as $part) {
                DB::table('recipes')->insert(['product_id' => $id, 'ingredient_id' => $part['ingredient_id'], 'quantity' => $part['quantity']]);
            }
            DB::afterCommit(fn () => Cache::forget(RestaurantBoard::CATALOG_KEY));

            return ['id' => $id];
        });
    }
}
