<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LifecycleTest extends TestCase
{
    use RefreshDatabase;

    private function employee(string $login): User
    {
        return User::where('email', $login.'@guichi.test')->firstOrFail();
    }

    /** @return array{int, int, array<string, mixed>} */
    private function catalog(int $stock = 0): array
    {
        $ingredient = $this->postJson('/api/v1/ingredients', ['name' => 'Harina especial', 'unit' => 'g', 'minimum' => 1])->assertOk()->json('id');
        $data = ['name' => 'Pan de prueba', 'category' => 'Panadería', 'price' => 700, 'recipe' => [['ingredient_id' => $ingredient, 'quantity' => 10]]];
        $product = $this->postJson('/api/v1/products', $data)->assertOk()->json('id');
        if ($stock) {
            $this->postJson("/api/v1/ingredients/$ingredient/stock", ['delta' => $stock, 'reason' => 'Compra'])->assertOk();
        }

        return [$ingredient, $product, $data];
    }

    private function visit(): int
    {
        $table = DB::table('restaurant_tables')->where('number', 1)->value('id');

        return $this->postJson('/api/v1/visits', ['tables' => [$table]])->assertOk()->json('id');
    }

    private function boardProduct(int $id): ?array
    {
        return collect($this->getJson('/api/v1/board')->assertOk()->json('products'))->firstWhere('id', $id);
    }

    public function test_recipe_waits_for_pending_orders_but_metadata_edits_keep_original_lines(): void
    {
        $this->seed();
        $this->actingAs($this->employee('admin'));
        [$ingredient, $product, $data] = $this->catalog(50);
        $visit = $this->visit();
        $this->assertSame(5, $this->boardProduct($product)['available']);
        $ticket = $this->postJson("/api/v1/visits/$visit/tickets", ['items' => [['product_id' => $product, 'quantity' => 2]]])->assertOk()->json('id');
        $edited = array_replace($data, ['name' => 'Pan artesanal', 'category' => 'Desayunos', 'price' => 900]);
        $newRecipe = array_replace($edited, ['recipe' => [['ingredient_id' => $ingredient, 'quantity' => 20]]]);
        $this->putJson("/api/v1/products/$product", $newRecipe)->assertConflict()->assertJsonPath('message', 'Esta receta está en comandas pendientes. En Cocina deben tomar esas comandas o en Salón anularlas antes de cambiar la receta.');
        $this->putJson("/api/v1/products/$product", $edited)->assertOk();
        $this->getJson('/api/v1/board')->assertJsonPath('tickets.0.items.0.name', 'Pan de prueba')->assertJsonPath('tickets.0.items.0.price', 700);
        $this->assertSame('Pan artesanal', $this->boardProduct($product)['name']);
        $this->postJson("/api/v1/kitchen/$ticket/claim", ['version' => 1])->assertOk();
        $this->putJson("/api/v1/products/$product", $newRecipe)->assertOk();
        $this->assertDatabaseHas('ingredients', ['id' => $ingredient, 'stock' => 30]);
        $this->postJson("/api/v1/visits/$visit/tickets", ['items' => [['product_id' => $product, 'quantity' => 1]]])->assertOk();
        $this->getJson('/api/v1/board')->assertJsonPath('tickets.1.items.0.name', 'Pan artesanal')->assertJsonPath('tickets.1.items.0.price', 900);
        $this->assertDatabaseHas('ingredients', ['id' => $ingredient, 'stock' => 10]);
    }

    public function test_suspended_catalog_blocks_new_portions_and_keeps_stock_returns_and_archive_safe(): void
    {
        $this->seed();
        $admin = $this->employee('admin');
        $this->actingAs($admin);
        [$ingredient, $product] = $this->catalog(20);
        $visit = $this->visit();
        $ticket = $this->postJson("/api/v1/visits/$visit/tickets", ['items' => [['product_id' => $product, 'quantity' => 2]]])->assertOk()->json('id');
        $this->patchJson("/api/v1/ingredients/$ingredient/status", ['status' => 'archived'])->assertConflict();
        $this->patchJson("/api/v1/ingredients/$ingredient/status", ['status' => 'suspended'])->assertOk();
        $this->assertFalse($this->boardProduct($product)['orderable']);
        $this->actingAs($this->employee('mesero'));
        $this->assertNull($this->boardProduct($product));
        $this->postJson("/api/v1/visits/$visit/tickets", ['items' => [['product_id' => $product, 'quantity' => 1]]])->assertConflict();
        $this->putJson("/api/v1/visits/$visit/tickets/$ticket", ['items' => [['product_id' => $product, 'quantity' => 1]], 'version' => 1])->assertOk();
        $this->assertDatabaseHas('ingredients', ['id' => $ingredient, 'stock' => 10]);
        $this->putJson("/api/v1/visits/$visit/tickets/$ticket", ['items' => [], 'version' => 2])->assertOk();
        $this->actingAs($admin);
        $this->putJson("/api/v1/ingredients/$ingredient", ['name' => 'Harina especial', 'unit' => 'unid', 'minimum' => 10])->assertConflict();
        $this->putJson("/api/v1/ingredients/$ingredient", ['name' => 'Harina revisada', 'unit' => 'g', 'minimum' => 10])->assertOk();
        $this->patchJson("/api/v1/ingredients/$ingredient/status", ['status' => 'archived'])->assertConflict();
        $this->postJson("/api/v1/ingredients/$ingredient/stock", ['delta' => -20, 'reason' => 'Retiro'])->assertOk();
        $this->patchJson("/api/v1/ingredients/$ingredient/status", ['status' => 'archived'])->assertOk();
        $this->postJson("/api/v1/ingredients/$ingredient/stock", ['delta' => 10, 'reason' => 'Compra'])->assertConflict();
        $this->patchJson("/api/v1/products/$product/status", ['status' => 'archived'])->assertOk();
        $this->patchJson("/api/v1/products/$product/status", ['status' => 'active'])->assertConflict();
        $this->patchJson("/api/v1/ingredients/$ingredient/status", ['status' => 'active'])->assertOk();
        $this->patchJson("/api/v1/products/$product/status", ['status' => 'active'])->assertOk();
        $this->assertTrue($this->boardProduct($product)['orderable']);
        $this->patchJson("/api/v1/products/$product/status", ['status' => 'suspended'])->assertOk();
        $this->assertFalse($this->boardProduct($product)['orderable']);
        $this->postJson("/api/v1/visits/$visit/tickets", ['items' => [['product_id' => $product, 'quantity' => 1]]])->assertConflict();
        $this->assertDatabaseHas('stock_movements', ['ingredient_id' => $ingredient, 'reason' => 'Compra', 'delta' => 20]);
    }

    public function test_account_suspension_rejects_login_and_old_sessions_and_leaves_preparing_orders_available_for_handover(): void
    {
        $this->seed();
        $admin = $this->employee('admin');
        $cook = $this->employee('cocina');
        $this->actingAs($admin);
        [, $product] = $this->catalog(20);
        $visit = $this->visit();
        $ticket = $this->postJson("/api/v1/visits/$visit/tickets", ['items' => [['product_id' => $product, 'quantity' => 1]]])->assertOk()->json('id');
        $this->actingAs($cook)->postJson("/api/v1/kitchen/$ticket/claim", ['version' => 1])->assertOk();

        $path = '/api/v1/staff/'.$cook->id;
        $this->actingAs($admin)->patchJson('/api/v1/staff/'.$admin->id.'/status', ['status' => 'suspended'])->assertConflict();
        $this->patchJson($path.'/status', ['status' => 'suspended'])->assertOk();
        $this->actingAs($cook->fresh())->getJson('/api/v1/board')->assertUnauthorized();
        $this->postJson('/login', ['email' => $cook->email, 'password' => 'Guichi-demo-2026'])->assertUnprocessable();
        $this->assertDatabaseHas('tickets', ['id' => $ticket, 'version' => 3, 'status' => 'preparando', 'cook_id' => null]);
        $other = $this->employee('cocina2');
        $this->actingAs($other)->postJson("/api/v1/kitchen/$ticket/claim", ['version' => 3])->assertOk();
        $this->postJson("/api/v1/kitchen/$ticket/ready", ['version' => 4])->assertOk();
        $this->assertDatabaseHas('tickets', ['id' => $ticket, 'status' => 'lista', 'cook_id' => $other->id]);
        $this->actingAs($admin)->patchJson($path.'/status', ['status' => 'active'])->assertOk();
        $this->actingAs($cook->fresh())->withSession(['access_version' => 1])->getJson('/api/v1/board')->assertUnauthorized();
        $this->postJson('/login', ['email' => $cook->email, 'password' => 'Guichi-demo-2026'])->assertOk();
        $this->getJson('/api/v1/board')->assertOk();
    }

    public function test_only_admin_edits_access_and_retired_staff_can_receive_pay_already_due(): void
    {
        $this->seed();
        $this->freezeTime();
        $admin = $this->employee('admin');
        $manager = $this->employee('gerente');
        $person = $this->employee('mesero');
        $path = '/api/v1/staff/'.$person->id;
        $edit = ['name' => 'Nombre actualizado', 'email' => $person->email, 'role' => 'mesero'];
        $period = ['due_on' => today()->toDateString(), 'amount' => 5000];
        $this->actingAs($manager)->putJson($path, $edit)->assertForbidden();
        $this->patchJson($path.'/status', ['status' => 'archived'])->assertForbidden();
        $this->putJson('/api/v1/products/1', [])->assertForbidden();
        $this->putJson($path.'/terms', $period + ['frequency' => 'semanal'])->assertOk();
        $this->actingAs($admin)->putJson($path, $edit)->assertOk();
        $this->putJson($path, $edit + ['password' => 'una-clave-mas-larga'])->assertOk();
        $this->patchJson($path.'/status', ['status' => 'archived'])->assertOk();
        $this->patchJson($path.'/status', ['status' => 'active'])->assertConflict();
        $this->actingAs($manager)->getJson('/api/v1/board')->assertJsonPath('payroll.dueToday', 1);
        $shift = $this->postJson('/api/v1/shifts', ['opening_cash' => 10000])->assertOk()->json('id');
        $payment = ['shift_id' => $shift, 'payments' => [['method' => 'efectivo', 'amount' => 5000]]];
        $this->postJson($path.'/pay', $period + $payment)->assertOk()->assertJsonPath('next_due_on', null);
        $future = array_replace($period, ['due_on' => today()->addWeek()->toDateString()]);
        $this->travel(8)->days();
        $this->postJson($path.'/pay', $future + $payment)->assertConflict();
        $this->getJson('/api/v1/board')->assertJsonPath('payroll.overdue', 0);
        $this->getJson('/api/v1/staff/payments?employee_id='.$person->id)->assertJsonPath('payments.0.employee', 'Nombre actualizado')->assertJsonPath('payments.0.amount', 5000);

        $this->assertDatabaseHas('users', ['id' => $person->id, 'status' => 'archived']);
    }
}
