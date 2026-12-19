<?php

use App\Http\Controllers\Crm\AppointmentController;
use App\Http\Controllers\Crm\CampaignController;
use App\Http\Controllers\Crm\ContactController;
use App\Http\Controllers\Crm\ImportController;
use App\Http\Controllers\Crm\LeadController;
use App\Http\Controllers\Crm\TodayController;
use Illuminate\Support\Facades\Route;

// Inquiries, appointments, marketing contacts and campaigns (manifest: config/modules/crm.php). Loaded inside web + auth + password.current.
// Every route declares its permission; models are bound by uuid and resolved through the company + branch scopes (a foreign id is a 404).
Route::prefix('crm')->name('crm.')->group(function () {
    Route::get('/today', TodayController::class)->middleware('permission:crm.view')->name('today');

    Route::prefix('leads')->name('leads.')->group(function () {
        Route::get('/', [LeadController::class, 'index'])->middleware('permission:crm.view')->name('index');
        Route::post('/', [LeadController::class, 'store'])->middleware('permission:crm.manage')->name('store');
        Route::post('/check', [LeadController::class, 'check'])->middleware(['permission:crm.manage', 'throttle:60,1'])->name('check');
        Route::prefix('{lead}')->whereUuid('lead')->group(function () {
            Route::get('/', [LeadController::class, 'show'])->middleware('permission:crm.view')->name('show');
            Route::put('/', [LeadController::class, 'update'])->middleware('permission:crm.manage')->name('update');
            Route::delete('/', [LeadController::class, 'destroy'])->middleware('permission:crm.manage')->name('destroy');
            Route::post('/status', [LeadController::class, 'status'])->middleware('permission:crm.manage')->name('status');
            Route::post('/assign', [LeadController::class, 'assign'])->middleware('permission:crm.manage')->name('assign');
            Route::post('/activity', [LeadController::class, 'activity'])->middleware('permission:crm.manage')->name('activity');
            Route::post('/opt-out', [LeadController::class, 'optOut'])->middleware('permission:crm.manage')->name('opt-out');
            Route::post('/convert', [LeadController::class, 'convert'])->middleware('permission:crm.manage')->name('convert');
        });
    });

    Route::prefix('appointments')->name('appointments.')->group(function () {
        Route::get('/', [AppointmentController::class, 'index'])->middleware('permission:appointments.view')->name('index');
        Route::post('/', [AppointmentController::class, 'store'])->middleware('permission:appointments.manage')->name('store');
        Route::post('/conflicts', [AppointmentController::class, 'conflicts'])->middleware(['permission:appointments.manage', 'throttle:120,1'])->name('conflicts');
        Route::get('/people', [AppointmentController::class, 'people'])->middleware(['permission:appointments.manage', 'throttle:120,1'])->name('people');
        Route::put('/{appointment}', [AppointmentController::class, 'update'])->middleware('permission:appointments.manage')->whereUuid('appointment')->name('update');
        Route::post('/{appointment}/status', [AppointmentController::class, 'status'])->middleware('permission:appointments.manage')->whereUuid('appointment')->name('status');
    });

    Route::prefix('contacts')->name('contacts.')->group(function () {
        Route::get('/', [ContactController::class, 'index'])->middleware('permission:crm.view')->name('index');
        Route::post('/', [ContactController::class, 'store'])->middleware('permission:crm.manage')->name('store');
        Route::post('/check', [ContactController::class, 'check'])->middleware(['permission:crm.manage', 'throttle:60,1'])->name('check');
        Route::get('/export', [ContactController::class, 'export'])->middleware('permission:crm.import')->name('export');

        Route::prefix('import')->name('import.')->group(function () {
            Route::get('/', [ImportController::class, 'index'])->middleware('permission:crm.import')->name('index');
            Route::get('/template.csv', [ImportController::class, 'template'])->middleware('permission:crm.import')->name('template');
            Route::post('/', [ImportController::class, 'upload'])->middleware(['permission:crm.import', 'throttle:20,1'])->name('upload');
            Route::get('/{import}', [ImportController::class, 'show'])->middleware('permission:crm.import')->whereUuid('import')->name('show');
            Route::post('/{import}/preview', [ImportController::class, 'preview'])->middleware(['permission:crm.import', 'throttle:20,1'])->whereUuid('import')->name('preview');
            Route::post('/{import}/start', [ImportController::class, 'start'])->middleware('permission:crm.import')->whereUuid('import')->name('start');
            Route::get('/{import}/progress', [ImportController::class, 'progress'])->middleware('permission:crm.import')->whereUuid('import')->name('progress');
            Route::get('/{import}/errors.csv', [ImportController::class, 'errors'])->middleware('permission:crm.import')->whereUuid('import')->name('errors');
        });

        Route::prefix('{contact}')->whereUuid('contact')->group(function () {
            Route::put('/', [ContactController::class, 'update'])->middleware('permission:crm.manage')->name('update');
            Route::delete('/', [ContactController::class, 'destroy'])->middleware('permission:crm.manage')->name('destroy');
            Route::post('/opt-out', [ContactController::class, 'optOut'])->middleware('permission:crm.manage')->name('opt-out');
            Route::post('/opt-in', [ContactController::class, 'optIn'])->middleware('permission:crm.manage')->name('opt-in');
        });
    });

    Route::prefix('campaigns')->name('campaigns.')->group(function () {
        Route::get('/', [CampaignController::class, 'index'])->middleware('permission:crm.campaigns')->name('index');
        Route::get('/create', [CampaignController::class, 'create'])->middleware('permission:crm.campaigns')->name('create');
        Route::post('/preview', [CampaignController::class, 'preview'])->middleware(['permission:crm.campaigns', 'throttle:60,1'])->name('preview');
        Route::post('/', [CampaignController::class, 'store'])->middleware(['permission:crm.campaigns', 'throttle:10,1'])->name('store');
        Route::get('/{campaign}', [CampaignController::class, 'show'])->middleware('permission:crm.campaigns')->whereUuid('campaign')->name('show');
        Route::post('/{campaign}/cancel', [CampaignController::class, 'cancel'])->middleware('permission:crm.campaigns')->whereUuid('campaign')->name('cancel');
    });
});
