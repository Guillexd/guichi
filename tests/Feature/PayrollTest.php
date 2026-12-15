<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PayrollTest extends TestCase
{
    use RefreshDatabase;

    private function employee(string $login): User
    {
        return User::where('email', $login.'@guichi.test')->firstOrFail();
    }

    public function test_reminders_count_only_due_payments_using_the_restaurant_date_and_are_private_to_office_roles(): void
    {
        $this->seed();
        $this->travelTo(now()->setDate(2026, 12, 13)->setTime(23, 55));
        foreach (['mesero' => '2026-12-12', 'cocina' => '2026-12-13', 'cocina2' => '2026-12-14'] as $login => $date) {
            DB::table('salary_terms')->insert(['user_id' => $this->employee($login)->id, 'amount' => 5000, 'frequency' => 'semanal', 'due_on' => $date]);
        }

        foreach (['gerente', 'admin'] as $login) {
            $this->actingAs($this->employee($login))->getJson('/api/v1/board')->assertOk()
                ->assertJsonPath('payroll', ['today' => '2026-12-13', 'overdue' => 1, 'dueToday' => 1]);
        }
        $this->travel(10)->minutes();
        $this->getJson('/api/v1/board')->assertJsonPath('payroll', ['today' => '2026-12-14', 'overdue' => 2, 'dueToday' => 1]);

        foreach (['mesero', 'cocina'] as $login) {
            $this->actingAs($this->employee($login))->getJson('/api/v1/board')->assertOk()->assertJsonMissingPath('payroll');
            $this->getJson('/api/v1/staff/payments')->assertForbidden();
        }
    }

    public function test_registering_a_salary_updates_the_reminder_and_records_the_signed_expense_and_payment_details(): void
    {
        $this->seed();
        $this->travelTo(now()->setDate(2026, 12, 13)->setTime(14, 30));
        $manager = $this->employee('gerente');
        $employee = $this->employee('mesero');
        $this->actingAs($manager);
        $url = '/api/v1/staff/'.$employee->id;
        $period = ['due_on' => '2026-12-13', 'amount' => 16000];
        $this->putJson($url.'/terms', $period + ['frequency' => 'semanal'])->assertOk();
        $shift = $this->postJson('/api/v1/shifts', ['opening_cash' => 20000])->assertOk()->json('id');
        $id = $this->postJson($url.'/pay', $period + [
            'shift_id' => $shift,
            'payments' => [['method' => 'efectivo', 'amount' => 6000], ['method' => 'yape', 'amount' => 10000]],
        ])->assertOk()->assertJsonPath('next_due_on', '2026-12-20')->json('id');

        $this->assertDatabaseHas('cash_entries', ['id' => $id, 'employee_id' => $employee->id, 'shift_id' => $shift, 'kind' => 'sueldo', 'amount' => -16000]);
        $this->assertDatabaseHas('payment_parts', ['entry_id' => $id, 'method' => 'efectivo', 'amount' => -6000]);
        $this->getJson('/api/v1/board')->assertJsonPath('payroll.dueToday', 0);
        $this->getJson('/api/v1/staff')->assertJsonPath('payrollRevision', $id);
        $this->actingAs($this->employee('admin'))->getJson('/api/v1/staff/payments?employee_id='.$employee->id)->assertOk()
            ->assertExactJson(['has_more' => false, 'payments' => [[
                'id' => $id, 'employee' => $employee->name, 'registered_by' => $manager->name,
                'amount' => 16000, 'due_on' => '2026-12-13', 'paid_at' => '2026-12-13 14:30:00',
                'shift_id' => $shift, 'payment_method' => 'mixto',
                'parts' => [['method' => 'efectivo', 'amount' => 6000], ['method' => 'yape', 'amount' => 10000]],
            ]]]);
    }

    public function test_history_is_filterable_and_paginates_past_the_previous_limit_with_legacy_entries(): void
    {
        $this->getJson('/api/v1/staff/payments')->assertUnauthorized();
        $this->seed();
        $this->freezeTime();
        $manager = $this->employee('gerente');
        $employee = $this->employee('mesero');
        $this->actingAs($manager);
        $archived = $this->employee('cocina');
        $archived->forceFill(['name' => 'Zora de baja', 'status' => 'archived', 'archived_on' => '2025-01-31'])->save();
        DB::table('cash_entries')->insert(['employee_id' => $archived->id, 'user_id' => $manager->id, 'kind' => 'sueldo', 'amount' => -2000, 'pay_date' => '2025-01-01', 'created_at' => now(), 'description' => 'Pago histórico']);
        $rows = [];
        for ($i = 0; $i < 101; $i++) {
            $rows[] = ['employee_id' => $employee->id, 'user_id' => $manager->id, 'kind' => 'sueldo', 'amount' => -1000, 'pay_date' => now()->setDate(2025, 1, 1)->addDays($i)->toDateString(), 'created_at' => now(), 'description' => 'Pago histórico'];
        }
        DB::table('cash_entries')->insert($rows);
        DB::table('cash_entries')->insert(['employee_id' => $manager->id, 'user_id' => $manager->id, 'kind' => 'egreso', 'amount' => -1000, 'created_at' => now(), 'description' => 'Otro egreso']);

        $path = '/api/v1/staff/payments';
        $this->getJson($path)->assertOk()->assertJsonCount(20, 'payments')->assertJsonPath('has_more', true)
            ->assertJsonPath('payments.0.due_on', '2025-04-11');
        $this->getJson($path.'?employee_id='.$employee->id.'&page=6')->assertOk()
            ->assertJsonCount(1, 'payments')->assertJsonPath('has_more', false)
            ->assertJsonPath('payments.0.due_on', '2025-01-01')->assertJsonPath('payments.0.shift_id', null)
            ->assertJsonPath('payments.0.parts', []);
        $this->getJson($path.'?employee_id='.$manager->id)->assertExactJson(['has_more' => false, 'payments' => []]);
        $this->getJson($path.'?search=Zora+cocina')->assertOk()->assertJsonCount(1, 'payments')
            ->assertJsonPath('payments.0.employee', 'Zora de baja')->assertJsonPath('has_more', false);
        $this->getJson($path.'?search=%25')->assertExactJson(['has_more' => false, 'payments' => []]);
        $this->getJson($path.'?employee_id=0&page=0')->assertUnprocessable()->assertJsonValidationErrors(['employee_id', 'page']);
    }

    public function test_rejecting_a_payment_for_a_closed_shift_leaves_the_due_date_and_history_intact(): void
    {
        $this->seed();
        $this->freezeTime();
        $this->actingAs($this->employee('gerente'));
        $employee = $this->employee('mesero');
        $period = ['due_on' => today()->toDateString(), 'amount' => 5000];
        $url = '/api/v1/staff/'.$employee->id;
        $this->putJson($url.'/terms', $period + ['frequency' => 'semanal'])->assertOk();
        $shift = $this->postJson('/api/v1/shifts', ['opening_cash' => 20000])->assertOk()->json('id');
        $this->postJson('/api/v1/shifts/'.$shift.'/close', ['counted_cash' => 20000, 'expected_cash' => 20000])->assertOk();
        $this->postJson($url.'/pay', $period + ['shift_id' => $shift, 'payments' => [['method' => 'efectivo', 'amount' => 5000]]])->assertConflict();

        $this->assertDatabaseHas('salary_terms', ['user_id' => $employee->id, 'due_on' => $period['due_on']]);
        $this->getJson('/api/v1/staff/payments')->assertExactJson(['has_more' => false, 'payments' => []]);
    }
}
