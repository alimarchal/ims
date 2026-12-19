<?php

use App\Http\Controllers\Billing\DocumentShareController;
use Illuminate\Support\Facades\Route;

// "Send" menu on the invoice and receipt screens: WhatsApp / e-mail / SMS link. Loaded inside web + auth + password.current.
Route::post('/documents/{type}/{id}/send', [DocumentShareController::class, 'send'])
    ->middleware(['permission:invoices.view|payments.view|payments.collect', 'throttle:30,1'])->whereUuid('id')->where('type', 'invoice|receipt')->name('documents.send');
