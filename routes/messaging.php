<?php

use App\Http\Controllers\Messaging\AiController;
use App\Http\Controllers\Messaging\ComposeController;
use App\Http\Controllers\Messaging\OutboxController;
use App\Http\Controllers\Messaging\RuleController;
use App\Http\Controllers\Messaging\SettingsController;
use App\Http\Controllers\Messaging\TemplateController;
use Illuminate\Support\Facades\Route;

// Messaging & automation (manifest: config/modules/messaging.php). Loaded inside web + auth + password.current.
Route::prefix('messages')->name('messages.')->group(function () {
    Route::get('/', [OutboxController::class, 'index'])->middleware('permission:messages.view')->name('index');
    Route::post('/{message}/resend', [OutboxController::class, 'resend'])->middleware('permission:messages.send')->whereUuid('message')->name('resend');
    Route::post('/{message}/cancel', [OutboxController::class, 'cancel'])->middleware('permission:messages.send')->whereUuid('message')->name('cancel');
    Route::post('/{message}/mark-sent', [OutboxController::class, 'markSent'])->middleware('permission:messages.send')->whereUuid('message')->name('mark-sent');
    Route::post('/{message}/send-now', [OutboxController::class, 'sendNow'])->middleware('permission:messages.send')->whereUuid('message')->name('send-now');

    Route::get('/compose', [ComposeController::class, 'create'])->middleware('permission:messages.send')->name('compose');
    Route::post('/compose/preview', [ComposeController::class, 'preview'])->middleware('permission:messages.send')->name('compose.preview');
    Route::post('/compose', [ComposeController::class, 'store'])->middleware('permission:messages.send')->name('compose.store');

    Route::get('/templates', [TemplateController::class, 'index'])->middleware('permission:messages.templates')->name('templates.index');
    Route::get('/templates/{key}', [TemplateController::class, 'edit'])->middleware('permission:messages.templates')->where('key', '[a-z0-9_.]+')->name('templates.edit');
    Route::put('/templates/{template}', [TemplateController::class, 'update'])->middleware('permission:messages.templates')->whereUuid('template')->name('templates.update');
    Route::post('/templates/{template}/reset', [TemplateController::class, 'reset'])->middleware('permission:messages.templates')->whereUuid('template')->name('templates.reset');

    Route::get('/rules', [RuleController::class, 'index'])->middleware('permission:messages.rules')->name('rules.index');
    Route::post('/rules', [RuleController::class, 'store'])->middleware('permission:messages.rules')->name('rules.store');
    Route::put('/rules/{rule}', [RuleController::class, 'update'])->middleware('permission:messages.rules')->whereUuid('rule')->name('rules.update');
    Route::delete('/rules/{rule}', [RuleController::class, 'destroy'])->middleware('permission:messages.rules')->whereUuid('rule')->name('rules.destroy');

    Route::get('/settings', [SettingsController::class, 'edit'])->middleware('permission:messages.settings')->name('settings');
    Route::put('/settings', [SettingsController::class, 'update'])->middleware('permission:messages.settings')->name('settings.update');
    Route::post('/settings/test', [SettingsController::class, 'test'])->middleware('permission:messages.settings')->name('settings.test');

    Route::get('/ai/status', [AiController::class, 'status'])->middleware('permission:ai.use')->name('ai.status');
    Route::post('/ai/draft', [AiController::class, 'draft'])->middleware(['permission:ai.use', 'throttle:20,1'])->name('ai.draft');
    Route::post('/ai/translate', [AiController::class, 'translate'])->middleware(['permission:ai.use', 'throttle:20,1'])->name('ai.translate');
    Route::post('/ai/insights', [AiController::class, 'insights'])->middleware(['permission:ai.use', 'throttle:10,1'])->name('ai.insights');
});
