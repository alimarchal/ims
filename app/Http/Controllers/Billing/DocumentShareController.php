<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Services\Billing\DocumentSharer;
use App\Services\Pdf\PdfFactory;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** "Send" menu of the invoice and receipt screens (WhatsApp / e-mail / SMS) and the signed, expiring download link it hands out. */
class DocumentShareController extends Controller
{
    public function send(Request $request, string $type, string $id, DocumentSharer $sharer): JsonResponse
    {
        abort_unless(in_array($type, ['invoice', 'receipt'], true), 404);
        $data = $request->validate(['channel' => ['required', 'in:whatsapp,email,sms']]);

        // tenant scopes make another branch's / company's document a 404
        $doc = $type === 'invoice' ? Invoice::query()->whereKey($id)->firstOrFail() : Payment::query()->whereKey($id)->firstOrFail();
        abort_if($type === 'invoice' && $doc->number === null, 422, __('A scheduled (not yet issued) invoice cannot be sent.'));

        return response()->json($sharer->send($doc, $data['channel'], $request->user()));
    }

    /** Public: valid only with an unexpired signature. The file is rendered on request, nothing is stored. */
    public function download(Request $request, string $type, string $id, DocumentSharer $sharer)
    {
        abort_unless(in_array($type, ['invoice', 'receipt'], true) && \Illuminate\Support\Str::isUuid($id), 404);
        $table = $type === 'invoice' ? 'invoices' : 'payments';
        $row = DB::table($table)->where('id', $id)->first(['company_id', 'branch_id']);
        abort_if($row === null, 404);

        return app(CurrentTenant::class)->runAs($row->company_id, $row->branch_id, function () use ($type, $id, $sharer) {
            $doc = $type === 'invoice' ? Invoice::query()->whereKey($id)->firstOrFail() : Payment::query()->whereKey($id)->firstOrFail();
            $name = $type.'-'.preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($doc->number ?? $doc->id)).'.pdf';

            return response($sharer->pdf($doc), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$name.'"',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
                'X-Robots-Tag' => 'noindex',
            ]);
        });
    }
}
