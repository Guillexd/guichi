<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalaryAdjustmentsTest extends TestCase
{
    use RefreshDatabase;

    private function employee(string $login): User
    {
        return User::where('email', $login.'@guichi.test')->firstOrFail();
    }

    public function test_salary_payment_records_the_exact_manual_discount_and_posts_only_the_net_to_cash(): void
    {
        $this->seed();
        $this->travelTo(now()->setDate(2026, 12, 13)->setTime(15, 0));
        $employee = $this->employee('mesero');
        $manager = $this->employee('gerente');
        $url = '/api/v1/staff/'.$employee->id;
        $this->actingAs($employee)->getJson($url.'/pay')->assertForbidden();
        $this->actingAs($manager);
        $period = ['due_on' => '2026-12-13', 'amount' => 60000];
        $this->putJson($url.'/terms', $period + ['frequency' => 'semanal'])->assertOk();
        $this->postJson($url.'/leave', ['starts_at' => '2026-12-11T12:00', 'ends_at' => '2026-12-11T16:00', 'reason' => 'Salida de emergencia'])->assertOk();
        $this->postJson('/api/v1/staff/'.$this->employee('cocina')->id.'/leave', ['starts_at' => '2026-12-11T12:00', 'ends_at' => '2026-12-11T18:00', 'reason' => 'Otro empleado'])->assertOk();
        $this->getJson($url.'/pay')->assertOk()->assertJsonPath('period_start', '2026-12-07')
            ->assertJsonPath('period_end', '2026-12-13')->assertJsonCount(1, 'leaves')
            ->assertJsonPath('leaves.0.reason', 'Salida de emergencia')->assertJsonMissingPath('leaves.0.available_minutes');

        $shift = $this->postJson('/api/v1/shifts', ['opening_cash' => 60000])->assertOk()->json('id');
        $command = $period + ['shift_id' => $shift, 'payments' => [['method' => 'efectivo', 'amount' => 55425]]];
        $this->postJson($url.'/pay', $command + ['adjustment' => ['scheduled_minutes' => 2400]])->assertUnprocessable()->assertJsonValidationErrors('adjustment');
        $this->postJson($url.'/pay', $command + ['discount_amount' => -1])->assertUnprocessable()->assertJsonValidationErrors('discount_amount');
        $this->postJson($url.'/pay', $command + ['discount_amount' => 60001])->assertUnprocessable()->assertJsonValidationErrors('discount_amount');
        $this->postJson($url.'/pay', $command + ['discount_amount' => 4000])->assertUnprocessable()->assertJsonValidationErrors('payments');
        $entry = $this->postJson($url.'/pay', $command + ['discount_amount' => 4575])->assertOk()->assertJsonPath('net_amount', 55425)->json('id');

        $this->assertDatabaseHas('cash_entries', ['id' => $entry, 'amount' => -55425, 'shift_id' => $shift]);
        $this->getJson('/api/v1/finance')->assertJsonPath('register.expected_cash', 4575);
        $this->getJson('/api/v1/staff/payments?employee_id='.$employee->id)->assertOk()
            ->assertJsonPath('payments.0.adjustment.gross_amount', 60000)
            ->assertJsonPath('payments.0.adjustment.discount_amount', 4575)
            ->assertJsonPath('payments.0.amount', 55425)
            ->assertJsonCount(0, 'payments.0.adjustment.leaves');
        $this->postJson($url.'/pay', $command + ['discount_amount' => 4575])->assertConflict();
    }

    public function test_full_manual_discount_needs_no_disbursement_and_a_leave_does_not_apply_a_discount_by_itself(): void
    {
        $this->seed();
        $this->travelTo(now()->setDate(2026, 12, 13)->setTime(23, 0));
        $this->actingAs($this->employee('admin'));
        $employee = $this->employee('mesero');
        $url = '/api/v1/staff/'.$employee->id;
        $terms = ['due_on' => '2026-12-13', 'amount' => 8000];
        $this->putJson($url.'/terms', $terms + ['frequency' => 'diario'])->assertOk();
        $shift = $this->postJson('/api/v1/shifts', ['opening_cash' => 20000])->assertOk()->json('id');
        $entry = $this->postJson($url.'/pay', $terms + ['shift_id' => $shift, 'payments' => [], 'discount_amount' => 8000])->assertOk()->assertJsonPath('net_amount', 0)->json('id');
        $this->assertDatabaseHas('cash_entries', ['id' => $entry, 'amount' => 0, 'payment_method' => null]);
        $this->assertDatabaseMissing('payment_parts', ['entry_id' => $entry]);
        $this->getJson('/api/v1/finance')->assertJsonPath('register.expected_cash', 20000);

        $this->travel(1)->day();
        $this->postJson($url.'/leave', ['starts_at' => '2026-12-14T12:00', 'ends_at' => '2026-12-14T16:00', 'reason' => 'Permiso de tarde'])->assertOk();
        $this->postJson($url.'/pay', ['due_on' => '2026-12-14', 'amount' => 8000, 'shift_id' => $shift, 'payments' => [['method' => 'efectivo', 'amount' => 8000]]])->assertOk()->assertJsonPath('net_amount', 8000);

        $this->getJson('/api/v1/staff/payments?employee_id='.$employee->id)->assertJsonMissingPath('payments.0.adjustment');
    }
}
