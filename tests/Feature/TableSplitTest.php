<?php

namespace Tests\Feature;

use App\Events\RestaurantUpdated;
use App\Models\User;
use App\Services\CashRegister;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

class TableSplitTest extends TestCase
{
    use RefreshDatabase;

    private function employee(string $login): User
    {
        return User::where('email', $login.'@guichi.test')->firstOrFail();
    }

    private function open(int ...$tables): int
    {
        return $this->postJson('/api/v1/visits', ['tables' => $tables])->assertOk()->json('id');
    }

    private function order(int $visit, ?int $table = null): int
    {
        $product = DB::table('products')->where('name', 'Hamburguesa clásica')->value('id');

        return $this->postJson("/api/v1/visits/$visit/tickets", ['items' => [['product_id' => $product, 'quantity' => 1]]] + ($table === null ? [] : ['table_id' => $table]))->assertOk()->json('id');
    }

    public function test_waiter_can_restore_a_table_with_its_existing_order_without_touching_stock_or_kitchen_assignment(): void
    {
        $this->seed();
        $waiter = $this->employee('mesero');
        $cook = $this->employee('cocina');
        $this->actingAs($waiter);
        [$one, $two] = DB::table('restaurant_tables')->orderBy('number')->limit(2)->pluck('id')->all();
        $original = $this->open($one);
        $other = $this->open($two);
        $first = $this->order($original, $one);
        $second = $this->order($other, $two);
        $this->actingAs($cook)->postJson("/api/v1/kitchen/$second/claim", ['version' => 1])->assertOk();
        $this->actingAs($waiter)->postJson("/api/v1/visits/$original/join", ['table_id' => $two, 'other_visit' => $other])->assertOk();
        $this->getJson('/api/v1/board')->assertJsonPath('tickets.1.visit_id', $original)->assertJsonPath('tickets.1.table_id', $two);
        $stock = DB::table('ingredients')->orderBy('id')->pluck('stock')->all();
        $movementCount = DB::table('stock_movements')->count();
        $action = ['table_id' => $two, 'group' => [$one, $two], 'tickets' => [
            ['id' => $first, 'version' => 1, 'move' => false],
            ['id' => $second, 'version' => 2, 'move' => true],
        ]];

        Event::fake([RestaurantUpdated::class]);
        $new = $this->postJson("/api/v1/visits/$original/split", $action, ['X-Socket-ID' => '123.456'])->assertOk()->json('visit_id');
        Event::assertDispatched(RestaurantUpdated::class, fn (RestaurantUpdated $event) => $event->socket === '123.456');
        $this->assertDatabaseHas('restaurant_tables', ['id' => $two, 'visit_id' => $new]);
        $this->assertDatabaseHas('restaurant_tables', ['id' => $one, 'visit_id' => $original]);
        $this->assertDatabaseHas('tickets', ['id' => $second, 'visit_id' => $new, 'table_id' => $two, 'cook_id' => $cook->id, 'status' => 'preparando', 'version' => 3]);
        $this->assertDatabaseHas('tickets', ['id' => $first, 'visit_id' => $original, 'table_id' => $one]);
        $this->assertDatabaseHas('ticket_lines', ['ticket_id' => $second, 'quantity' => 1, 'price' => 1850]);
        $this->assertSame($stock, DB::table('ingredients')->orderBy('id')->pluck('stock')->all());
        $this->assertDatabaseCount('stock_movements', $movementCount);
        $this->assertDatabaseCount('cash_entries', 0);
    }

    public function test_a_split_requires_review_of_every_ticket_and_checks_stale_groups_and_orders(): void
    {
        $this->seed();
        [$one, $two, $free] = DB::table('restaurant_tables')->orderBy('number')->limit(3)->pluck('id')->all();
        $this->actingAs($this->employee('mesero'));
        $group = $this->open($one, $two);
        $ticket = $this->order($group); // Legacy ticket without an identified table.
        $this->getJson('/api/v1/board')->assertJsonPath('tickets.0.table_id', null);
        $url = "/api/v1/visits/$group/split";
        $action = ['table_id' => $two, 'group' => [$one, $two], 'tickets' => [['id' => $ticket, 'version' => 1, 'move' => false]]];
        $this->postJson($url, array_replace($action, ['group' => [$one, $free]]))->assertConflict();
        $this->postJson($url, array_replace($action, ['tickets' => []]))->assertConflict();
        $this->postJson($url, array_replace($action, ['tickets' => [['id' => $ticket, 'version' => 2, 'move' => false]]]))->assertConflict();
        $this->actingAs($this->employee('cocina'))->postJson($url, $action)->assertForbidden();
        $this->actingAs($this->employee('mesero'))->postJson($url, $action)->assertOk()->assertJsonPath('visit_id', null);
        $this->assertDatabaseHas('restaurant_tables', ['id' => $two, 'visit_id' => null]);
        $this->assertDatabaseHas('tickets', ['id' => $ticket, 'visit_id' => $group, 'table_id' => $one]);
    }

    public function test_a_group_with_a_partial_payment_or_in_the_register_cannot_be_split(): void
    {
        $this->seed();
        $waiter = $this->employee('mesero');
        $cook = $this->employee('cocina');
        [$one, $two] = DB::table('restaurant_tables')->orderBy('number')->limit(2)->pluck('id')->all();
        $this->actingAs($waiter);
        $group = $this->open($one, $two);
        $ticket = $this->order($group, $two);
        $this->actingAs($cook)->postJson("/api/v1/kitchen/$ticket/claim", ['version' => 1])->assertOk();
        $this->postJson("/api/v1/kitchen/$ticket/ready", ['version' => 2])->assertOk();
        $this->actingAs($waiter)->postJson("/api/v1/tickets/$ticket/serve", ['version' => 3])->assertOk();
        $url = "/api/v1/visits/$group";
        $action = ['table_id' => $two, 'group' => [$one, $two], 'tickets' => [['id' => $ticket, 'version' => 4, 'move' => true]]];
        $shift = app(CashRegister::class)->open($this->employee('gerente')->id, 0);
        $this->postJson("$url/payments", ['shift_id' => $shift, 'operation' => (string) Str::uuid(), 'group' => [$one, $two], 'table_id' => $two, 'release' => false, 'balance' => 1850, 'amount' => 500, 'payments' => [['method' => 'efectivo', 'amount' => 500]]])->assertOk();
        $this->postJson("$url/split", $action)->assertConflict()->assertJsonPath('message', 'La cuenta ya tiene abonos. No se puede separar sin repartir esos pagos.');
        $this->postJson("$url/register", ['total' => 1350])->assertOk();
        $this->postJson("$url/split", $action)->assertConflict()->assertJsonPath('message', 'Esta cuenta ya está en caja.');

        $this->assertDatabaseHas('tickets', ['id' => $ticket, 'visit_id' => $group, 'table_id' => $two]);
        $this->assertDatabaseCount('visit_installments', 1);
    }
}
