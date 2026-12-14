<?php

namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\DB;

class SaleNotes
{
    public const FORMATS = ['58mm', '80mm', 'A6', 'A5', 'A4', 'letter'];

    public function fromSale(int $visit): array
    {
        $sale = DB::table('cash_entries')->where(['kind' => 'venta', 'visit_id' => $visit])->first();
        abort_unless($sale, 404, 'No existe una venta cobrada para esta cuenta.');
        $items = DB::table('ticket_lines as l')->join('tickets as t', 't.id', '=', 'l.ticket_id')->join('products as p', 'p.id', '=', 'l.product_id')->where(['t.visit_id' => $visit, 't.status' => 'servida'])->select('l.price', 'l.quantity', 't.id as ticket')->selectRaw('COALESCE(l.product_name, p.name) as name')->orderBy('t.id')->orderBy('name')->get();

        $abonos = DB::table('visit_installments as i')->join('cash_entries as e', 'i.entry_id', '=', 'e.id')->where('i.visit_id', $visit)->get(['e.id', 'e.description', 'e.amount', 'e.created_at']);
        $parts = DB::table('payment_parts')->whereIn('entry_id', $abonos->pluck('id')->push($sale->id))->groupBy('method')->selectRaw('method, SUM(amount) as amount')->orderBy('method')->get()->map(fn ($p) => ['method' => $p->method, 'amount' => (int) $p->amount]);

        return ['number' => $sale->id, 'branch' => config('services.restaurant.branch'), 'description' => $sale->description, 'paid_at' => $sale->created_at, 'payment_method' => $parts->count() > 1 ? 'mixto' : $sale->payment_method, 'payments' => $parts->all(), 'installments' => $abonos->all(), 'total' => $sale->amount + $abonos->sum('amount'), 'items' => $items->toArray()];
    }

    public function document(int $visit): array
    {
        $snapshot = DB::table('sale_receipts')->where('visit_id', $visit)->value('snapshot');
        if ($snapshot !== null) {
            return json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR);
        }

        // Compatibility with sales collected before snapshots were introduced.
        return json_decode(json_encode($this->fromSale($visit), JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
    }

    public function pdf(int $visit, string $format): string
    {
        abort_unless(in_array($format, self::FORMATS, true), 422, 'Formato de impresión no admitido.');
        $note = $this->document($visit);
        $thermal = str_ends_with($format, 'mm');
        $logo = 'data:image/svg+xml;base64,'.base64_encode(file_get_contents(public_path('guichi-mark.svg')));
        $pdf = new Dompdf(new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false]));
        $pdf->setPaper($thermal ? [0, 0, (int) $format * 72 / 25.4, min(2000, 210 + count($note['items']) * 47)] : strtolower($format));
        $pdf->loadHtml(view('receipts.pdf', compact('note', 'thermal', 'logo'))->render(), 'UTF-8');
        $pdf->render();

        return $pdf->output();
    }
}
