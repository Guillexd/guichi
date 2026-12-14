<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Role;

#[Signature('restaurant:template {mode : export o import} {file : Ruta del JSON}')]
#[Description('Copiar la configuración comercial a una sede vacía, sin datos de operaciones')]
class BranchTemplate extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $path = $this->argument('file');
        if ($this->argument('mode') === 'export') {
            if (File::exists($path)) {
                $this->error('Usa un archivo nuevo para no sobrescribir datos.');

                return self::FAILURE;
            }
            $blueprint = DB::transaction(fn () => ['version' => 1,
                'tables' => DB::table('restaurant_tables')->orderBy('number')->get(['number', 'seats', 'zone']),
                'ingredients' => DB::table('ingredients')->orderBy('id')->get(['id', 'name', 'unit', 'minimum']),
                'products' => DB::table('products')->orderBy('id')->get(['id', 'name', 'category', 'price']),
                'recipes' => DB::table('recipes')->get(['product_id', 'ingredient_id', 'quantity'])]);
            File::put($path, json_encode($blueprint, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            $this->info('Plantilla exportada.');

            return self::SUCCESS;
        }
        if ($this->argument('mode') !== 'import' || ! File::isFile($path)) {
            $this->error('Indica export o import y un archivo válido.');

            return self::FAILURE;
        }
        $data = json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);
        Validator::make($data, ['version' => 'required|in:1', 'tables' => 'required|array', 'tables.*' => 'array:number,seats,zone', 'tables.*.number' => 'required|integer|min:1|distinct', 'tables.*.zone' => 'required|string|max:60', 'tables.*.seats' => 'required|integer|between:1,100', 'ingredients' => 'required|array', 'ingredients.*' => 'array:id,name,unit,minimum', 'ingredients.*.id' => 'required|integer|min:1|distinct', 'ingredients.*.name' => 'required|string|max:70|distinct', 'ingredients.*.unit' => 'required|in:unid,g,ml', 'ingredients.*.minimum' => 'required|integer|min:0', 'products' => 'required|array', 'products.*' => 'array:id,name,category,price', 'products.*.id' => 'required|integer|min:1|distinct', 'products.*.name' => 'required|string|max:70|distinct', 'products.*.category' => 'required|string|max:50', 'products.*.price' => 'required|integer|min:1', 'recipes' => 'required|array', 'recipes.*' => 'array:product_id,ingredient_id,quantity', 'recipes.*.product_id' => 'required|integer', 'recipes.*.ingredient_id' => 'required|integer', 'recipes.*.quantity' => 'required|integer|min:1'])->validate();

        return DB::transaction(function () use ($data): int {
            foreach (['restaurant_tables', 'ingredients', 'products', 'visits', 'cash_entries'] as $table) {
                if (DB::table($table)->exists()) {
                    $this->error('Importación cancelada: la sede debe estar vacía.');

                    return self::FAILURE;
                }
            }
            foreach ($data['tables'] as $item) {
                DB::table('restaurant_tables')->insert($item);
            }
            foreach ($data['ingredients'] as $item) {
                DB::table('ingredients')->insert($item + ['stock' => 0]);
            }
            foreach ($data['products'] as $item) {
                DB::table('products')->insert($item);
            }
            foreach ($data['recipes'] as $item) {
                DB::table('recipes')->insert($item);
            }
            foreach (['administrador', 'gerente', 'mesero', 'cocinero'] as $role) {
                Role::findOrCreate($role, 'web');
            }
            $this->info('Sede inicializada. Registra el stock de apertura antes de vender.');

            return self::SUCCESS;
        });
    }
}
