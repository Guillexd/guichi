<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class Payroll
{
    public function __construct(private CashRegister $register) {}

    /** @return array{today: string, overdue: int, dueToday: int} */
    public function reminders(): array
    {
        $today = today()->toDateString();
        $counts = DB::table('salary_terms as s')->join('users as u', 'u.id', '=', 's.user_id')->where('due_on', '<=', $today)
            ->where(fn (Builder $query) => $query->where('u.status', '<>', 'archived')->orWhereColumn('s.due_on', '<=', 'u.archived_on'))
            ->selectRaw('COUNT(CASE WHEN due_on < ? THEN 1 END) as overdue, COUNT(CASE WHEN due_on = ? THEN 1 END) as due_today', [$today, $today])
            ->first();

        return ['today' => $today, 'overdue' => (int) $counts->overdue, 'dueToday' => (int) $counts->due_today];
    }

    private function entries(): Builder
    {
        return DB::table('cash_entries as c')->where('c.kind', 'sueldo')->whereNotNull('c.employee_id');
    }

    public function latestPaymentId(): int
    {
        return (int) $this->entries()->max('c.id');
    }

    /** @return array{payments: list<array<string, mixed>>, has_more: bool} */
    public function history(?int $employee, int $page, string $search = ''): array
    {
        $query = $this->entries()
            ->join('users as employee', 'employee.id', '=', 'c.employee_id')
            ->join('users as actor', 'actor.id', '=', 'c.user_id')
            ->leftJoin('salary_adjustments as a', 'a.entry_id', '=', 'c.id')
            ->when($employee !== null, fn (Builder $query) => $query->where('c.employee_id', $employee));
        foreach (preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $pattern = '%'.strtr($word, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn (Builder $query) => $query->whereRaw("employee.name LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("employee.email LIKE ? ESCAPE '!'", [$pattern]));
        }
        $entries = $query->orderByDesc('c.id')
            ->simplePaginate(20, ['c.id', 'employee.name as employee', 'actor.name as registered_by', 'c.amount', 'c.pay_date', 'c.created_at', 'c.shift_id', 'c.payment_method', 'a.gross_amount', 'a.discount_amount', 'a.scheduled_minutes', 'a.period_start', 'a.period_end', 'a.leaves'], 'page', $page);
        $parts = DB::table('payment_parts')->whereIn('entry_id', $entries->getCollection()->pluck('id'))
            ->orderBy('method')->get(['entry_id', 'method', 'amount'])->groupBy('entry_id');

        return [
            'has_more' => $entries->hasMorePages(),
            'payments' => $entries->getCollection()->map(fn ($entry) => [
                'id' => (int) $entry->id,
                'employee' => $entry->employee,
                'registered_by' => $entry->registered_by,
                'amount' => abs((int) $entry->amount),
                'due_on' => $entry->pay_date,
                'paid_at' => $entry->created_at,
                'shift_id' => $entry->shift_id === null ? null : (int) $entry->shift_id,
                'payment_method' => $entry->payment_method,
                'parts' => $parts->get($entry->id, collect())->map(fn ($part) => ['method' => $part->method, 'amount' => abs((int) $part->amount)])->all(),
            ] + ($entry->gross_amount === null ? [] : ['adjustment' => [
                'gross_amount' => (int) $entry->gross_amount,
                'discount_amount' => (int) $entry->discount_amount,
                'scheduled_minutes' => (int) $entry->scheduled_minutes,
                'period_start' => $entry->period_start,
                'period_end' => $entry->period_end,
                'leaves' => json_decode($entry->leaves, true, flags: JSON_THROW_ON_ERROR),
            ]]))->all(),
        ];
    }

    public function preview(User $employee): array
    {
        $terms = DB::table('salary_terms')->where('user_id', $employee->id)->first();
        abort_unless($terms, 409, 'El empleado no tiene un sueldo programado.');
        $this->guardDueDate($employee, $terms->due_on);

        $start = $this->periodStart($employee->id, $terms);
        $elapsedEnd = CarbonImmutable::parse($terms->due_on)->startOfDay()->addDay()->min(CarbonImmutable::now());
        $leaves = DB::table('time_off')->where('user_id', $employee->id)
            ->where('starts_at', '<', $elapsedEnd->toDateTimeString())->where('ends_at', '>', $start->toDateTimeString())
            ->orderBy('starts_at')->get(['id', 'starts_at', 'ends_at', 'reason']);

        return ['gross_amount' => (int) $terms->amount, 'period_start' => $start->toDateString(), 'period_end' => $terms->due_on, 'leaves' => $leaves];
    }

    private function guardDueDate(User $employee, string $dueOn): void
    {
        abort_if($employee->status === 'archived' && $dueOn > $employee->archived_on, 409, 'Este período es posterior a la baja del empleado.');
        abort_if($dueOn > today()->toDateString(), 422, 'Todavía no vence este pago.');
    }

    private function periodStart(int $employee, stdClass $terms): CarbonImmutable
    {
        $due = CarbonImmutable::parse($terms->due_on)->startOfDay();
        $previous = $this->entries()->where('c.employee_id', $employee)->where('c.pay_date', '<', $terms->due_on)->max('c.pay_date');

        return ($previous ? CarbonImmutable::parse($previous) : match ($terms->frequency) {
            'diario' => $due->subDay(), 'semanal' => $due->subWeek(), 'quincenal' => $due->subDays(15), 'mensual' => $due->subMonthNoOverflow(),
        })->addDay()->startOfDay();
    }

    /**
     * @param  list<array{method: string, amount: int}>  $payments
     * @return array{ok: true, id: int, next_due_on: ?string, net_amount: int}
     */
    public function pay(User $employee, int $actor, int $shift, string $dueOn, int $amount, array $payments, int $discount = 0): array
    {
        return DB::transaction(function () use ($employee, $actor, $shift, $dueOn, $amount, $payments, $discount) {
            $user = User::lockForUpdate()->findOrFail($employee->id);
            $terms = DB::table('salary_terms')->where('user_id', $employee->id)->lockForUpdate()->first();
            abort_unless($terms && $terms->due_on === $dueOn && (int) $terms->amount === $amount, 409, 'Las condiciones cambiaron o ya se pagó el período.');
            $this->guardDueDate($user, $dueOn);
            $due = CarbonImmutable::parse($terms->due_on);
            $next = match ($terms->frequency) {
                'diario' => $due->addDay(), 'semanal' => $due->addWeek(), 'quincenal' => $due->addDays(15), 'mensual' => $due->addMonthNoOverflow(),
            };
            if ($discount < 0 || $discount > $amount) {
                throw ValidationException::withMessages(['discount_amount' => 'El descuento debe estar entre cero y el sueldo base.']);
            }
            $periodStart = $discount > 0 ? $this->periodStart($employee->id, $terms)->toDateString() : null;
            $net = $amount - $discount;
            $description = "Sueldo {$terms->frequency} · {$employee->name}".($net === 0 ? ' · Sin desembolso' : ($discount > 0 ? ' · Con descuento' : ''));
            $id = $this->register->record($shift, ['kind' => 'sueldo', 'amount' => -$net, 'description' => $description, 'employee_id' => $employee->id, 'pay_date' => $terms->due_on, 'user_id' => $actor], $payments);
            if ($periodStart !== null) {
                // Keep the original adjustment columns for previously settled payroll.
                DB::table('salary_adjustments')->insert(['entry_id' => $id, 'gross_amount' => $amount, 'discount_amount' => $discount, 'scheduled_minutes' => 0, 'period_start' => $periodStart, 'period_end' => $dueOn, 'leaves' => '[]']);
            }
            DB::table('salary_terms')->where('user_id', $employee->id)->update(['due_on' => $next->toDateString()]);

            return ['ok' => true, 'id' => $id, 'next_due_on' => $user->status === 'archived' && $next->toDateString() > $user->archived_on ? null : $next->toDateString(), 'net_amount' => $net];
        }, 3);
    }
}
