<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use stdClass;

class DiningRoom
{
    public function open(array $tables, int $waiter): int
    {
        return DB::transaction(function () use ($tables, $waiter) {
            $rows = DB::table('restaurant_tables')->whereIn('id', $tables)->orderBy('id')->lockForUpdate()->get();
            abort_if($rows->count() !== count($tables) || $rows->whereNotNull('visit_id')->isNotEmpty(), 409, 'Una de las mesas ya está ocupada.');
            $id = DB::table('visits')->insertGetId(['waiter_id' => $waiter, 'opened_at' => now()]);
            DB::table('restaurant_tables')->whereIn('id', $tables)->update(['visit_id' => $id, 'last_paid_at' => null]);

            return $id;
        }, 3);
    }

    private function lockVisit(int $id, bool $allowInRegister = false): stdClass
    {
        $visit = DB::table('visits')->lockForUpdate()->find($id);
        abort_unless($visit && ! $visit->closed_at, 409, 'La cuenta ya no está abierta.');
        abort_if(! $allowInRegister && $visit->sent_to_register_at, 409, 'Esta cuenta ya está en caja.');

        return $visit;
    }

    public function join(int $visit, int $table, ?int $expectedVisit): void
    {
        DB::transaction(function () use ($visit, $table, $expectedVisit) {
            $this->lockVisit($visit);
            if ($expectedVisit !== null) {
                abort_if($visit === $expectedVisit, 422, 'Ya pertenecen al mismo grupo.');
                $this->lockVisit($expectedVisit);
            }
            $other = DB::table('restaurant_tables')->lockForUpdate()->find($table);
            abort_unless($other && $other->visit_id === $expectedVisit, 409, 'La ocupación cambió. Revisa el salón.');
            if ($expectedVisit === null) {
                DB::table('restaurant_tables')->where('id', $table)->update(['visit_id' => $visit]);
            } else {
                DB::table('restaurant_tables')->where('visit_id', $expectedVisit)->update(['visit_id' => $visit]);
                DB::table('tickets')->where('visit_id', $expectedVisit)->update(['visit_id' => $visit]);
                DB::table('visit_installments')->where('visit_id', $expectedVisit)->update(['visit_id' => $visit]);
                DB::table('visits')->where('id', $expectedVisit)->update(['closed_at' => now()]);
            }
        }, 3);
    }

    /** Replace the pending ticket and book only the ingredient difference, atomically. */
    public function writeTicket(int $visit, int $waiter, array $items, string $note, ?int $ticket = null, ?int $version = null): int
    {
        return DB::transaction(function () use ($visit, $waiter, $items, $note, $ticket, $version) {
            $this->lockVisit($visit);
            $old = collect();
            if ($ticket !== null) {
                $current = DB::table('tickets')->lockForUpdate()->find($ticket);
                abort_unless($current && $current->visit_id === $visit && $current->status === 'pendiente' && $current->version === $version, 409, 'La comanda cambió o ya está en cocina. Revisa la última versión.');
                $old = DB::table('ticket_lines')->where('ticket_id', $ticket)->get()->keyBy('product_id');
            } else {
                $ticket = DB::table('tickets')->insertGetId(['visit_id' => $visit, 'waiter_id' => $waiter, 'status' => 'pendiente', 'created_at' => now(), 'updated_at' => now()]);
            }
            $new = collect($items)->pluck('quantity', 'product_id');
            $ids = $old->keys()->merge($new->keys())->unique();
            $products = DB::table('products')->whereIn('id', $ids)->pluck('price', 'id');
            $recipes = DB::table('recipes')->whereIn('product_id', $ids)->get()->groupBy('product_id');
            $deltas = [];
            foreach ($ids as $id) {
                abort_unless($recipes->has($id) && $products->has($id), 422, 'Producto sin receta disponible.');
                $change = ($old->get($id)->quantity ?? 0) - $new->get($id, 0);
                foreach ($recipes[$id] as $part) {
                    $deltas[$part->ingredient_id] = ($deltas[$part->ingredient_id] ?? 0) + $change * $part->quantity;
                }
            }
            ksort($deltas);
            foreach ($deltas as $ingredient => $delta) {
                if ($delta !== 0) {
                    $this->moveStock($ingredient, $delta, $waiter, "Comanda #{$ticket}");
                }
            }
            DB::table('ticket_lines')->where('ticket_id', $ticket)->delete();
            foreach ($new as $id => $qty) {
                DB::table('ticket_lines')->insert(['ticket_id' => $ticket, 'product_id' => $id, 'quantity' => $qty, 'price' => $old->get($id)->price ?? $products[$id]]);
            }
            DB::table('tickets')->where('id', $ticket)->update(['note' => $note, 'version' => ($version ?? 0) + 1, 'status' => $new->isEmpty() ? 'anulada' : 'pendiente', 'updated_at' => now()]);

            return $ticket;
        }, 3);
    }

    /** Called inside a transaction. Quantities are integral units, grams or millilitres. */
    public function moveStock(int $id, int $delta, int $actor, string $reason): void
    {
        $ingredient = DB::table('ingredients')->lockForUpdate()->find($id);
        abort_unless($ingredient, 404);
        abort_if($ingredient->stock + $delta < 0, 409, "Stock insuficiente: {$ingredient->name} ({$ingredient->stock} {$ingredient->unit} disponibles).");
        DB::table('ingredients')->where('id', $id)->increment('stock', $delta);
        DB::table('stock_movements')->insert(['ingredient_id' => $id, 'delta' => $delta, 'user_id' => $actor, 'reason' => $reason, 'created_at' => now()]);
    }

    public function advance(int $ticket, string $action, int $actor, int $version): void
    {
        $query = DB::table('tickets')->where('id', $ticket)->where('version', $version);
        $changes = match ($action) {
            'claim' => ['status' => 'preparando', 'cook_id' => $actor],
            'ready' => ['status' => 'lista'],
            'serve' => ['status' => 'servida'],
        };
        match ($action) {
            'claim' => $query->where('status', 'pendiente')->whereNull('cook_id'),
            'ready' => $query->where('status', 'preparando')->where('cook_id', $actor),
            'serve' => $query->where('status', 'lista'),
        };
        $updated = $query->update($changes + ['version' => $version + 1, 'updated_at' => now()]);
        abort_unless($updated, 409, 'Comanda actualizada por otra persona o asignada a otro cocinero.');
    }

    private function verifiedTotal(int $visit, int $expected): int
    {
        $tickets = DB::table('tickets')->where('visit_id', $visit)->lockForUpdate()->get();
        abort_if($tickets->whereNotIn('status', ['servida', 'anulada'])->isNotEmpty(), 409, 'Entrega todas las comandas antes de enviar la cuenta a caja.');
        $total = (int) DB::table('ticket_lines')->whereIn('ticket_id', $tickets->where('status', 'servida')->pluck('id'))->sum(DB::raw('quantity * price'));
        $total -= (int) DB::table('visit_installments as i')->join('cash_entries as e', 'i.entry_id', '=', 'e.id')->where('i.visit_id', $visit)->sum('e.amount');
        abort_if($expected !== $total, 409, 'El total cambió. Revisa la cuenta de nuevo.');

        return $total;
    }

    public function sendToRegister(int $visit, int $expected): void
    {
        DB::transaction(function () use ($visit, $expected) {
            $this->lockVisit($visit);
            if ($this->verifiedTotal($visit, $expected) === 0) {
                DB::table('restaurant_tables')->where('visit_id', $visit)->update(['visit_id' => null, 'last_paid_at' => null]);
                DB::table('visits')->where('id', $visit)->update(['closed_at' => now()]);

                return;
            }
            DB::table('visits')->where('id', $visit)->update(['sent_to_register_at' => now()]);
        }, 3);
    }

    public function checkout(int $visit, int $actor, int $expected, int $shift, array $payments): void
    {
        DB::transaction(function () use ($visit, $actor, $expected, $shift, $payments) {
            $account = $this->lockVisit($visit, true);
            abort_unless($account->sent_to_register_at, 409, 'Envía primero la cuenta desde el salón.');
            $total = $this->verifiedTotal($visit, $expected);
            $this->settle($visit, $actor, $total, $shift, $payments);
        }, 3);
    }

    public function payAtTable(int $visit, int $actor, array $data): array
    {
        return DB::transaction(function () use ($visit, $actor, $data) {
            $this->lockVisit($visit, true);
            $balance = $this->verifiedTotal($visit, (int) $data['balance']);
            $amount = (int) $data['amount'];
            abort_if($amount > $balance, 422, 'El pago supera el saldo pendiente.');
            $tables = DB::table('restaurant_tables')->where('visit_id', $visit)->orderBy('id')->lockForUpdate()->get();
            $payer = $tables->firstWhere('id', (int) $data['table_id']);
            abort_unless($payer && $tables->pluck('id')->sort()->values()->all() === collect($data['group'])->map(fn ($id) => (int) $id)->sort()->values()->all(), 409, 'El grupo de mesas cambió. Revisa la cuenta.');
            abort_if(DB::table('visit_installments')->where('operation', $data['operation'])->exists(), 409, 'Este pago ya se registró.');
            if ($amount === $balance) {
                $this->settle($visit, $actor, $balance, $data['shift_id'], $data['payments']);

                return ['closed' => true, 'remaining' => 0];
            }
            abort_if($data['release'] && $tables->count() === 1, 422, 'Debe quedar una mesa con el saldo pendiente.');
            $entry = app(CashRegister::class)->record($data['shift_id'], ['kind' => 'abono', 'amount' => $amount, 'description' => "Abono cuenta #{$visit} · Mesa {$payer->number}", 'user_id' => $actor], $data['payments']);
            DB::table('visit_installments')->insert(['entry_id' => $entry, 'visit_id' => $visit, 'operation' => $data['operation'], 'table_id' => $payer->id]);
            if ($data['release']) {
                DB::table('restaurant_tables')->where('id', $payer->id)->update(['visit_id' => null, 'last_paid_at' => now()]);
            }

            return ['closed' => false, 'remaining' => $balance - $amount];
        }, 3);
    }

    private function settle(int $visit, int $actor, int $total, int $shift, array $payments): void
    {
        $tables = DB::table('restaurant_tables')->where('visit_id', $visit)->orderBy('number')->pluck('number')->implode(' + ');
        app(CashRegister::class)->record($shift, ['kind' => 'venta', 'amount' => $total, 'description' => "Cuenta #{$visit} · Mesa {$tables}", 'user_id' => $actor, 'visit_id' => $visit], $payments);
        $notes = app(SaleNotes::class);
        DB::table('sale_receipts')->insert(['visit_id' => $visit, 'snapshot' => json_encode($notes->fromSale($visit), JSON_THROW_ON_ERROR)]);
        DB::table('restaurant_tables')->where('visit_id', $visit)->update(['visit_id' => null, 'last_paid_at' => $total > 0 ? now() : null]);
        DB::table('visits')->where('id', $visit)->update(['closed_at' => now()]);
    }
}
