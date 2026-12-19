<?php

namespace App\Http\Controllers\Messaging;

use App\Http\Controllers\Controller;
use App\Services\Messaging\WhatsAppWebhook;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class WhatsAppWebhookController extends Controller
{
    public function __construct(private readonly WhatsAppWebhook $webhook) {}

    /** Meta's GET handshake: echo hub.challenge when the verify token matches. */
    public function verify(Request $request): Response
    {
        if ($request->query('hub_mode') === 'subscribe' && $this->webhook->verifyToken($request->query('hub_verify_token'))) {
            return response((string) $request->query('hub_challenge'), 200)->header('Content-Type', 'text/plain');
        }

        return response('Forbidden', 403);
    }

    /** Forged or unsigned calls are rejected before anything is parsed. */
    public function receive(Request $request): Response
    {
        $raw = $request->getContent();

        if (! $this->webhook->verifySignature($raw, $request->header('X-Hub-Signature-256'))) {
            return response('Invalid signature', 403);
        }

        $payload = json_decode($raw, true);

        if (is_array($payload)) {
            $this->webhook->handle($payload);
        }

        return response('OK', 200);
    }
}
