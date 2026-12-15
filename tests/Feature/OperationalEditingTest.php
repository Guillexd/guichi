<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DiningRoom;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OperationalEditingTest extends TestCase
{
    use RefreshDatabase;

    private function employee(string $login): User
    {
        return User::where('email', $login.'@guichi.test')->firstOrFail();
    }

    public function test_only_an_administrator_can_edit_a_table_and_its_open_account_stays_attached(): void
    {
        $this->seed();
        $waiter = $this->employee('mesero');
        $table = DB::table('restaurant_tables')->where('number', 1)->value('id');
        $visit = app(DiningRoom::class)->open([$table], $waiter->id);
        $url = "/api/v1/tables/$table";
        $changes = ['number' => 99, 'seats' => 6, 'zone' => 'Terraza VIP'];
        $this->actingAs($waiter)->putJson($url, $changes)->assertForbidden();
        $this->actingAs($this->employee('admin'))->putJson($url, array_replace($changes, ['number' => 2]))->assertUnprocessable()->assertJsonValidationErrors('number');
        $this->putJson($url, $changes)->assertOk()->assertHeader('X-Guichi-Sections', 'service');
        $this->assertDatabaseHas('restaurant_tables', ['id' => $table, 'visit_id' => $visit] + $changes);
        $this->putJson($url, $changes)->assertOk();
        $this->actingAs($waiter)->getJson('/api/v1/board?sections[]=service')->assertJsonFragment(['id' => $table, 'number' => 99, 'visit_id' => $visit]);
    }

    public function test_a_manager_can_correct_a_permit_without_overlapping_another_or_changing_its_owner(): void
    {
        $this->seed();
        $waiter = $this->employee('mesero');
        $manager = $this->employee('gerente');
        $this->actingAs($manager);
        $url = '/api/v1/staff/'.$waiter->id.'/leave';
        $first = ['starts_at' => '2026-12-16T09:00', 'ends_at' => '2026-12-16T11:00', 'reason' => 'Trámite'];
        $second = ['starts_at' => '2026-12-16T12:00', 'ends_at' => '2026-12-16T13:00', 'reason' => 'Cita'];
        $id = $this->postJson($url, $first)->assertOk()->json('id');
        $this->postJson($url, $second)->assertOk();
        $this->putJson("$url/$id", $second)->assertConflict();
        $this->putJson('/api/v1/staff/'.$manager->id."/leave/$id", $first)->assertNotFound();
        $this->putJson("$url/$id", array_replace($first, ['reason' => 'Trámite reprogramado', 'ends_at' => '2026-12-16T11:30']))->assertOk()->assertHeader('X-Guichi-Sections', 'staff');
        $this->assertDatabaseHas('time_off', ['id' => $id, 'user_id' => $waiter->id, 'ends_at' => '2026-12-16 11:30:00', 'reason' => 'Trámite reprogramado']);
        $this->actingAs($waiter)->putJson("$url/$id", $first)->assertForbidden();
    }

    public function test_an_administrator_can_correct_manual_cash_during_the_open_shift_with_an_audit_trail(): void
    {
        $this->seed();
        $this->actingAs($this->employee('gerente'));
        $shift = $this->postJson('/api/v1/shifts', ['opening_cash' => 10000])->assertOk()->json('id');
        $original = ['kind' => 'egreso', 'amount' => 2000, 'description' => 'Ejemplo original', 'shift_id' => $shift, 'payments' => [['method' => 'efectivo', 'amount' => 2000]]];
        $entry = $this->postJson('/api/v1/cash', $original)->assertOk()->json('id');
        $changes = array_replace($original, ['amount' => 1500, 'description' => 'Monto corregido', 'payments' => [['method' => 'yape', 'amount' => 1500]], 'revision' => 0]);
        $url = "/api/v1/cash/$entry";
        $this->putJson($url, $changes)->assertForbidden();
        $admin = $this->employee('admin');
        $this->actingAs($admin)->putJson($url, $changes)->assertOk()->assertHeader('X-Guichi-Sections', 'finance');
        $this->putJson($url, $changes)->assertConflict();
        $this->assertDatabaseCount('cash_entries', 1);
        $this->assertDatabaseHas('payment_parts', ['entry_id' => $entry, 'method' => 'yape', 'amount' => -1500]);
        $this->assertDatabaseMissing('payment_parts', ['entry_id' => $entry, 'method' => 'efectivo']);
        $this->getJson('/api/v1/finance')->assertJsonPath('register.expected_cash', 10000)->assertJsonPath('entries.0.amount', -1500);
        $revision = $this->getJson("$url/edits")->assertOk()->assertJsonCount(1, 'edits')
            ->assertJsonPath('edits.0.editor', $admin->name)->assertJsonPath('edits.0.previous.amount', -2000)
            ->assertJsonPath('edits.0.previous.payments.0.method', 'efectivo')->json('edits.0.id');
        $this->postJson("/api/v1/shifts/$shift/close", ['counted_cash' => 10000, 'expected_cash' => 10000])->assertOk();
        $this->putJson($url, array_replace($changes, ['revision' => $revision]))->assertConflict();
    }

    public function test_salary_entries_are_not_editable_as_manual_movements(): void
    {
        $this->seed();
        $this->actingAs($this->employee('admin'));
        $employee = $this->employee('mesero');
        $base = '/api/v1/staff/'.$employee->id;
        $due = today()->toDateString();
        $this->putJson("$base/terms", ['amount' => 5000, 'frequency' => 'semanal', 'due_on' => $due])->assertOk();
        $shift = $this->postJson('/api/v1/shifts', ['opening_cash' => 10000])->assertOk()->json('id');
        $payment = ['shift_id' => $shift, 'amount' => 5000, 'payments' => [['method' => 'efectivo', 'amount' => 5000]]];
        $entry = $this->postJson("$base/pay", $payment + ['due_on' => $due])->assertOk()->json('id');

        $this->putJson("/api/v1/cash/$entry", $payment + ['kind' => 'egreso', 'description' => 'Intento de edición', 'revision' => 0])->assertConflict();
        $this->assertDatabaseHas('cash_entries', ['id' => $entry, 'kind' => 'sueldo', 'amount' => -5000]);
    }
}
