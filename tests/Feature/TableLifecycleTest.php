<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TableLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private function employee(string $login): User
    {
        return User::where('email', $login.'@guichi.test')->firstOrFail();
    }

    public function test_only_administration_can_retire_a_free_table_and_inactive_tables_cannot_be_opened_or_joined(): void
    {
        $this->seed();
        [$one, $two] = DB::table('restaurant_tables')->orderBy('number')->limit(2)->pluck('id')->all();
        $waiter = $this->employee('mesero');
        $admin = $this->employee('admin');
        $url = "/api/v1/tables/$two/status";
        $this->actingAs($waiter)->patchJson($url, ['status' => 'suspended'])->assertForbidden();
        $this->deleteJson("/api/v1/tables/$two")->assertForbidden();
        $visit = $this->postJson('/api/v1/visits', ['tables' => [$one]])->assertOk()->json('id');
        $this->actingAs($admin)->patchJson("/api/v1/tables/$one/status", ['status' => 'archived'])->assertConflict();
        $this->deleteJson("/api/v1/tables/$one")->assertConflict();
        $this->patchJson($url, ['status' => 'suspended'])->assertOk()->assertHeader('X-Guichi-Sections', 'service');
        $this->getJson('/api/v1/board?sections[]=service')->assertJsonFragment(['id' => $two, 'status' => 'suspended']);
        $this->actingAs($waiter)->getJson('/api/v1/board?sections[]=service')->assertJsonMissing(['id' => $two]);
        $this->postJson('/api/v1/visits', ['tables' => [$two]])->assertConflict();
        $this->postJson("/api/v1/visits/$visit/join", ['table_id' => $two, 'other_visit' => null])->assertConflict();
        $this->actingAs($admin)->patchJson($url, ['status' => 'archived'])->assertOk();
        $this->assertDatabaseHas('restaurant_tables', ['id' => $two, 'status' => 'archived']);
        $this->patchJson($url, ['status' => 'active'])->assertOk();
        $this->actingAs($waiter)->postJson('/api/v1/visits', ['tables' => [$two]])->assertOk();
    }

    public function test_a_table_with_ticket_history_can_be_archived_but_only_a_table_without_references_is_deleted(): void
    {
        $this->seed();
        $this->actingAs($this->employee('admin'));
        [$one, $two] = DB::table('restaurant_tables')->orderBy('number')->limit(2)->pluck('id')->all();
        $product = DB::table('products')->value('id');
        $visit = $this->postJson('/api/v1/visits', ['tables' => [$one]])->assertOk()->json('id');
        $ticket = $this->postJson("/api/v1/visits/$visit/tickets", ['items' => [['product_id' => $product, 'quantity' => 1]]])->assertOk()->json('id');
        $this->putJson("/api/v1/visits/$visit/tickets/$ticket", ['items' => [], 'version' => 1])->assertOk();
        $this->postJson("/api/v1/visits/$visit/register", ['total' => 0])->assertOk();
        $this->deleteJson("/api/v1/tables/$one")->assertConflict();
        $this->patchJson("/api/v1/tables/$one/status", ['status' => 'archived'])->assertOk();
        $this->assertDatabaseHas('tickets', ['id' => $ticket, 'table_id' => $one, 'status' => 'anulada']);
        $this->deleteJson("/api/v1/tables/$two")->assertOk()->assertHeader('X-Guichi-Sections', 'service');

        $this->assertDatabaseMissing('restaurant_tables', ['id' => $two]);
    }
}
