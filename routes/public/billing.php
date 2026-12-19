<?php

use App\Http\Controllers\Billing\DocumentShareController;
use Illuminate\Support\Facades\Route;

// Signed, expiring download of an invoice / receipt PDF (the link sent by WhatsApp / SMS). No login: the signature is the credential.
Route::get('/d/{type}/{id}', [DocumentShareController::class, 'download'])->middleware(['signed', 'throttle:30,1'])->where('type', 'invoice|receipt')->whereUuid('id')->name('documents.download');
