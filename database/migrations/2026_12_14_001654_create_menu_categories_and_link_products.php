<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('menu_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();
            $table->unsignedSmallInteger('position')->default(100);
        });
        Schema::table('products', fn (Blueprint $table) => $table->foreignId('category_id')->nullable()->constrained('menu_categories'));

        $defaults = ['Desayunos', 'Entradas', 'Ensaladas', 'Sopas', 'Platos de fondo', 'Parrillas', 'Sándwiches y hamburguesas', 'Guarniciones', 'Postres', 'Café e infusiones', 'Bebidas frías', 'Cócteles'];
        foreach ($defaults as $position => $name) {
            DB::table('menu_categories')->insert(['name' => $name, 'position' => ($position + 1) * 10]);
        }
        foreach (DB::table('products')->distinct()->pluck('category') as $name) {
            DB::table('menu_categories')->insertOrIgnore(['name' => $name]);
            $category = DB::table('menu_categories')->where('name', $name)->first();
            DB::table('products')->where('category', $name)->update(['category_id' => $category->id, 'category' => $category->name]);
        }
        Cache::forget('restaurant:catalog:v2');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropConstrainedForeignId('category_id'));
        Schema::dropIfExists('menu_categories');
        Cache::forget('restaurant:catalog:v2');
    }
};
