<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class KitchenAssignmentsTest extends TestCase
{
    use RefreshDatabase;

    private function employee(string $login): User
    {
        return User::where('email', $login.'@guichi.test')->firstOrFail();
    }

    public function test_two_cooks_can_take_different_orders_and_only_the_owner_can_complete_or_release_an_order(): void
    {
        $this->seed();
        $first = $this->employee('cocina');
        $second = $this->employee('cocina2');
        $this->actingAs($this->employee('mesero'));
        $table = DB::table('restaurant_tables')->value('id');
        $product = DB::table('products')->value('id');
        $visit = $this->postJson('/api/v1/visits', ['tables' => [$table]])->assertOk()->json('id');
        $items = ['items' => [['product_id' => $product, 'quantity' => 1]]];
        $a = $this->postJson("/api/v1/visits/$visit/tickets", $items)->assertOk()->json('id');
        $b = $this->postJson("/api/v1/visits/$visit/tickets", $items)->assertOk()->json('id');
        $this->actingAs($first)->postJson("/api/v1/kitchen/$a/claim", ['version' => 1])->assertOk();
        $this->actingAs($second)->postJson("/api/v1/kitchen/$a/claim", ['version' => 1])->assertConflict();
        $this->postJson("/api/v1/kitchen/$a/claim", ['version' => 2])->assertConflict();
        $this->postJson("/api/v1/kitchen/$b/claim", ['version' => 1])->assertOk();
        $this->postJson("/api/v1/kitchen/$a/ready", ['version' => 2])->assertConflict();
        $this->postJson("/api/v1/kitchen/$a/release", ['version' => 2])->assertConflict();
        $this->postJson("/api/v1/kitchen/$b/ready", ['version' => 2])->assertOk();
        $this->actingAs($first)->postJson("/api/v1/kitchen/$a/release", ['version' => 2])->assertOk()->assertHeader('X-Guichi-Sections', 'service');
        $this->assertDatabaseHas('tickets', ['id' => $a, 'cook_id' => null, 'status' => 'preparando', 'version' => 3]);
        $this->actingAs($second)->postJson("/api/v1/kitchen/$a/claim", ['version' => 3])->assertOk();

        $this->assertDatabaseHas('tickets', ['id' => $a, 'cook_id' => $second->id, 'status' => 'preparando']);
        $this->assertDatabaseHas('tickets', ['id' => $b, 'cook_id' => $second->id, 'status' => 'lista']);
    }
}
