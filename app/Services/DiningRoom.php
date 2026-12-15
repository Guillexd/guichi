<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use stdClass;

class DiningRoom
{
    /** @param array{number: int, seats: int, zone: string} $data */
    public function saveTable(?int $id, array $data): int
    {
        return DB::transaction(function () use ($id, $data) {
            if ($id === null) {
                return DB::table('restaurant_tables')->insertGetId($data);
            }

            abort_unless(DB::table('restaurant_tables')->lockForUpdate()->find($id), 404);
            DB::table('restaurant_tables')->where('id', $id)->update($data);

            return $id;
        }, 3);
    }

    public function changeTableStatus(int $id, string $status): void
    {
        DB::transaction(function () use ($id, $status) {
            $table = DB::table('restaurant_tables')->lockForUpdate()->find($id);
            abort_unless($table, 404);
            abort_if($status !== 'active' && $table->visit_id !== null, 409, 'Cierra la cuenta de la mesa antes de suspenderla o archivarla.');
            DB::table('restaurant_tables')->where('id', $id)->update(['status' => $status]);
        }, 3);
    }

    public function removeTable(int $id): void
    {
        DB::transaction(function () use ($id) {
            $table = DB::table('restaurant_tables')->lockForUpdate()->find($id);
            abort_unless($table, 404);
            abort_if($table->visit_id !== null, 409, 'Cierra la cuenta antes de eliminar la mesa.');
            abort_if($table->last_paid_at || DB::table('tickets')->where('table_id', $id)->exists() || DB::table('visit_installments')->where('table_id', $id)->exists(), 409, 'Esta mesa tiene historial. Archívala para conservar sus comandas y pagos.');
            DB::table('restaurant_tables')->where('id', $id)->delete();
        }, 3);
    }

    public function open(array $tables, int $waiter): int
    {
        return DB::transaction(function () use ($tables, $waiter) {
            $rows = DB::table('restaurant_tables')->whereIn('id', $tables)->orderBy('id')->lockForUpdate()->get();
            abort_if($rows->count() !== count($tables) || $rows->whereNotNull('visit_id')->isNotEmpty(), 409, 'Una de las mesas ya está ocupada.');
            abort_if($rows->contains(fn ($table) => $table->status !== 'active'), 409, 'Una de las mesas está suspendida o archivada.');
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
            abort_unless($other->status === 'active', 409, 'Solo se pueden unir mesas activas.');
            $this->identifySingleTableTickets($visit);
            if ($expectedVisit === null) {
                DB::table('restaurant_tables')->where('id', $table)->update(['visit_id' => $visit]);
            } else {
                $this->identifySingleTableTickets($expectedVisit);
                DB::table('restaurant_tables')->where('visit_id', $expectedVisit)->update(['visit_id' => $visit]);
                DB::table('tickets')->where('visit_id', $expectedVisit)->update(['visit_id' => $visit]);
                DB::table('visit_installments')->where('visit_id', $expectedVisit)->update(['visit_id' => $visit]);
                DB::table('visits')->where('id', $expectedVisit)->update(['closed_at' => now()]);
            }
        }, 3);
    }

    private function identifySingleTableTickets(int $visit): void
    {
        $tables = DB::table('restaurant_tables')->where('visit_id', $visit)->limit(2)->pluck('id');
        if ($tables->count() === 1) {
            DB::table('tickets')->where('visit_id', $visit)->whereNull('table_id')->update(['table_id' => $tables->first()]);
        }
    }

    /**
     * @param  list<int>  $group
     * @param  list<array{id: int, version: int, move: bool}>  $assignments
     * @return array{visit_id: ?int}
     */
    public function split(int $visit, int $table, int $actor, array $group, array $assignments): array
    {
        return DB::transaction(function () use ($visit, $table, $actor, $group, $assignments) {
            $this->lockVisit($visit);
            $tables = DB::table('restaurant_tables')->where('visit_id', $visit)->orderBy('id')->lockForUpdate()->pluck('id');
            $expected = collect($group)->map(fn ($id) => (int) $id)->sort()->values();
            abort_unless($tables->count() > 1 && $tables->contains($table) && $tables->all() === $expected->all(), 409, 'El grupo cambió. Revisa las mesas antes de separarlas.');
            abort_if(DB::table('visit_installments')->where('visit_id', $visit)->exists(), 409, 'La cuenta ya tiene abonos. No se puede separar sin repartir esos pagos.');

            $tickets = DB::table('tickets')->where('visit_id', $visit)->orderBy('id')->lockForUpdate()->get();
            $choices = collect($assignments)->keyBy('id');
            abort_unless($choices->count() === $tickets->count() && $tickets->every(fn ($ticket) => (int) ($choices->get($ticket->id)['version'] ?? 0) === (int) $ticket->version), 409, 'Las comandas cambiaron. Revisa cuáles deben moverse.');
            $new = null;
            if ($choices->contains(fn ($choice) => (bool) $choice['move'])) {
                $new = DB::table('visits')->insertGetId(['waiter_id' => $actor, 'opened_at' => now()]);
            }
            $remaining = $tables->reject(fn ($id) => (int) $id === $table);
            foreach ($tickets as $ticket) {
                $move = (bool) $choices[$ticket->id]['move'];
                $destination = $move ? $table : ($remaining->count() === 1 ? $remaining->first() : ($remaining->contains($ticket->table_id) ? $ticket->table_id : null));
                if ($move || $destination !== $ticket->table_id) {
                    DB::table('tickets')->where('id', $ticket->id)->update([
                        'visit_id' => $move ? $new : $visit,
                        'table_id' => $destination,
                        'version' => $ticket->version + 1,
                        'updated_at' => now(),
                    ]);
                }
            }
            DB::table('restaurant_tables')->where('id', $table)->update(['visit_id' => $new, 'last_paid_at' => null]);

            return ['visit_id' => $new];
        }, 3);
    }

    /** Replace the pending ticket and book only the ingredient difference, atomically. */
    public function writeTicket(int $visit, int $waiter, array $items, string $note, ?int $ticket = null, ?int $version = null, ?int $table = null): int
    {
        return DB::transaction(function () use ($visit, $waiter, $items, $note, $ticket, $version, $table) {
            $this->lockVisit($visit);
            $old = collect();
            if ($ticket !== null) {
                $current = DB::table('tickets')->lockForUpdate()->find($ticket);
                abort_unless($current && $current->visit_id === $visit && $current->status === 'pendiente' && $current->version === $version, 409, 'La comanda cambió o ya está en cocina. Revisa la última versión.');
                $old = DB::table('ticket_lines')->where('ticket_id', $ticket)->get()->keyBy('product_id');
            } else {
                $available = DB::table('restaurant_tables')->where('visit_id', $visit);
                if ($table !== null) {
                    abort_unless($available->where('id', $table)->exists(), 409, 'La mesa ya no pertenece a la cuenta. Vuelve a abrir la comanda.');
                } else {
                    $tables = $available->limit(2)->pluck('id');
                    $table = $tables->count() === 1 ? $tables->first() : null;
                }
                $ticket = DB::table('tickets')->insertGetId(['visit_id' => $visit, 'table_id' => $table, 'waiter_id' => $waiter, 'status' => 'pendiente', 'created_at' => now(), 'updated_at' => now()]);
            }
            $new = collect($items)->pluck('quantity', 'product_id');
            $ids = $old->keys()->merge($new->keys())->unique();
            $products = DB::table('products')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $recipes = DB::table('recipes')->whereIn('product_id', $ids)->orderBy('product_id')->orderBy('ingredient_id')->lockForUpdate()->get()->groupBy('product_id');
            $deltas = [];
            $needed = [];
            foreach ($ids as $id) {
                abort_unless($recipes->has($id) && $products->has($id), 422, 'Producto sin receta disponible.');
                $change = ($old->get($id)->quantity ?? 0) - $new->get($id, 0);
                abort_if($change < 0 && $products[$id]->status !== 'active', 409, "El producto {$products[$id]->name} ya no está disponible para nuevas porciones.");
                foreach ($recipes[$id] as $part) {
                    if ($change < 0) {
                        $needed[$part->ingredient_id] = true;
                    }
                    $deltas[$part->ingredient_id] = ($deltas[$part->ingredient_id] ?? 0) + $change * $part->quantity;
                }
            }
            ksort($deltas);
            $ingredients = DB::table('ingredients')->whereIn('id', array_keys($deltas))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($needed as $id => $required) {
                abort_unless($ingredients->get($id)?->status === 'active', 409, 'Uno de los insumos de la receta está fuera de uso. Actualiza la comanda.');
            }
            foreach ($deltas as $ingredient => $delta) {
                if ($delta !== 0) {
                    $this->moveStock($ingredient, $delta, $waiter, "Comanda #{$ticket}");
                }
            }
            DB::table('ticket_lines')->where('ticket_id', $ticket)->delete();
            foreach ($new as $id => $qty) {
                DB::table('ticket_lines')->insert(['ticket_id' => $ticket, 'product_id' => $id, 'quantity' => $qty, 'price' => $old->get($id)->price ?? $products[$id]->price, 'product_name' => $old->get($id)->product_name ?? $products[$id]->name, 'product_category' => $old->get($id)->product_category ?? $products[$id]->category]);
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
        DB::transaction(function () use ($ticket, $action, $actor, $version) {
            if (in_array($action, ['claim', 'ready', 'release'], true)) {
                $cook = User::lockForUpdate()->findOrFail($actor);
                abort_unless($cook->status === 'active' && $cook->hasAnyRole(['cocinero', 'administrador']), 403, 'La cuenta ya no tiene acceso a Cocina.');
            }
            $this->advanceTicket($ticket, $action, $actor, $version);
        }, 3);
    }

    private function advanceTicket(int $ticket, string $action, int $actor, int $version): void
    {
        $query = DB::table('tickets')->where('id', $ticket)->where('version', $version);
        $changes = match ($action) {
            'claim' => ['status' => 'preparando', 'cook_id' => $actor],
            'release' => ['cook_id' => null],
            'ready' => ['status' => 'lista'],
            'serve' => ['status' => 'servida'],
        };
        match ($action) {
            'claim' => $query->whereIn('status', ['pendiente', 'preparando'])->whereNull('cook_id'),
            'ready', 'release' => $query->where('status', 'preparando')->where('cook_id', $actor),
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
