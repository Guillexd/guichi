<?php

namespace App\Http\Controllers;

use App\Http\Resources\BoardResource;
use App\Http\Resources\DiningTableResource;
use App\Services\CashRegister;
use App\Services\Catalog;
use App\Services\DiningRoom;
use App\Services\Payroll;
use App\Services\RestaurantBoard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ServiceController extends Controller
{
    public function __construct(private DiningRoom $room, private Catalog $catalog) {}

    public function board(Request $request, RestaurantBoard $board, Payroll $payroll): BoardResource
    {
        $data = $request->validate(['sections' => 'sometimes|required|array|list|max:4', 'sections.*' => 'required|in:service,catalog,shift,payroll|distinct']);
        $sections = $data['sections'] ?? ['service', 'catalog', 'shift', 'payroll'];
        $snapshot = $board->snapshot($sections, $request->user()->hasAnyRole(['mesero', 'gerente', 'administrador']));
        if (in_array('payroll', $sections, true) && $request->user()->hasAnyRole(['gerente', 'administrador'])) {
            $snapshot['payroll'] = $payroll->reminders();
            $snapshot['payrollNextAt'] = today()->addDay()->getTimestamp() * 1000;
        }

        return new BoardResource($snapshot);
    }

    public function saveTable(Request $request, ?int $table = null): DiningTableResource
    {
        $unique = Rule::unique('restaurant_tables', 'number');
        $data = $request->validate([
            'number' => ['required', 'integer', 'between:1,9999', $table === null ? $unique : $unique->ignore($table)],
            'seats' => 'required|integer|between:1,100',
            'zone' => 'required|string|max:60',
        ]);
        $id = $this->room->saveTable($table, $data);

        $row = DB::table('restaurant_tables as t')->leftJoin('visits as v', 'v.id', '=', 't.visit_id')->where('t.id', $id)->first(['t.*', 'v.sent_to_register_at']);

        return new DiningTableResource($row);
    }

    public function tableStatus(Request $request, int $table): array
    {
        $data = $request->validate(['status' => 'required|in:active,suspended,archived']);
        $this->room->changeTableStatus($table, $data['status']);

        return ['ok' => true];
    }

    public function deleteTable(int $table): array
    {
        $this->room->removeTable($table);

        return ['ok' => true];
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

        $origin = $request->validate(['table_id' => $ticket ? 'prohibited' : 'sometimes|integer|min:1']);

        return ['id' => $this->room->writeTicket($visit, $request->user()->id, $data['items'], $data['note'] ?? '', $ticket, $data['version'] ?? null, $origin['table_id'] ?? null)];
    }

    public function split(Request $request, int $visit): array
    {
        $data = $request->validate([
            'table_id' => 'required|integer|min:1',
            'group' => 'required|array|list|min:2',
            'group.*' => 'required|integer|min:1|distinct',
            'tickets' => 'present|array|list',
            'tickets.*' => 'required|array:id,version,move',
            'tickets.*.id' => 'required|integer|min:1|distinct',
            'tickets.*.version' => 'required|integer|min:1',
            'tickets.*.move' => 'required|boolean',
        ]);

        return $this->room->split($visit, $data['table_id'], $request->user()->id, $data['group'], $data['tickets']);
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
        return ['menuCategories' => $this->catalog->categories(), 'ingredients' => DB::table('ingredients')->orderBy('name')->get(), 'movements' => DB::table('stock_movements as m')->join('ingredients as i', 'i.id', '=', 'm.ingredient_id')->join('users as u', 'u.id', '=', 'm.user_id')->latest('m.id')->limit(50)->get(['m.*', 'i.name', 'i.unit', 'u.name as actor'])];
    }

    public function stock(Request $request, int $ingredient): array
    {
        $data = $request->validate(['delta' => 'required|integer|between:-1000000,1000000|not_in:0', 'reason' => 'required|string|max:140']);
        DB::transaction(function () use ($ingredient, $data, $request) {
            $row = DB::table('ingredients')->lockForUpdate()->find($ingredient);
            abort_unless($row, 404);
            abort_if($row->status === 'archived', 409, 'Reactiva el insumo para ajustar sus existencias.');
            $this->room->moveStock($ingredient, $data['delta'], $request->user()->id, $data['reason']);
        }, 3);

        return ['ok' => true];
    }

    public function ingredient(Request $request, ?int $ingredient = null): array
    {
        $unique = Rule::unique('ingredients', 'name');
        $data = $request->validate(['name' => ['required', 'string', 'max:70', $ingredient === null ? $unique : $unique->ignore($ingredient)], 'unit' => 'required|in:unid,g,ml', 'minimum' => 'required|integer|between:0,1000000']);

        return ['id' => $this->catalog->saveIngredient($ingredient, $data)];
    }

    public function product(Request $request, ?int $product = null): array
    {
        $unique = Rule::unique('products', 'name');
        $data = $request->validate(['name' => ['required', 'string', 'max:70', $product === null ? $unique : $unique->ignore($product)], 'category_id' => 'required_without:category|integer|exists:menu_categories,id', 'category' => 'required_without:category_id|string|max:50', 'price' => 'required|integer|between:1,1000000', 'recipe' => 'required|array|min:1|max:60', 'recipe.*' => 'array:ingredient_id,quantity', 'recipe.*.ingredient_id' => 'required|integer|distinct|exists:ingredients,id', 'recipe.*.quantity' => 'required|integer|between:1,100000']);

        return ['id' => $this->catalog->saveProduct($product, $data)];
    }

    public function ingredientStatus(Request $request, int $ingredient): array
    {
        $data = $request->validate(['status' => 'required|in:active,suspended,archived']);
        $this->catalog->ingredientStatus($ingredient, $data['status']);

        return ['ok' => true];
    }

    public function productStatus(Request $request, int $product): array
    {
        $data = $request->validate(['status' => 'required|in:active,suspended,archived']);
        $this->catalog->productStatus($product, $data['status']);

        return ['ok' => true];
    }

    public function menuCategory(Request $request, ?int $category = null): array
    {
        $unique = Rule::unique('menu_categories', 'name');
        $data = $request->validate(['name' => ['required', 'string', 'max:50', $category === null ? $unique : $unique->ignore($category)], 'position' => 'required|integer|between:0,9999']);

        return ['id' => $this->catalog->saveCategory($category, $data)];
    }

    public function deleteMenuCategory(Request $request, int $category): array
    {
        $data = $request->validate(['destination_id' => ['nullable', 'integer', 'exists:menu_categories,id', Rule::notIn([$category])]]);
        $this->catalog->removeCategory($category, isset($data['destination_id']) ? (int) $data['destination_id'] : null);

        return ['ok' => true];
    }
}
