<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RestaurantFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function loginAs(string $login): User
    {
        $user = User::where('email', $login.'@guichi.test')->firstOrFail();
        $this->actingAs($user);

        return $user;
    }

    private function open(int $table = 1): int
    {
        return $this->postJson('/api/v1/visits', ['tables' => [$this->tableId($table)]])->assertOk()->json('id');
    }

    private function tableId(int $number): int
    {
        return DB::table('restaurant_tables')->where('number', $number)->value('id');
    }

    private function items(int $quantity): array
    {
        return [['product_id' => DB::table('products')->where('name', 'Hamburguesa clásica')->value('id'), 'quantity' => $quantity]];
    }

    public function test_an_edited_order_is_prepared_once_served_and_collected_once(): void
    {
        $this->loginAs('mesero');
        $visit = $this->open();
        $ticket = $this->postJson("/api/v1/visits/$visit/tickets", ['items' => $this->items(3)])->assertOk()->json('id');
        $this->assertDatabaseHas('ingredients', ['name' => 'Carne de res', 'stock' => 37]);
        $this->putJson("/api/v1/visits/$visit/tickets/$ticket", ['version' => 1, 'items' => $this->items(2)])->assertOk();
        $this->putJson("/api/v1/visits/$visit/tickets/$ticket", ['version' => 1, 'items' => []])->assertConflict();
        $this->assertDatabaseHas('ingredients', ['name' => 'Carne de res', 'stock' => 38]);
        $this->loginAs('cocina');
        $this->postJson("/api/v1/kitchen/$ticket/claim", ['version' => 1])->assertConflict();
        $this->postJson("/api/v1/kitchen/$ticket/claim", ['version' => 2])->assertOk();
        $this->loginAs('cocina2');
        $this->postJson("/api/v1/kitchen/$ticket/claim", ['version' => 2])->assertConflict();
        $this->postJson("/api/v1/kitchen/$ticket/ready", ['version' => 3])->assertConflict();
        $this->loginAs('mesero');
        $this->putJson("/api/v1/visits/$visit/tickets/$ticket", ['version' => 3, 'items' => []])->assertConflict();
        $extra = $this->postJson("/api/v1/visits/$visit/tickets", ['items' => $this->items(1)])->assertOk()->json('id');
        $this->putJson("/api/v1/visits/$visit/tickets/$extra", ['version' => 1, 'items' => []])->assertOk();
        $this->loginAs('gerente');
        $this->postJson("/api/v1/visits/$visit/register", ['total' => 3700])->assertConflict();
        $shift = $this->postJson('/api/v1/shifts', ['opening_cash' => 0])->assertOk()->json('id');
        $split = ['shift_id' => $shift, 'payments' => [['method' => 'efectivo', 'amount' => 1200], ['method' => 'yape', 'amount' => 2500]]];
        $this->postJson("/api/v1/visits/$visit/checkout", ['total' => 3700] + $split)->assertConflict();
        $this->loginAs('cocina');
        $this->postJson("/api/v1/kitchen/$ticket/ready", ['version' => 3])->assertOk();
        $this->loginAs('mesero');
        $this->getJson('/api/v1/board')->assertOk()->assertJsonPath('tickets.0.status', 'lista')->assertJsonPath('tickets.0.cook', 'Diego Ramos');
        $this->postJson("/api/v1/tickets/$ticket/serve", ['version' => 4])->assertOk();
        $this->postJson("/api/v1/visits/$visit/register", ['total' => 3700])->assertOk();
        $this->postJson("/api/v1/visits/$visit/register", ['total' => 3700])->assertConflict();
        $this->getJson('/api/v1/board')->assertJsonPath('tables.0.sent_to_register_at', fn ($value) => is_string($value));
        $this->assertDatabaseCount('cash_entries', 0);
        $this->postJson("/api/v1/visits/$visit/tickets", ['items' => $this->items(1)])->assertConflict();
        $this->postJson("/api/v1/visits/$visit/join", ['table_id' => 2, 'other_visit' => null])->assertConflict();
        $this->postJson("/api/v1/visits/$visit/checkout", ['total' => 3700, 'payment_method' => 'efectivo'])->assertForbidden();
        $this->loginAs('gerente');
        $this->postJson("/api/v1/visits/$visit/checkout", ['total' => 3700])->assertUnprocessable();
        $this->postJson("/api/v1/visits/$visit/checkout", ['total' => 3000] + $split)->assertConflict();
        $this->postJson("/api/v1/visits/$visit/checkout", ['total' => 3700, 'shift_id' => $shift, 'payments' => [['method' => 'efectivo', 'amount' => 1200]]])->assertUnprocessable();
        $this->assertDatabaseCount('cash_entries', 0);
        $this->postJson("/api/v1/visits/$visit/checkout", ['total' => 3700] + $split)->assertOk();
        $this->postJson("/api/v1/visits/$visit/checkout", ['total' => 3700] + $split)->assertConflict();
        $this->assertDatabaseHas('cash_entries', ['visit_id' => $visit, 'payment_method' => 'mixto', 'amount' => 3700]);
        $this->assertDatabaseHas('payment_parts', ['method' => 'yape', 'amount' => 2500]);
        $this->assertDatabaseHas('payment_parts', ['method' => 'efectivo', 'amount' => 1200]);
        $this->assertDatabaseHas('restaurant_tables', ['number' => 1, 'visit_id' => null]);
        $this->assertDatabaseCount('cash_entries', 1);
        $this->getJson('/api/v1/finance')->assertOk()->assertJsonPath('days.6.sales', 3700)->assertJsonPath('top.0.units', 2);
    }

    public function test_stock_shortages_rollback_the_whole_order_and_admin_can_replenish_stock(): void
    {
        $this->loginAs('admin');
        $visit = $this->open();
        $this->postJson("/api/v1/visits/$visit/tickets", ['items' => $this->items(41)])->assertConflict();
        $this->assertDatabaseCount('tickets', 0);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseHas('ingredients', ['name' => 'Pan brioche', 'stock' => 60]);
        $meat = DB::table('ingredients')->where('name', 'Carne de res')->value('id');
        $this->postJson("/api/v1/ingredients/$meat/stock", ['delta' => 5, 'reason' => 'Compra'])->assertOk();
        $this->postJson("/api/v1/visits/$visit/tickets", ['items' => $this->items(41)])->assertOk();
        $this->assertDatabaseHas('ingredients', ['id' => $meat, 'stock' => 4]);
    }

    public function test_joining_occupied_tables_moves_their_tickets_and_rejects_stale_occupancy(): void
    {
        $this->loginAs('mesero');
        $a = $this->open();
        $b = $this->open(2);
        $this->postJson('/api/v1/visits', ['tables' => [$this->tableId(1), $this->tableId(3)]])->assertConflict();
        $ticket = $this->postJson("/api/v1/visits/$b/tickets", ['items' => $this->items(1)])->assertOk()->json('id');
        $this->postJson("/api/v1/visits/$a/join", ['table_id' => $this->tableId(2), 'other_visit' => null])->assertConflict();
        $this->postJson("/api/v1/visits/$a/join", ['table_id' => $this->tableId(2), 'other_visit' => $b])->assertOk();
        $this->postJson("/api/v1/visits/$a/join", ['table_id' => $this->tableId(3), 'other_visit' => null])->assertOk();
        $this->assertDatabaseHas('tickets', ['id' => $ticket, 'visit_id' => $a]);
        $this->assertSame(3, DB::table('restaurant_tables')->where('visit_id', $a)->count());
        $this->postJson("/api/v1/visits/$b/tickets", ['items' => $this->items(1)])->assertConflict();
    }

    public function test_payroll_records_an_expense_once_advances_due_date_and_detects_overlapping_time_off(): void
    {
        $this->freezeTime();
        $this->loginAs('gerente');
        $employee = User::where('email', 'mesero@guichi.test')->firstOrFail();
        $base = '/api/v1/staff/'.$employee->id;
        $pay = ['amount' => 15000, 'due_on' => today()->toDateString()];
        $this->putJson("$base/terms", $pay + ['frequency' => 'semanal'])->assertOk();
        $shift = $this->postJson('/api/v1/shifts', ['opening_cash' => 20000])->assertOk()->json('id');
        $parts = ['shift_id' => $shift, 'payments' => [['method' => 'efectivo', 'amount' => 5000], ['method' => 'plin', 'amount' => 10000]]];
        $this->postJson("$base/pay", $pay + $parts)->assertOk();
        $this->postJson("$base/pay", $pay + $parts)->assertConflict();
        $this->assertDatabaseHas('salary_terms', ['user_id' => $employee->id, 'due_on' => today()->addWeek()->toDateString()]);
        $this->assertDatabaseHas('cash_entries', ['kind' => 'sueldo', 'amount' => -15000]);
        $this->postJson('/api/v1/cash', ['kind' => 'ingreso', 'shift_id' => $shift, 'payments' => [['method' => 'efectivo', 'amount' => 20000]], 'amount' => 20000, 'description' => 'Ingreso adicional'])->assertOk();
        $this->getJson('/api/v1/finance')->assertJsonPath('days.6.expense', 15000)->assertJsonPath('days.6.income', 20000)->assertJsonPath('days.6.sales', 0);
        $leave = ['starts_at' => '2026-05-03T08:00', 'ends_at' => '2026-05-03T12:00', 'reason' => 'Descanso'];
        $this->postJson("$base/leave", $leave)->assertOk();
        $this->postJson("$base/leave", $leave)->assertConflict();
    }

    public function test_only_authorized_roles_can_access_cash_staff_inventory_and_kitchen_actions(): void
    {
        $this->getJson('/api/v1/board')->assertUnauthorized();
        $this->postJson('/login', ['email' => 'cocina@guichi.test', 'password' => 'incorrecta'])->assertUnprocessable();
        $this->postJson('/login', ['email' => 'cocina@guichi.test', 'password' => 'Guichi-demo-2026'])->assertOk();
        $this->getJson('/api/v1/board')->assertOk();
        $this->postJson('/api/v1/visits', ['tables' => [1]])->assertForbidden();
        $this->getJson('/api/v1/staff')->assertForbidden();
        $this->loginAs('mesero');
        $this->getJson('/api/v1/finance')->assertForbidden();
        $this->postJson('/api/v1/kitchen/1/claim', ['version' => 1])->assertForbidden();
        $this->loginAs('gerente');
        $this->getJson('/api/v1/inventory')->assertForbidden();
        $this->postJson('/api/v1/staff', [])->assertForbidden();
        $this->loginAs('admin');
        $this->postJson('/api/v1/staff', ['name' => 'Nueva cocinera', 'email' => 'nueva@example.com', 'password' => 'clave-muy-larga', 'role' => 'cocinero'])->assertOk();
        $this->postJson('/logout')->assertOk();
        $this->postJson('/login', ['email' => 'nueva@example.com', 'password' => 'clave-muy-larga'])->assertOk();
        $this->getJson('/api/v1/finance')->assertForbidden();
    }
}
