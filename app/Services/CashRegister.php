<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashRegister
{
    public const METHODS = ['efectivo', 'yape', 'plin', 'billetera'];

    public static function paymentRules(bool $allowEmpty = false): array
    {
        return ['shift_id' => 'required|integer|min:1', 'payments' => $allowEmpty ? 'present|array|max:4' : 'required|array|min:1|max:4', 'payments.*' => 'required|array:method,amount', 'payments.*.method' => 'required|distinct|in:'.implode(',', self::METHODS), 'payments.*.amount' => 'required|integer|min:1|max:2147483647'];
    }

    private function lockedShift(): ?int
    {
        return DB::table('register_state')->where('id', 1)->lockForUpdate()->first()->shift_id;
    }

    public function open(int $actor, int $opening): int
    {
        return DB::transaction(function () use ($actor, $opening) {
            abort_if($this->lockedShift() !== null, 409, 'Ya hay un turno de caja abierto.');
            $id = DB::table('register_shifts')->insertGetId(['opened_by' => $actor, 'opened_at' => now(), 'opening_cash' => $opening]);
            DB::table('register_state')->where('id', 1)->update(['shift_id' => $id]);

            return $id;
        }, 3);
    }

    private function totals(int $shift): array
    {
        return DB::table('payment_parts as p')->join('cash_entries as e', 'e.id', '=', 'p.entry_id')->where('e.shift_id', $shift)->groupBy('p.method')->selectRaw('p.method, SUM(p.amount) as net')->pluck('net', 'method')->map(fn ($value) => (int) $value)->all();
    }

    public function summary(): array
    {
        $current = DB::table('register_shifts')->whereNull('closed_at')->first();
        $totals = $current ? $this->totals($current->id) : [];

        return ['shift' => $current, 'net_by_method' => (object) $totals, 'expected_cash' => $current ? $current->opening_cash + ($totals['efectivo'] ?? 0) : null, 'last_closed' => DB::table('register_shifts')->whereNotNull('closed_at')->latest('id')->first()];
    }

    public function history(int $limit = 15): array
    {
        $shifts = DB::table('register_shifts as s')
            ->leftJoin('users as o', 'o.id', '=', 's.opened_by')
            ->leftJoin('users as c', 'c.id', '=', 's.closed_by')
            ->whereNotNull('s.closed_at')
            ->orderByDesc('s.closed_at')
            ->orderByDesc('s.id')
            ->limit($limit)
            ->get(['s.*', 'o.name as opened_by_name', 'c.name as closed_by_name']);
        $totals = DB::table('cash_entries')
            ->whereIn('shift_id', $shifts->pluck('id'))
            ->groupBy('shift_id')
            ->selectRaw("shift_id, SUM(CASE WHEN kind IN ('venta','abono') THEN amount ELSE 0 END) as sales, SUM(CASE WHEN kind = 'abono' THEN amount ELSE 0 END) as installments, SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END) as income, SUM(CASE WHEN amount < 0 THEN -amount ELSE 0 END) as expense, SUM(amount) as net")
            ->get()
            ->keyBy('shift_id');

        return $shifts->map(function ($shift) use ($totals) {
            $sum = $totals->get($shift->id);

            return [
                'id' => $shift->id,
                'opened_at' => $shift->opened_at,
                'closed_at' => $shift->closed_at,
                'opening_cash' => (int) $shift->opening_cash,
                'counted_cash' => (int) $shift->counted_cash,
                'expected_cash' => (int) $shift->expected_cash,
                'difference' => (int) $shift->counted_cash - (int) $shift->expected_cash,
                'opened_by' => $shift->opened_by_name,
                'closed_by' => $shift->closed_by_name,
                'sales' => (int) ($sum->sales ?? 0),
                'installments' => (int) ($sum->installments ?? 0),
                'income' => (int) ($sum->income ?? 0),
                'expense' => (int) ($sum->expense ?? 0),
                'net' => (int) ($sum->net ?? 0),
            ];
        })->all();
    }

    public function historyDetail(int $id): array
    {
        $shift = DB::table('register_shifts as s')
            ->leftJoin('users as o', 'o.id', '=', 's.opened_by')
            ->leftJoin('users as c', 'c.id', '=', 's.closed_by')
            ->whereNotNull('s.closed_at')
            ->where('s.id', $id)
            ->first(['s.*', 'o.name as opened_by_name', 'c.name as closed_by_name']);
        abort_unless($shift, 404);

        $entries = DB::table('cash_entries')->where('shift_id', $id)->latest('id')->get();
        $parts = DB::table('payment_parts')->whereIn('entry_id', $entries->pluck('id'))->get(['entry_id', 'method', 'amount'])->groupBy('entry_id');
        foreach ($entries as $entry) {
            $entry->payments = $parts->get($entry->id, collect());
        }

        return [
            'shift' => [
                'id' => $shift->id,
                'opened_at' => $shift->opened_at,
                'closed_at' => $shift->closed_at,
                'opening_cash' => (int) $shift->opening_cash,
                'counted_cash' => (int) $shift->counted_cash,
                'expected_cash' => (int) $shift->expected_cash,
                'difference' => (int) $shift->counted_cash - (int) $shift->expected_cash,
                'opened_by' => $shift->opened_by_name,
                'closed_by' => $shift->closed_by_name,
            ],
            'entries' => $entries,
            'net_by_method' => (object) $this->totals($id),
        ];
    }

    public function close(int $id, int $actor, int $counted, int $expected): void
    {
        DB::transaction(function () use ($id, $actor, $counted, $expected) {
            abort_unless($this->lockedShift() === $id, 409, 'El turno cambió o ya se cerró.');
            $cash = (int) DB::table('register_shifts')->where('id', $id)->value('opening_cash') + ($this->totals($id)['efectivo'] ?? 0);
            abort_unless($cash === $expected, 409, 'El efectivo esperado cambió. Revisa el arqueo actualizado.');
            DB::table('register_shifts')->where('id', $id)->update(['closed_at' => now(), 'closed_by' => $actor, 'counted_cash' => $counted, 'expected_cash' => $cash]);
            DB::table('register_state')->where('id', 1)->update(['shift_id' => null]);
        }, 3);
    }

    /** Write one ledger entry and its signed allocations, inside the caller's business transaction. */
    public function record(int $shift, array $entry, array $payments): int
    {
        abort_unless($this->lockedShift() === $shift, 409, 'Abre caja o revisa el turno actual antes de registrar dinero.');
        $method = $this->validatedMethod($entry['amount'], $payments);
        $id = DB::table('cash_entries')->insertGetId($entry + ['shift_id' => $shift, 'created_at' => now(), 'payment_method' => $method]);
        $this->recordParts($id, $entry['amount'], $payments);

        return $id;
    }

    /** @param array{kind: string, amount: int, description: string, shift_id: int, revision: int, payments: list<array{method: string, amount: int}>} $data */
    public function editManualMovement(int $id, int $editor, array $data): void
    {
        DB::transaction(function () use ($id, $editor, $data) {
            $shift = $this->lockedShift();
            $entry = DB::table('cash_entries')->lockForUpdate()->find($id);
            abort_unless($entry, 404);
            abort_unless(in_array($entry->kind, ['ingreso', 'egreso'], true), 409, 'Solo se editan ingresos y egresos manuales.');
            abort_unless($shift !== null && $shift === (int) $data['shift_id'] && $shift === (int) $entry->shift_id, 409, 'Solo puedes editar movimientos del turno abierto.');
            $revision = (int) DB::table('cash_entry_edits')->where('cash_entry_id', $id)->max('id');
            abort_unless($revision === (int) $data['revision'], 409, 'El movimiento cambió. Vuelve a abrirlo antes de editarlo.');

            $amount = (int) $data['amount'] * ($data['kind'] === 'egreso' ? -1 : 1);
            $method = $this->validatedMethod($amount, $data['payments']);
            $previous = [
                'kind' => $entry->kind, 'amount' => (int) $entry->amount, 'description' => $entry->description,
                'payment_method' => $entry->payment_method,
                'payments' => DB::table('payment_parts')->where('entry_id', $id)->orderBy('method')->get(['method', 'amount']),
            ];
            DB::table('cash_entry_edits')->insert(['cash_entry_id' => $id, 'editor_id' => $editor, 'previous' => json_encode($previous, JSON_THROW_ON_ERROR), 'created_at' => now()]);
            DB::table('cash_entries')->where('id', $id)->update(['kind' => $data['kind'], 'amount' => $amount, 'description' => $data['description'], 'payment_method' => $method]);
            DB::table('payment_parts')->where('entry_id', $id)->delete();
            $this->recordParts($id, $amount, $data['payments']);
        }, 3);
    }

    public function movementEdits(int $id): array
    {
        abort_unless(DB::table('cash_entries')->where('id', $id)->exists(), 404);

        return DB::table('cash_entry_edits as e')->join('users as u', 'e.editor_id', '=', 'u.id')->where('e.cash_entry_id', $id)
            ->latest('e.id')->limit(25)->get(['e.id', 'e.created_at', 'e.previous', 'u.name as editor'])->map(fn ($edit) => [
                'id' => $edit->id, 'created_at' => $edit->created_at, 'editor' => $edit->editor,
                'previous' => json_decode($edit->previous, true, flags: JSON_THROW_ON_ERROR),
            ])->all();
    }

    private function validatedMethod(int $amount, array $payments): ?string
    {
        if (array_sum(array_column($payments, 'amount')) !== abs($amount)) {
            throw ValidationException::withMessages(['payments' => 'Los importes por medio deben sumar exactamente el total.']);
        }

        return match (count($payments)) {
            0 => null,
            1 => $payments[0]['method'],
            default => 'mixto',
        };
    }

    private function recordParts(int $id, int $amount, array $payments): void
    {
        foreach ($payments as $part) {
            DB::table('payment_parts')->insert(['entry_id' => $id, 'method' => $part['method'], 'amount' => ($amount < 0 ? -1 : 1) * $part['amount']]);
        }
    }
}
