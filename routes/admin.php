<?php

use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\BranchController;
use App\Http\Controllers\Admin\BranchSwitchController;
use App\Http\Controllers\Admin\CompanyController;
use App\Http\Controllers\Admin\FormListController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

// Core administration (module manifest: config/modules/core.php). Loaded inside web + auth + password.current.

Route::post('/branch/switch', BranchSwitchController::class)->name('branch.switch');

Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/users', [UserController::class, 'index'])->middleware('permission:users.view')->name('users.index');
    Route::get('/users/create', [UserController::class, 'create'])->middleware('permission:users.create')->name('users.create');
    Route::post('/users', [UserController::class, 'store'])->middleware('permission:users.create')->name('users.store');
    Route::get('/users/{user}', [UserController::class, 'edit'])->middleware('permission:users.view')->whereUuid('user')->name('users.edit');
    Route::put('/users/{user}', [UserController::class, 'update'])->middleware('permission:users.update')->whereUuid('user')->name('users.update');
    Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword'])->middleware('permission:users.update')->whereUuid('user')->name('users.reset-password');
    Route::put('/users/{user}/access', [UserController::class, 'updateAccess'])->middleware('permission:users.manage_access')->whereUuid('user')->name('users.access');

    Route::get('/roles', [RoleController::class, 'index'])->middleware('permission:roles.view')->name('roles.index');
    Route::post('/roles', [RoleController::class, 'store'])->middleware('permission:roles.manage')->name('roles.store');
    Route::get('/roles/{role}', [RoleController::class, 'show'])->middleware('permission:roles.view')->where('role', '[a-z0-9_]+')->name('roles.show');
    Route::put('/roles/{role}', [RoleController::class, 'update'])->middleware('permission:roles.manage')->where('role', '[a-z0-9_]+')->name('roles.update');
    Route::put('/roles/{role}/permissions', [RoleController::class, 'updatePermissions'])->middleware('permission:roles.manage')->where('role', '[a-z0-9_]+')->name('roles.permissions');
    Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->middleware('permission:roles.manage')->where('role', '[a-z0-9_]+')->name('roles.destroy');

    Route::get('/branches', [BranchController::class, 'index'])->middleware('permission:branches.view')->name('branches.index');
    Route::get('/branches/create', [BranchController::class, 'create'])->middleware('permission:branches.create')->name('branches.create');
    Route::post('/branches', [BranchController::class, 'store'])->middleware('permission:branches.create')->name('branches.store');
    Route::get('/branches/{branch}/edit', [BranchController::class, 'edit'])->middleware('permission:branches.update')->whereUuid('branch')->name('branches.edit');
    Route::put('/branches/{branch}', [BranchController::class, 'update'])->middleware('permission:branches.update')->whereUuid('branch')->name('branches.update');

    Route::get('/company', [CompanyController::class, 'edit'])->middleware('permission:company.manage')->name('company.edit');
    Route::post('/company', [CompanyController::class, 'update'])->middleware('permission:company.manage')->name('company.update');

    Route::get('/settings', [SettingsController::class, 'edit'])->middleware('permission:settings.manage')->name('settings.edit');
    Route::put('/settings', [SettingsController::class, 'update'])->middleware('permission:settings.manage')->name('settings.update');

    // Settings hub: anyone who may open at least one of the areas listed there (each area checks its own permission)
    Route::get('/setup', [SettingsController::class, 'index'])
        ->middleware('permission:settings.manage|company.manage|users.view|roles.view|teaching.manage|certificates.settings|online.settings|messages.settings|audit.view')
        ->name('settings.index');

    Route::middleware('permission:settings.manage')->prefix('lists')->name('lists.')->group(function () {
        Route::get('/', [FormListController::class, 'index'])->name('index');
        Route::post('/{list}', [FormListController::class, 'store'])->where('list', '[a-z_]+')->name('store');
        Route::put('/{list}/order', [FormListController::class, 'order'])->where('list', '[a-z_]+')->name('order');
        Route::put('/{list}/{value}', [FormListController::class, 'update'])->where('list', '[a-z_]+')->whereUuid('value')->name('update');
        Route::put('/{list}/{value}/status', [FormListController::class, 'status'])->where('list', '[a-z_]+')->whereUuid('value')->name('status');
    });

    Route::middleware('permission:audit.view')->group(function () {
        Route::get('/audit', [AuditController::class, 'index'])->name('audit.index');
        Route::get('/audit/print', [AuditController::class, 'print'])->middleware('throttle:20,1')->name('audit.print');
        Route::get('/audit/export', [AuditController::class, 'export'])->middleware('throttle:10,1')->name('audit.export');
    });
});
