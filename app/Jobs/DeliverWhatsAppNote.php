<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class DeliverWhatsAppNote implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public int $tries = 3;

    public array $backoff = [15, 60];

    public string $deliveryId;

    public function __construct(public int $visit, public string $phone, public string $format)
    {
        $this->deliveryId = (string) Str::uuid();
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $endpoint = config('services.whatsapp.endpoint');
        throw_unless(is_string($endpoint) && parse_url($endpoint, PHP_URL_SCHEME) === 'https', \RuntimeException::class, 'Configura un endpoint HTTPS para WhatsApp.');
        $link = URL::temporarySignedRoute('receipt.shared', now()->addHours(24), ['visit' => $this->visit, 'format' => $this->format]);
        $client = Http::asJson()->acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(10)->withHeaders(['Idempotency-Key' => $this->deliveryId]);
        if ($token = config('services.whatsapp.token')) {
            $client = $client->withToken($token);
        }
        $response = $client->post($endpoint, ['to' => $this->phone, 'message' => "Gracias por tu visita a Guichi. Tu nota de venta: {$link}", 'receipt_url' => $link, 'visit_id' => $this->visit]);
        throw_unless($response->successful(), \RuntimeException::class, 'El servicio de WhatsApp no aceptó el envío (HTTP '.$response->status().').');
    }
}
