<?php

namespace Tests\Feature;

use App\Jobs\DeliverWhatsAppNote;
use App\Mail\SaleNoteMail;
use App\Models\User;
use App\Services\CashRegister;
use App\Services\DiningRoom;
use App\Services\SaleNotes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class SaleNoteTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private int $visit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->manager = User::where('email', 'gerente@guichi.test')->firstOrFail();
        $room = app(DiningRoom::class);
        $this->visit = $room->open(DB::table('restaurant_tables')->whereIn('number', [1, 2])->pluck('id')->all(), $this->manager->id);
        $ticket = $room->writeTicket($this->visit, $this->manager->id, [['product_id' => DB::table('products')->where('name', 'Hamburguesa clásica')->value('id'), 'quantity' => 2]], '');
        $cook = User::where('email', 'cocina@guichi.test')->firstOrFail();
        foreach (['claim', 'ready', 'serve'] as $index => $action) {
            $room->advance($ticket, $action, $action === 'serve' ? $this->manager->id : $cook->id, $index + 1);
        }
        $room->sendToRegister($this->visit, 3700);
        $shift = app(CashRegister::class)->open($this->manager->id, 0);
        $room->checkout($this->visit, $this->manager->id, 3700, $shift, [['method' => 'efectivo', 'amount' => 1000], ['method' => 'plin', 'amount' => 2700]]);
    }

    public function test_paid_note_keeps_original_lines_and_prints_at_selected_paper_size(): void
    {
        DB::table('products')->where('name', 'Hamburguesa clásica')->update(['name' => 'Otro nombre', 'price' => 50]);
        $doc = app(SaleNotes::class)->document($this->visit);
        $this->assertSame('Hamburguesa clásica', $doc['items'][0]['name']);
        $this->assertSame(1850, $doc['items'][0]['price']);
        $this->assertSame(3700, $doc['total']);
        $this->assertSame([1000, 2700], collect($doc['payments'])->sortBy('method')->pluck('amount')->all());
        $this->assertStringContainsString('1 + 2', $doc['description']);
        $this->actingAs($this->manager);
        foreach (['58mm' => 164.4, '80mm' => 226.8, 'A6' => 297.6, 'A5' => 419.5, 'A4' => 595.3, 'letter' => 612.0] as $format => $width) {
            $pdf = $this->get("/api/v1/receipts/{$this->visit}?format=$format")->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
            $this->assertStringStartsWith('%PDF-', $pdf);
            $this->assertSame(1, preg_match('~/MediaBox\s*\[\s*0(?:\.0+)?\s+0(?:\.0+)?\s+([\d.]+)~', $pdf, $m));
            $this->assertEqualsWithDelta($width, (float) $m[1], 1.0);
        }
        $this->getJson("/api/v1/receipts/{$this->visit}?format=X")->assertUnprocessable();
        $this->getJson('/api/v1/receipts/999')->assertNotFound();
        $this->getJson('/api/v1/board')->assertOk()->assertJsonPath('tables.0.visit_id', null)->assertJsonPath('tables.1.last_paid_at', DB::table('restaurant_tables')->where('number', 2)->value('last_paid_at'));
    }

    public function test_email_is_queued_and_only_signed_unexpired_links_allow_public_printing(): void
    {
        Mail::fake();
        $url = "/api/v1/receipts/{$this->visit}";
        $data = ['channel' => 'email', 'recipient' => 'cliente@example.com', 'format' => '80mm'];
        $this->getJson($url)->assertUnauthorized();
        $this->get("/notas/compartida/{$this->visit}")->assertForbidden();
        $this->actingAs(User::where('email', 'cocina@guichi.test')->firstOrFail())->postJson("$url/send", $data)->assertForbidden();
        $this->actingAs($this->manager)->postJson("$url/send", $data)->assertAccepted();
        Mail::assertQueued(SaleNoteMail::class, fn ($mail) => $mail->hasTo($data['recipient']) && $mail->visit === $this->visit && count($mail->attachments()) === 1);
        $link = URL::temporarySignedRoute('receipt.shared', now()->addMinute(), ['visit' => $this->visit, 'format' => 'A4']);
        $this->get($link)->assertOk();
        $this->get(str_replace('format=A4', 'format=A5', $link))->assertForbidden();
        $this->travel(2)->minutes();
        $this->get($link)->assertForbidden();
    }

    public function test_whatsapp_job_posts_to_configured_service_with_signed_link_and_idempotency_key(): void
    {
        Queue::fake();
        Http::preventStrayRequests();
        $path = "/api/v1/receipts/{$this->visit}/send";
        $this->actingAs($this->manager);
        $data = ['channel' => 'whatsapp', 'recipient' => '+51912345678', 'format' => 'A5', 'endpoint' => 'https://untrusted.example'];
        config(['services.whatsapp.endpoint' => null]);
        $this->postJson($path, $data)->assertUnprocessable();
        $endpoint = 'https://example.test/notify';
        config(['services.whatsapp.endpoint' => $endpoint, 'services.whatsapp.token' => 'test-token']);
        Http::fake([$endpoint => Http::response([], 202)]);
        $this->postJson($path, array_merge($data, ['recipient' => 'abc']))->assertUnprocessable();
        $this->postJson($path, $data)->assertAccepted();
        Queue::assertPushed(DeliverWhatsAppNote::class, function ($job) use ($data, $endpoint) {
            $job->handle();
            Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === $endpoint && $r['to'] === $data['recipient'] && str_contains($r['receipt_url'], 'signature=') && $r->hasHeader('Idempotency-Key', $job->deliveryId) && $r->hasHeader('Authorization', 'Bearer test-token'));

            return true;
        });
    }

    public function test_only_administrator_can_add_numbered_tables_and_see_recipe_details(): void
    {
        $data = ['number' => 44, 'zone' => 'Balcón', 'seats' => 4];
        $this->actingAs($this->manager)->postJson('/api/v1/tables', $data)->assertForbidden();
        $this->getJson('/api/v1/board')->assertJsonMissingPath('products.0.recipe');
        $this->actingAs(User::where('email', 'admin@guichi.test')->firstOrFail())->postJson('/api/v1/tables', $data)->assertOk()->assertJsonPath('data.zone', 'Balcón');
        $this->postJson('/api/v1/tables', $data)->assertUnprocessable();
        $this->getJson('/api/v1/board')->assertJsonStructure(['products' => [['recipe']]])->assertJsonFragment(['number' => 44]);
    }
}
