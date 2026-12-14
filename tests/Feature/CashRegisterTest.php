<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RestaurantBoard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class CashRegisterTest extends TestCase
{
    use RefreshDatabase;

    public function test_shift_serializes_cash_flows_and_records_physical_difference(): void
    {
        $this->seed();
        $this->actingAs(User::where('email', 'mesero@guichi.test')->firstOrFail());
        $this->postJson('/api/v1/shifts', ['opening_cash' => 10000])->assertForbidden();
        $this->actingAs(User::where('email', 'gerente@guichi.test')->firstOrFail());
        $movement = ['kind' => 'egreso', 'amount' => 3000, 'description' => 'Proveedores', 'payments' => [['method' => 'efectivo', 'amount' => 1000], ['method' => 'yape', 'amount' => 2000]]];
        $this->postJson('/api/v1/cash', $movement + ['shift_id' => 1])->assertConflict();
        $id = $this->postJson('/api/v1/shifts', ['opening_cash' => 10000])->assertOk()->json('id');
        $this->postJson('/api/v1/shifts', ['opening_cash' => 0])->assertConflict();
        $this->postJson('/api/v1/cash', $movement + ['shift_id' => $id])->assertOk();
        $this->getJson('/api/v1/finance')->assertJsonPath('register.expected_cash', 9000)->assertJsonPath('register.net_by_method.yape', -2000);
        $this->postJson("/api/v1/shifts/$id/close", ['expected_cash' => 10000, 'counted_cash' => 8900])->assertConflict();
        $this->postJson("/api/v1/shifts/$id/close", ['expected_cash' => 9000, 'counted_cash' => 8900])->assertOk();
        $this->getJson('/api/v1/finance')->assertJsonPath('history.0.id', $id)->assertJsonPath('history.0.opening_cash', 10000)->assertJsonPath('history.0.counted_cash', 8900)->assertJsonPath('history.0.expected_cash', 9000)->assertJsonPath('history.0.difference', -100)->assertJsonPath('history.0.expense', 3000);
        $this->getJson("/api/v1/shifts/$id")->assertOk()->assertJsonPath('shift.id', $id)->assertJsonPath('entries.0.kind', 'egreso')->assertJsonPath('net_by_method.efectivo', -1000)->assertJsonPath('net_by_method.yape', -2000);
        $next = $this->postJson('/api/v1/shifts', ['opening_cash' => 5000])->assertOk()->json('id');
        $this->getJson('/api/v1/finance')->assertJsonPath('register.shift.id', $next)->assertJsonPath('register.shift.opening_cash', 5000)->assertJsonPath('register.expected_cash', 5000)->assertJsonPath('history.0.id', $id);
        $this->getJson("/api/v1/shifts/$next")->assertNotFound();
        $this->postJson('/api/v1/cash', $movement + ['shift_id' => $id])->assertConflict();
        $this->assertDatabaseCount('cash_entries', 1);
        $this->assertDatabaseHas('register_shifts', ['id' => $id, 'counted_cash' => 8900, 'expected_cash' => 9000]);
    }

    public function test_cached_catalog_never_freezes_portions_and_new_products_invalidate_it(): void
    {
        $this->seed();
        $this->actingAs(User::where('email', 'admin@guichi.test')->firstOrFail());
        $board = $this->getJson('/api/v1/board')->assertOk()->json('products');
        $burger = collect($board)->firstWhere('name', 'Hamburguesa clásica');
        $this->assertTrue(Cache::has(RestaurantBoard::CATALOG_KEY));
        $meat = collect($burger['recipe'])->firstWhere('name', 'Carne de res')['ingredient_id'];
        $this->postJson("/api/v1/ingredients/$meat/stock", ['delta' => -5, 'reason' => 'Merma'])->assertOk();
        $this->getJson('/api/v1/board')->assertJsonFragment(['name' => 'Hamburguesa clásica', 'available' => $burger['available'] - 5]);
        $this->postJson('/api/v1/products', ['name' => 'Especial del día', 'category' => 'Especiales', 'price' => 800, 'recipe' => [['ingredient_id' => $meat, 'quantity' => 1]]])->assertOk();
        $this->getJson('/api/v1/board')->assertJsonFragment(['name' => 'Especial del día']);
    }
}
