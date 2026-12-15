<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\CashRegister;
use App\Services\Payroll;
use App\Services\StaffAccounts;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class OfficeController extends Controller
{
    public function __construct(private CashRegister $register, private Payroll $payroll) {}

    public function openShift(Request $request): array
    {
        $data = $request->validate(['opening_cash' => 'required|integer|between:0,2147483647']);

        return ['id' => $this->register->open($request->user()->id, $data['opening_cash'])];
    }

    public function closeShift(Request $request, int $shift): array
    {
        $data = $request->validate(['counted_cash' => 'required|integer|between:0,2147483647', 'expected_cash' => 'required|integer']);
        $this->register->close($shift, $request->user()->id, $data['counted_cash'], $data['expected_cash']);

        return ['ok' => true];
    }

    public function finance(Request $request): array
    {
        $data = $request->validate(['date' => 'nullable|date_format:Y-m-d']);
        $day = CarbonImmutable::parse($data['date'] ?? today())->startOfDay();
        $range = DB::table('cash_entries')->where('created_at', '>=', $day->subDays(6))->where('created_at', '<', $day->addDay());
        $daily = (clone $range)->selectRaw("DATE(created_at) as day, SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END) as income, SUM(CASE WHEN amount < 0 THEN -amount ELSE 0 END) as expense, SUM(CASE WHEN kind IN ('venta','abono') THEN amount ELSE 0 END) as sales, SUM(CASE WHEN kind = 'venta' THEN 1 ELSE 0 END) as checks")->groupByRaw('DATE(created_at)')->get()->keyBy('day');
        $days = [];
        for ($i = 6; $i >= 0; $i--) {
            $key = $day->subDays($i)->toDateString();
            $row = $daily->get($key);
            $days[] = ['day' => $key, 'income' => (int) ($row->income ?? 0), 'expense' => (int) ($row->expense ?? 0), 'sales' => (int) ($row->sales ?? 0), 'checks' => (int) ($row->checks ?? 0)];
        }
        $entries = (clone $range)->where('cash_entries.created_at', '>=', $day)->select('cash_entries.*')
            ->addSelect(['revision' => DB::table('cash_entry_edits')->whereColumn('cash_entry_id', 'cash_entries.id')->selectRaw('MAX(id)')])
            ->latest('cash_entries.id')->get();
        $parts = DB::table('payment_parts')->whereIn('entry_id', $entries->pluck('id'))->get(['entry_id', 'method', 'amount'])->groupBy('entry_id');
        $closed = $entries->where('kind', 'venta');
        $prior = (int) DB::table('visit_installments as i')->join('cash_entries as e', 'e.id', '=', 'i.entry_id')->whereIn('i.visit_id', $closed->pluck('visit_id'))->sum('e.amount');
        $ticketAverage = $closed->count() ? ($closed->sum('amount') + $prior) / $closed->count() : 0;
        foreach ($entries as $entry) {
            $entry->payments = $parts->get($entry->id, collect());
            $entry->revision = (int) $entry->revision;
        }
        $top = DB::table('cash_entries as c')->join('tickets as t', 'c.visit_id', '=', 't.visit_id')->join('ticket_lines as l', 'l.ticket_id', '=', 't.id')->join('products as p', 'p.id', '=', 'l.product_id')->whereBetween('c.created_at', [$day->subDays(6), $day->endOfDay()])->groupBy('p.id', 'p.name')->selectRaw('p.name, SUM(l.quantity) as units, SUM(l.quantity * l.price) as sales')->orderByDesc('units')->limit(5)->get();

        foreach ($top as $rank) {
            $rank->units = (int) $rank->units;
            $rank->sales = (int) $rank->sales;
        }

        return compact('days', 'entries', 'top', 'ticketAverage') + ['register' => $this->register->summary(), 'history' => $this->register->history()];
    }

    public function shift(int $shift): array
    {
        return $this->register->historyDetail($shift);
    }

    public function cash(Request $request): array
    {
        $data = $request->validate($this->manualMovementRules());
        $data['amount'] *= $data['kind'] === 'egreso' ? -1 : 1;

        return ['id' => DB::transaction(fn () => $this->register->record($data['shift_id'], ['kind' => $data['kind'], 'amount' => $data['amount'], 'description' => $data['description'], 'user_id' => $request->user()->id], $data['payments']), 3)];
    }

    private function manualMovementRules(): array
    {
        return ['kind' => 'required|in:ingreso,egreso', 'amount' => 'required|integer|between:1,100000000', 'description' => 'required|string|max:160'] + CashRegister::paymentRules();
    }

    public function editCash(Request $request, int $entry): array
    {
        $data = $request->validate($this->manualMovementRules() + ['revision' => 'required|integer|min:0']);
        $this->register->editManualMovement($entry, $request->user()->id, $data);

        return ['ok' => true];
    }

    public function cashEdits(int $entry): array
    {
        return ['edits' => $this->register->movementEdits($entry)];
    }

    public function staff(): array
    {
        $terms = DB::table('salary_terms')->get()->keyBy('user_id');
        $employees = User::with('roles')->orderBy('name')->get()->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $user->getRoleNames()->first(), 'status' => $user->status, 'archived_on' => $user->archived_on, 'terms' => $terms->get($user->id)]);
        $leaves = DB::table('time_off as t')->join('users as u', 't.user_id', '=', 'u.id')->orderByDesc('t.starts_at')->limit(100)->get(['t.*', 'u.name']);

        return compact('employees', 'leaves') + ['register' => $this->register->summary(), 'payrollRevision' => $this->payroll->latestPaymentId()];
    }

    public function salaryHistory(Request $request): array
    {
        $data = $request->validate(['employee_id' => 'sometimes|integer|exists:users,id', 'page' => 'sometimes|integer|between:1,1000000', 'search' => 'nullable|string|max:100']);

        return $this->payroll->history(isset($data['employee_id']) ? (int) $data['employee_id'] : null, (int) ($data['page'] ?? 1), $data['search'] ?? '');
    }

    public function employee(Request $request): array
    {
        $data = $request->validate(['name' => 'required|string|max:100', 'email' => 'required|email|max:190|unique:users', 'password' => 'required|string|min:12|max:72', 'role' => 'required|in:mesero,cocinero,gerente,administrador']);

        return DB::transaction(function () use ($data) {
            $user = User::create(collect($data)->except('role')->all());
            $user->assignRole($data['role']);

            return ['id' => $user->id];
        });
    }

    public function updateEmployee(Request $request, User $employee, StaffAccounts $accounts): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => ['required', 'email', 'max:190', Rule::unique('users')->ignore($employee)],
            'password' => 'nullable|string|min:12|max:72',
            'role' => ['required', Rule::in(StaffAccounts::ROLES)],
        ]);
        $accounts->update($employee, $request->user()->id, $data);

        return ['ok' => true];
    }

    public function employeeStatus(Request $request, User $employee, StaffAccounts $accounts): array
    {
        $data = $request->validate(['status' => 'required|in:active,suspended,archived']);
        $accounts->changeStatus($employee, $request->user()->id, $data['status']);

        return ['ok' => true];
    }

    public function terms(Request $request, User $employee): array
    {
        $data = $request->validate(['amount' => 'required|integer|between:1,100000000', 'frequency' => 'required|in:diario,semanal,quincenal,mensual', 'due_on' => 'required|date_format:Y-m-d']);
        DB::transaction(function () use ($employee, $data) {
            $user = User::lockForUpdate()->findOrFail($employee->id);
            abort_if($user->status === 'archived' && $data['due_on'] > $user->archived_on, 409, 'Solo puedes programar un pago final con fecha hasta el día de la baja.');
            abort_if(DB::table('cash_entries')->where('employee_id', $employee->id)->where('pay_date', '>=', $data['due_on'])->exists(), 409, 'La fecha debe ser posterior al último período pagado.');
            DB::table('salary_terms')->updateOrInsert(['user_id' => $employee->id], $data);
        });

        return ['ok' => true];
    }

    public function payPreview(User $employee): array
    {
        return $this->payroll->preview($employee);
    }

    public function pay(Request $request, User $employee): array
    {
        $data = $request->validate([
            'due_on' => 'required|date_format:Y-m-d',
            'amount' => 'required|integer|between:1,100000000',
            'discount_amount' => 'sometimes|integer|between:0,100000000',
            'adjustment' => 'missing',
        ] + CashRegister::paymentRules(allowEmpty: true));

        return $this->payroll->pay($employee, $request->user()->id, $data['shift_id'], $data['due_on'], $data['amount'], $data['payments'], $data['discount_amount'] ?? 0);
    }

    public function leave(Request $request, User $employee, ?int $leave = null): array
    {
        $data = $request->validate(['starts_at' => 'required|date', 'ends_at' => 'required|date|after:starts_at', 'reason' => 'required|string|max:140']);

        return DB::transaction(function () use ($data, $employee, $request, $leave) {
            $user = User::lockForUpdate()->findOrFail($employee->id);
            abort_if($leave === null && $user->status === 'archived', 409, 'La cuenta está dada de baja.');
            foreach (['starts_at', 'ends_at'] as $key) {
                $data[$key] = CarbonImmutable::parse($data[$key])->toDateTimeString();
            }
            $employeeLeaves = DB::table('time_off')->where('user_id', $employee->id);
            if ($leave !== null) {
                abort_unless((clone $employeeLeaves)->lockForUpdate()->find($leave), 404);
            }
            $overlaps = (clone $employeeLeaves)->when($leave !== null, fn ($query) => $query->where('id', '<>', $leave))
                ->where('starts_at', '<', $data['ends_at'])->where('ends_at', '>', $data['starts_at'])->exists();
            abort_if($overlaps, 409, 'Ya hay tiempo libre en ese horario.');

            if ($leave !== null) {
                $employeeLeaves->where('id', $leave)->update($data);

                return ['id' => $leave];
            }

            return ['id' => DB::table('time_off')->insertGetId($data + ['user_id' => $employee->id, 'author_id' => $request->user()->id])];
        });
    }
}
