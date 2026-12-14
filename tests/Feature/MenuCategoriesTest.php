<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MenuCategoriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_used_categories_can_be_renamed_and_moved_without_changing_existing_tickets_or_recipes(): void
    {
        $this->seed();
        $this->actingAs(User::where('email', 'admin@guichi.test')->firstOrFail());
        $root = '/api/v1/menu-categories';
        $source = $this->postJson($root, ['name' => 'Menú especial', 'position' => 2])->assertOk()->json('id');
        $target = $this->postJson($root, ['name' => 'Menú de la casa', 'position' => 1])->assertOk()->json('id');
        $ingredient = $this->postJson('/api/v1/ingredients', ['name' => 'Choclo de prueba', 'unit' => 'g', 'minimum' => 0])->assertOk()->json('id');
        $this->postJson("/api/v1/ingredients/$ingredient/stock", ['delta' => 25, 'reason' => 'Entrada de prueba'])->assertOk();
        $recipe = [['ingredient_id' => $ingredient, 'quantity' => 10]];
        $product = $this->postJson('/api/v1/products', ['name' => 'Choclo al plato', 'category_id' => $source, 'price' => 900, 'recipe' => $recipe])->assertOk()->json('id');
        $table = DB::table('restaurant_tables')->where('number', 1)->value('id');
        $visit = $this->postJson('/api/v1/visits', ['tables' => [$table]])->assertOk()->json('id');
        $this->postJson("/api/v1/visits/$visit/tickets", ['items' => [['product_id' => $product, 'quantity' => 1]]])->assertOk();
        $this->getJson('/api/v1/inventory')->assertJsonPath('menuCategories.0.id', $target)->assertJsonPath('menuCategories.1.product_count', 1);
        $this->getJson('/api/v1/board')->assertJsonPath('products.0.category', 'Menú especial');
        $this->putJson("$root/$source", ['name' => 'Especialidades', 'position' => 0])->assertOk();
        $this->getJson('/api/v1/board')->assertJsonPath('products.0.category', 'Especialidades');
        $this->deleteJson("$root/$source")->assertConflict();
        $this->deleteJson("$root/$source", ['destination_id' => $source])->assertUnprocessable()->assertJsonValidationErrors(['destination_id']);
        $this->deleteJson("$root/$source", ['destination_id' => $target])->assertOk();
        $this->getJson('/api/v1/board')->assertJsonPath('products.0.category_id', $target)->assertJsonPath('products.0.category', 'Menú de la casa')
            ->assertJsonPath('tickets.0.items.0.category', 'Menú especial');
        $this->assertDatabaseMissing('menu_categories', ['id' => $source]);
        $this->assertDatabaseHas('recipes', ['product_id' => $product, 'ingredient_id' => $ingredient, 'quantity' => 10]);
    }

    public function test_categories_are_admin_only_and_empty_categories_can_be_removed(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@guichi.test')->firstOrFail();
        $manager = User::where('email', 'gerente@guichi.test')->firstOrFail();
        $root = '/api/v1/menu-categories';
        $this->actingAs($manager)->postJson($root, ['name' => 'Especiales', 'position' => 2])->assertForbidden();
        $this->actingAs($admin)->getJson('/api/v1/inventory')->assertJsonFragment(['name' => 'Entradas'])->assertJsonFragment(['name' => 'Postres']);
        $this->postJson($root, ['name' => 'Entradas', 'position' => 2])->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $id = $this->postJson($root, ['name' => 'Especiales', 'position' => 3])->assertOk()->json('id');
        $this->actingAs($manager)->deleteJson("$root/$id")->assertForbidden();
        $this->actingAs($admin)->deleteJson("$root/$id")->assertOk();

        $this->assertDatabaseMissing('menu_categories', ['id' => $id]);
    }
}
