<?php

use App\Http\Controllers\Teaching\PermissionsController;
use App\Http\Controllers\Teaching\PortalController;
use Illuminate\Support\Facades\Route;

// Teacher portal (manifest: config/modules/teaching.php). web + auth + password.current; every route has a permission.
Route::prefix('teaching')->name('teaching.')->group(function () {
    Route::get('/', [PortalController::class, 'index'])->middleware('permission:teaching.portal')->name('index');
    Route::get('/classes/{course}', [PortalController::class, 'show'])->middleware('permission:teaching.portal')->whereUuid('course')->name('class');
    Route::get('/permissions', [PermissionsController::class, 'index'])->middleware('permission:teaching.manage')->name('permissions');
    Route::put('/permissions/{user}', [PermissionsController::class, 'update'])->middleware(['permission:teaching.manage', 'throttle:60,1,teach-perm'])->whereUuid('user')->name('permissions.update');
});
