<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class Catalog
{
    public function categories(): Collection
    {
        $usage = DB::table('products')->whereNotNull('category_id')->selectRaw('category_id, COUNT(*) as product_count')->groupBy('category_id');

        return DB::table('menu_categories as c')->leftJoinSub($usage, 'u', 'u.category_id', '=', 'c.id')
            ->orderBy('c.position')->orderBy('c.name')->select('c.*')->selectRaw('COALESCE(u.product_count, 0) as product_count')->get();
    }

    public function saveCategory(?int $id, array $data): int
    {
        return DB::transaction(function () use ($id, $data) {
            if ($id === null) {
                return DB::table('menu_categories')->insertGetId($data);
            }
            abort_unless(DB::table('menu_categories')->lockForUpdate()->find($id), 404);
            DB::table('menu_categories')->where('id', $id)->update($data);
            DB::table('products')->where('category_id', $id)->update(['category' => $data['name']]);
            $this->invalidateAfterCommit();

            return $id;
        }, 3);
    }

    public function removeCategory(int $id, ?int $destination): void
    {
        DB::transaction(function () use ($id, $destination) {
            $categories = DB::table('menu_categories')->whereIn('id', array_filter([$id, $destination]))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            abort_unless($categories->has($id), 404);
            $products = DB::table('products')->where('category_id', $id);
            if ($destination !== null) {
                $replacement = $categories->get($destination);
                abort_unless($destination !== $id && $replacement, 409, 'Selecciona otra categoría disponible.');
                $products->update(['category_id' => $replacement->id, 'category' => $replacement->name]);
            } else {
                abort_if($products->exists(), 409, 'Elige una categoría de destino para mover los productos.');
            }
            DB::table('menu_categories')->where('id', $id)->delete();
            $this->invalidateAfterCommit();
        }, 3);
    }

    public function saveIngredient(?int $id, array $data): int
    {
        return DB::transaction(function () use ($id, $data) {
            if ($id === null) {
                return DB::table('ingredients')->insertGetId($data + ['stock' => 0]);
            }
            $row = DB::table('ingredients')->lockForUpdate()->find($id);
            abort_unless($row, 404);
            if ($row->unit !== $data['unit']) {
                abort_if($row->stock || DB::table('stock_movements')->where('ingredient_id', $id)->exists() || DB::table('recipes')->where('ingredient_id', $id)->exists(), 409, 'No se puede cambiar la unidad de un insumo con stock, movimientos o recetas. Crea un insumo con la nueva unidad.');
            }
            DB::table('ingredients')->where('id', $id)->update($data);
            $this->invalidateAfterCommit();

            return $id;
        }, 3);
    }

    public function ingredientStatus(int $id, string $status): void
    {
        DB::transaction(function () use ($id, $status) {
            $row = DB::table('ingredients')->lockForUpdate()->find($id);
            abort_unless($row, 404);
            if ($status === 'archived') {
                abort_if($row->stock, 409, 'Ajusta el stock a cero con su motivo antes de archivar este insumo.');
                $pending = DB::table('recipes')->where('ingredient_id', $id)->pluck('product_id');
                abort_if($this->pendingLines($pending->all()), 409, 'Todavía hay comandas pendientes que pueden devolver stock de este insumo. Puedes suspenderlo mientras tanto.');
            }
            DB::table('ingredients')->where('id', $id)->update(['status' => $status]);
        }, 3);
    }

    public function saveProduct(?int $id, array $data): int
    {
        return DB::transaction(function () use ($id, $data) {
            if (isset($data['category_id'])) {
                $category = DB::table('menu_categories')->lockForUpdate()->find($data['category_id']);
            } else {
                // Existing clients may still send the original category label.
                $byName = DB::table('menu_categories')->where('name', $data['category']);
                if (! $byName->exists()) {
                    DB::table('menu_categories')->insertOrIgnore(['name' => $data['category']]);
                }
                $category = $byName->lockForUpdate()->first();
            }
            abort_unless($category, 409, 'La categoría cambió. Selecciona una categoría de la carta.');
            $existing = [];
            if ($id !== null) {
                abort_unless(DB::table('products')->lockForUpdate()->find($id), 404);
                $existing = DB::table('recipes')->where('product_id', $id)->orderBy('ingredient_id')->lockForUpdate()->pluck('quantity', 'ingredient_id')->map(fn ($quantity) => (int) $quantity)->all();
            }
            $next = collect($data['recipe'])->mapWithKeys(fn ($part) => [(int) $part['ingredient_id'] => (int) $part['quantity']])->sortKeys()->all();
            $changed = $next !== $existing;
            if ($changed) {
                abort_if($id !== null && $this->pendingLines([$id]), 409, 'Esta receta está en comandas pendientes. En Cocina deben tomar esas comandas o en Salón anularlas antes de cambiar la receta.');
                $ingredients = DB::table('ingredients')->whereIn('id', array_keys($next))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                foreach ($next as $ingredient => $quantity) {
                    abort_unless($ingredients->get($ingredient)?->status === 'active' || ($existing[$ingredient] ?? null) === $quantity, 409, 'Usa insumos activos para añadir o cambiar ingredientes en la receta.');
                }
            }
            $details = ['name' => $data['name'], 'category' => $category->name, 'category_id' => $category->id, 'price' => $data['price']];
            if ($id === null) {
                $id = DB::table('products')->insertGetId($details);
            } else {
                DB::table('products')->where('id', $id)->update($details);
            }
            if ($changed) {
                DB::table('recipes')->where('product_id', $id)->delete();
                DB::table('recipes')->insert(collect($next)->map(fn ($quantity, $ingredient) => ['product_id' => $id, 'ingredient_id' => $ingredient, 'quantity' => $quantity])->values()->all());
            }
            $this->invalidateAfterCommit();

            return $id;
        }, 3);
    }

    public function productStatus(int $id, string $status): void
    {
        DB::transaction(function () use ($id, $status) {
            abort_unless(DB::table('products')->lockForUpdate()->find($id), 404);
            if ($status === 'active') {
                $ids = DB::table('recipes')->where('product_id', $id)->pluck('ingredient_id');
                $ingredients = DB::table('ingredients')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
                abort_if($ingredients->isEmpty() || $ingredients->contains(fn ($ingredient) => $ingredient->status !== 'active'), 409, 'Activa los insumos de la receta o reemplázalos antes de volver a publicar este producto.');
            }
            DB::table('products')->where('id', $id)->update(['status' => $status]);
        }, 3);
    }

    private function pendingLines(array $products): bool
    {
        return DB::table('ticket_lines as l')->join('tickets as t', 't.id', '=', 'l.ticket_id')
            ->where('t.status', 'pendiente')->whereIn('l.product_id', $products)->exists();
    }

    private function invalidateAfterCommit(): void
    {
        DB::afterCommit(fn () => Cache::forget(RestaurantBoard::CATALOG_KEY));
    }
}
