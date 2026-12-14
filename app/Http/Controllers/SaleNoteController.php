<?php

namespace App\Http\Controllers;

use App\Jobs\DeliverWhatsAppNote;
use App\Mail\SaleNoteMail;
use App\Services\SaleNotes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class SaleNoteController extends Controller
{
    public function show(Request $request, SaleNotes $notes, int $visit): Response
    {
        $data = $request->validate(['format' => ['sometimes', Rule::in(SaleNotes::FORMATS)]]);

        return response($notes->pdf($visit, $data['format'] ?? '80mm'))->withHeaders(['Content-Type' => 'application/pdf', 'Content-Disposition' => "inline; filename=\"guichi-$visit.pdf\"", 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function send(Request $request, SaleNotes $notes, int $visit): JsonResponse
    {
        $data = $request->validate(['channel' => ['required', Rule::in(['email', 'whatsapp'])], 'format' => ['required', Rule::in(SaleNotes::FORMATS)], 'recipient' => ['required', 'string', 'max:254', $request->input('channel') === 'email' ? 'email' : 'regex:/^\+[1-9]\d{7,14}$/']]);
        $notes->document($visit);
        if ($data['channel'] === 'email') {
            Mail::to($data['recipient'])->queue(new SaleNoteMail($visit, $data['format']));
        } else {
            abort_unless(parse_url((string) config('services.whatsapp.endpoint'), PHP_URL_SCHEME) === 'https', 422, 'Configura WHATSAPP_ENDPOINT (HTTPS) antes del envío.');
            DeliverWhatsAppNote::dispatch($visit, $data['recipient'], $data['format'])->afterCommit();
        }

        return response()->json(['queued' => true], 202);
    }
}
