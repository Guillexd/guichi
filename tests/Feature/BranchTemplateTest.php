<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BranchTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_template_replicates_configuration_without_operational_data_and_refuses_nonempty_target(): void
    {
        $this->seed();
        $disk = Storage::fake('templates');
        $path = $disk->path('sede.json');
        $this->artisan('restaurant:template', ['mode' => 'export', 'file' => $path])->assertSuccessful();
        $data = json_decode($disk->get('sede.json'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertEqualsCanonicalizing(['version', 'tables', 'products', 'ingredients', 'recipes'], array_keys($data));
        $this->assertArrayNotHasKey('stock', $data['ingredients'][0]);
        $this->assertArrayNotHasKey('visit_id', $data['tables'][0]);
        $this->artisan('restaurant:template', ['mode' => 'import', 'file' => $path])->assertFailed();
        foreach (['recipes', 'products', 'ingredients', 'restaurant_tables'] as $table) {
            DB::table($table)->delete();
        }
        $this->artisan('restaurant:template', ['mode' => 'import', 'file' => $path])->assertSuccessful();
        $this->assertDatabaseCount('recipes', count($data['recipes']));
        $this->assertDatabaseHas('restaurant_tables', ['number' => 2, 'visit_id' => null]);
        $this->assertDatabaseHas('products', ['name' => 'Hamburguesa clásica', 'price' => 1850]);
        $this->assertSame(0, (int) DB::table('ingredients')->sum('stock'));
    }
}
