<?php

namespace Tests\Feature;

use App\Events\RestaurantUpdated;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class RealtimeSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_opening_a_table_only_announces_the_service_section_to_other_sockets(): void
    {
        $this->seed();
        $this->actingAs(User::where('email', 'mesero@guichi.test')->firstOrFail());
        $table = DB::table('restaurant_tables')->value('id');
        Event::fake([RestaurantUpdated::class]);

        $this->postJson('/api/v1/visits', ['tables' => [$table]], ['X-Socket-ID' => '123.456'])
            ->assertOk()->assertHeader('X-Guichi-Sections', 'service');
        $this->postJson('/api/v1/visits', ['tables' => [$table]])->assertConflict()->assertHeaderMissing('X-Guichi-Sections');
        Event::assertDispatchedTimes(RestaurantUpdated::class, 1);
        Event::assertDispatched(RestaurantUpdated::class, fn (RestaurantUpdated $event) => $event->broadcastWith() === ['sections' => ['service']] && $event->socket === '123.456');
    }

    public function test_board_reads_only_the_requested_sections_and_respects_role_boundaries(): void
    {
        $this->seed();
        $this->actingAs(User::where('email', 'gerente@guichi.test')->firstOrFail());
        DB::enableQueryLog();
        try {
            $this->getJson('/api/v1/board?sections[]=shift')->assertOk()->assertExactJson(['shiftId' => null]);
            $queries = collect(DB::getQueryLog())->pluck('query')->implode(' ');
            $this->assertStringNotContainsString('restaurant_tables', $queries);
            $this->assertStringNotContainsString('ingredients', $queries);
            $this->assertStringNotContainsString('salary_terms', $queries);
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->actingAs(User::where('email', 'cocina@guichi.test')->firstOrFail());
        $this->getJson('/api/v1/board?sections[]=service&sections[]=shift&sections[]=payroll')->assertOk()->assertJsonStructure(['tables', 'tickets'])
            ->assertJsonMissingPath('installments')->assertJsonMissingPath('shiftId')->assertJsonMissingPath('payroll');
        $this->getJson('/api/v1/board?sections[]=other')->assertUnprocessable()->assertJsonValidationErrors('sections.0');
    }
}
