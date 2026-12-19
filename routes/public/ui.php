<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
 | UI kit showcase (design-system QA page): LOCAL ENVIRONMENT ONLY, never registered in production.
 | Uses mock shared props in the browser when no user is signed in. Screenshots: `npm run ui:screenshots`.
 */
if (app()->environment('local')) {
    Route::get('/ui-kit', fn () => Inertia::render('UiKit/Index'))->name('ui-kit');
}
