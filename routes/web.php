<?php

use App\Http\Controllers\AccessController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\ManagementController;
use App\Http\Controllers\ReportController;
use App\PermissionGrant;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->controller(AccessController::class)->group(function () {
    Route::get('/login', 'loginPage')->name('login');
    Route::post('/login', 'login')->middleware('throttle:10,1');
    Route::get('/forgot-password', 'forgot')->name('password.request');
    Route::post('/forgot-password', 'sendReset')->middleware('throttle:5,1');
    Route::get('/reset-password/{token}', 'resetPage')->name('password.reset');
    Route::post('/reset-password', 'reset')->middleware('throttle:5,1');
});

Route::middleware(['auth', 'can:active'])->group(function () {
    Route::get('/', [ReportController::class, 'dashboard'])->name('dashboard');
    Route::redirect('/dashboard', '/');
    Route::controller(AccessController::class)->group(function () {
        Route::post('/logout', 'logout');
        Route::get('/account', 'account');
        Route::post('/account', 'profile');
        Route::post('/account/password', 'password');
        Route::post('/account/deactivate', 'deactivate');
        Route::post('/account/email', 'requestEmail')->middleware('throttle:5,1');
        Route::get('/account/email/verify', 'verifyEmail')->middleware('signed')->name('account.email.verify');
    });
    Route::controller(ManagementController::class)->group(function () {
        Route::get('/catalog/{type}', 'catalog')->whereIn('type', ['items', 'categories', 'suppliers']);
        Route::get('/permissions', 'permissions');
        Route::post('/permissions', 'requestPermission')->middleware('can:staff');
        Route::middleware('can:admin')->group(function () {
            Route::post('/catalog/items/sku-preview', 'previewItemSku');
            Route::get('/catalog/{type}/edit/{id?}', 'catalogForm')->whereIn('type', ['items', 'categories', 'suppliers'])->whereNumber('id');
            Route::post('/catalog/{type}/{id?}', 'saveCatalog')->whereIn('type', ['items', 'categories', 'suppliers'])->whereNumber('id');
            Route::get('/users', 'users');
            Route::get('/users/edit/{id?}', 'userForm')->whereNumber('id');
            Route::post('/users/{id?}', 'saveUser')->whereNumber('id');
            Route::post('/permissions/{id}/decision', 'decision')->whereNumber('id');
            Route::post('/permissions/{id}/revoke', 'revokePermission')->whereNumber('id');
        });
    });
    Route::controller(InventoryController::class)->group(function () {
        Route::get('/stock/{type}', 'form')->whereIn('type', ['in', 'out']);
        Route::post('/stock/{type}', 'post')->whereIn('type', ['in', 'out']);
        Route::get('/transactions', 'index');
        Route::get('/transactions/adjustments', 'adjustmentHistory')->middleware('can:'.PermissionGrant::VIEW_ADJUSTMENTS);
        Route::get('/transactions/{id}', 'receipt')->whereNumber('id');
        Route::middleware('can:'.PermissionGrant::CREATE_PURCHASE_ORDERS)->group(function () {
            Route::get('/orders/create', 'orderForm');
            Route::post('/orders', 'saveOrder');
        });
        Route::middleware('can:admin')->group(function () {
            Route::get('/orders', 'orders');
            Route::get('/orders/{id}', 'order')->whereNumber('id');
            Route::post('/orders/{id}/status', 'orderStatus')->whereNumber('id');
            Route::get('/orders/{id}/receive', 'receiveForm')->whereNumber('id');
            Route::post('/orders/{id}/receive', 'receive')->whereNumber('id');
            Route::post('/transactions/{id}/archive', 'archive')->whereNumber('id');
            Route::post('/transactions/{id}/reverse', 'reverse')->whereNumber('id');
            Route::get('/adjustments', 'adjustForm');
            Route::post('/adjustments', 'adjust');
        });
    });
    Route::controller(ReportController::class)->group(function () {
        Route::get('/reports/{type?}', 'report')->whereIn('type', ['stock', 'suppliers', 'deliveries', 'expiry', 'activity']);
        Route::middleware('can:admin')->group(function () {
            Route::get('/expiry/cleanup', 'cleanupPreview');
            Route::post('/expiry/cleanup', 'cleanup');
            Route::post('/expiry/settings', 'expirySettings');
        });
    });
});
