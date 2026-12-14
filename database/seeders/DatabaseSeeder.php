<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\DiningRoom;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        foreach (['administrador', 'gerente', 'mesero', 'cocinero'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        DB::transaction(function () {
            for ($i = 1; $i <= 12; $i++) {
                DB::table('restaurant_tables')->insertOrIgnore(['number' => $i, 'seats' => [2, 4, 4, 6][($i - 1) % 4], 'zone' => $i <= 8 ? 'Salón' : 'Terraza']);
            }
            $ingredients = [
                'Pan brioche' => ['unid', 60, 10], 'Carne de res' => ['unid', 40, 8], 'Chorizo' => ['unid', 32, 6], 'Queso' => ['g', 1800, 300], 'Pollo' => ['g', 4000, 600], 'Café molido' => ['g', 1200, 200], 'Leche' => ['ml', 6000, 800], 'Té' => ['unid', 50, 10], 'Naranja' => ['unid', 90, 15], 'Harina' => ['g', 3000, 500], 'Huevo' => ['unid', 60, 12], 'Arroz' => ['g', 3500, 500], 'Nori' => ['unid', 40, 8], 'Salmón' => ['g', 2400, 400],
            ];
            foreach ($ingredients as $name => [$unit, $stock, $minimum]) {
                DB::table('ingredients')->insertOrIgnore(compact('name', 'unit', 'stock', 'minimum'));
            }
            $ids = DB::table('ingredients')->pluck('id', 'name');
            $menu = [
                ['Hamburguesa clásica', 'Hamburguesas', 1850, ['Pan brioche' => 1, 'Carne de res' => 1, 'Queso' => 25]],
                ['Hamburguesa parrillera', 'Hamburguesas', 2250, ['Pan brioche' => 1, 'Carne de res' => 1, 'Chorizo' => 1, 'Queso' => 25]],
                ['Sándwich de pollo', 'Sándwiches', 1450, ['Pan brioche' => 1, 'Pollo' => 120]], ['Choripán', 'Sándwiches', 1200, ['Pan brioche' => 1, 'Chorizo' => 1]],
                ['Café americano', 'Cafetería', 650, ['Café molido' => 16]], ['Café con leche', 'Cafetería', 850, ['Café molido' => 16, 'Leche' => 150]], ['Té de la casa', 'Cafetería', 500, ['Té' => 1]],
                ['Jugo de naranja', 'Jugos', 950, ['Naranja' => 3]], ['Panqueques clásicos', 'Desayunos', 1550, ['Harina' => 80, 'Leche' => 100, 'Huevo' => 1]], ['Makis de salmón', 'Makis', 2600, ['Arroz' => 120, 'Nori' => 1, 'Salmón' => 80]],
            ];
            foreach ($menu as [$name, $category, $price, $parts]) {
                if (DB::table('products')->where('name', $name)->exists()) {
                    continue;
                }
                DB::table('menu_categories')->insertOrIgnore(['name' => $category]);
                $categoryRow = DB::table('menu_categories')->where('name', $category)->first();
                $category = $categoryRow->name;
                $product = DB::table('products')->insertGetId(compact('name', 'category', 'price') + ['category_id' => $categoryRow->id]);
                foreach ($parts as $part => $quantity) {
                    DB::table('recipes')->insert(['product_id' => $product, 'ingredient_id' => $ids[$part], 'quantity' => $quantity]);
                }
            }
            if (! app()->environment(['local', 'testing'])) {
                return;
            }
            foreach ([['admin', 'Ana Torres', 'administrador'], ['gerente', 'Mario Rojas', 'gerente'], ['mesero', 'Lucía Soto', 'mesero'], ['cocina', 'Diego Ramos', 'cocinero'], ['cocina2', 'Elena Ruiz', 'cocinero']] as [$login, $name, $role]) {
                $user = User::firstOrCreate(['email' => "$login@guichi.test"], ['name' => $name, 'password' => 'Guichi-demo-2026']);
                $user->assignRole($role);
            }
            if (app()->environment('local') && ! DB::table('visits')->exists()) {
                $room = app(DiningRoom::class);
                $waiter = User::where('email', 'mesero@guichi.test')->firstOrFail()->id;
                foreach ([2 => 'Café con leche', 5 => 'Sándwich de pollo'] as $number => $name) {
                    $visit = $room->open([DB::table('restaurant_tables')->where('number', $number)->value('id')], $waiter);
                    $room->writeTicket($visit, $waiter, [['product_id' => DB::table('products')->where('name', $name)->value('id'), 'quantity' => 2]], '');
                }
            }
        });
    }
}
