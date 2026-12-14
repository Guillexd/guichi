<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\CashRegister;
use App\Services\DiningRoom;
use App\Services\SaleNotes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class GroupPaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_partial_payment_keeps_the_check_in_the_register_queue(): void
    {
        $this->seed();
        $room = app(DiningRoom::class);
        $waiter = User::where('email', 'mesero@guichi.test')->firstOrFail();
        $manager = User::where('email', 'gerente@guichi.test')->firstOrFail();
        $cook = User::where('email', 'cocina@guichi.test')->firstOrFail();
        $this->actingAs($waiter);
        $tables = DB::table('restaurant_tables')->orderBy('number')->limit(2)->pluck('id')->all();
        $product = DB::table('products')->where('name', 'Hamburguesa clásica')->value('id');
        $visit = $room->open($tables, $waiter->id);
        $ticket = $room->writeTicket($visit, $waiter->id, [['product_id' => $product, 'quantity' => 2]], '');
        foreach (['claim', 'ready', 'serve'] as $n => $action) {
            $room->advance($ticket, $action, $action === 'serve' ? $waiter->id : $cook->id, $n + 1);
        }
        $total = (int) DB::table('ticket_lines as l')->join('tickets as t', 't.id', '=', 'l.ticket_id')->where('t.visit_id', $visit)->sum(DB::raw('l.quantity * l.price'));
        $room->sendToRegister($visit, $total);
        $shift = app(CashRegister::class)->open($manager->id, 10000);
        $pay = ['shift_id' => $shift, 'operation' => (string) Str::uuid(), 'group' => $tables, 'table_id' => $tables[0], 'release' => false, 'balance' => $total, 'amount' => 1000, 'payments' => [['method' => 'efectivo', 'amount' => 1000]]];

        $this->postJson("/api/v1/visits/$visit/payments", $pay)->assertOk()->assertJsonPath('closed', false)->assertJsonPath('remaining', $total - 1000);
        $sent = collect($this->getJson('/api/v1/board')->json('tables'))->where('visit_id', $visit)->pluck('sent_to_register_at');
        $this->assertCount(2, $sent);
        $this->assertTrue($sent->every(fn ($value) => is_string($value) && $value !== ''));
    }

    public function test_two_thirds_can_leave_with_one_table_and_the_remaining_check_can_move_to_another_group(): void
    {
        $this->seed();
        $room = app(DiningRoom::class);
        $waiter = User::where('email', 'mesero@guichi.test')->firstOrFail();
        $manager = User::where('email', 'gerente@guichi.test')->firstOrFail();
        $cook = User::where('email', 'cocina@guichi.test')->firstOrFail();
        $this->actingAs($waiter);
        [$one,$two,$three] = DB::table('restaurant_tables')->orderBy('number')->limit(3)->pluck('id')->all();
        $product = DB::table('products')->where('name', 'Hamburguesa clásica')->value('id');
        $a = $room->open([$one, $two], $waiter->id);
        $b = $room->open([$three], $waiter->id);
        $shift = app(CashRegister::class)->open($manager->id, 10000);
        foreach ([[$a, 3], [$b, 1]] as [$visit,$qty]) {
            $ticket = $room->writeTicket($visit, $waiter->id, [['product_id' => $product, 'quantity' => $qty]], '');
            foreach (['claim', 'ready', 'serve'] as $n => $action) {
                $room->advance($ticket, $action, $action === 'serve' ? $waiter->id : $cook->id, $n + 1);
            }
        }
        $pay = ['shift_id' => $shift, 'operation' => (string) Str::uuid(), 'group' => [$one, $two], 'table_id' => $two, 'release' => true, 'balance' => 5550, 'amount' => 3700, 'payments' => [['method' => 'efectivo', 'amount' => 1000], ['method' => 'yape', 'amount' => 1200], ['method' => 'plin', 'amount' => 1500]]];
        $url = "/api/v1/visits/$a/payments";
        $this->actingAs($cook)->postJson($url, $pay)->assertForbidden();
        $this->actingAs($waiter)->postJson($url, array_merge($pay, ['amount' => 6000]))->assertUnprocessable();
        $this->postJson($url, array_merge($pay, ['shift_id' => $shift + 1]))->assertConflict();
        $this->assertDatabaseCount('cash_entries', 0);
        $this->postJson($url, $pay)->assertOk()->assertJsonPath('remaining', 1850);
        $this->postJson($url, $pay)->assertConflict();
        $this->assertDatabaseHas('restaurant_tables', ['id' => $two, 'visit_id' => null]);
        $this->assertDatabaseHas('restaurant_tables', ['id' => $one, 'visit_id' => $a]);
        $this->postJson("/api/v1/visits/$b/join", ['table_id' => $one, 'other_visit' => $a])->assertOk();
        $this->getJson('/api/v1/board')->assertJsonPath('installments.0.visit_id', $b)->assertJsonPath('installments.0.number', 2);
        $final = array_merge($pay, ['operation' => (string) Str::uuid(), 'group' => [$one, $three], 'table_id' => $three, 'release' => false, 'balance' => 3700, 'amount' => 3700, 'payments' => [['method' => 'efectivo', 'amount' => 2000], ['method' => 'yape', 'amount' => 1700]]]);
        $this->postJson("/api/v1/visits/$b/payments", $final)->assertOk()->assertJsonPath('closed', true);
        $this->postJson("/api/v1/visits/$b/payments", $final)->assertConflict();
        $this->assertDatabaseCount('cash_entries', 2);
        $this->assertEquals(7400, DB::table('cash_entries')->sum('amount'));
        $note = app(SaleNotes::class)->document($b);
        $this->assertSame(7400, $note['total']);
        $this->assertEquals(7400, array_sum(array_column($note['payments'], 'amount')));
        $this->actingAs($manager)->getJson('/api/v1/finance')->assertJsonPath('days.6.sales', 7400)->assertJsonPath('days.6.checks', 1)->assertJsonPath('register.expected_cash', 13000)->assertJsonPath('ticketAverage', 7400);
    }
}
