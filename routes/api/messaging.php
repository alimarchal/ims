<?php

use App\Http\Controllers\Messaging\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

// Public, signature-verified WhatsApp Cloud API webhook (no session/CSRF): register https://<host>/api/v1/webhooks/whatsapp in Meta.
Route::get('/v1/webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify'])->middleware('throttle:60,1')->name('webhooks.whatsapp.verify');
Route::post('/v1/webhooks/whatsapp', [WhatsAppWebhookController::class, 'receive'])->middleware('throttle:600,1')->name('webhooks.whatsapp.receive');
