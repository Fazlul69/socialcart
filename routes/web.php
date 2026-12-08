<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\CourierWebhookController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LabelController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\Settings\CourierAccountController;
use App\Http\Controllers\Settings\ShopController;
use App\Http\Controllers\Settings\StaffController;
use App\Http\Controllers\Storefront\CheckoutController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'tenant'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    // Orders
    Route::middleware('ability:orders.view')->group(function () {
        Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/create', [OrderController::class, 'create'])->middleware('ability:orders.create')->name('orders.create');
        Route::post('/orders', [OrderController::class, 'store'])->middleware('ability:orders.create')->name('orders.store');
        Route::post('/orders/parse', [OrderController::class, 'parse'])->middleware('ability:orders.create')->name('orders.parse');
        Route::get('/orders/risk', [OrderController::class, 'risk'])->name('orders.risk');
        Route::post('/orders/bulk', [OrderController::class, 'bulk'])->name('orders.bulk');
        Route::get('/orders/labels', LabelController::class)->middleware('ability:labels.print')->name('orders.labels');
        Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
        Route::put('/orders/{order}', [OrderController::class, 'update'])->middleware('ability:orders.update')->name('orders.update');
        Route::post('/orders/{order}/status', [OrderController::class, 'transition'])->name('orders.transition');
    });

    // Products: everyone sees them, only owners change them.
    Route::get('/products', [ProductController::class, 'index'])->middleware('ability:products.view')->name('products.index');
    Route::middleware('ability:products.manage')->group(function () {
        Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
        Route::post('/products', [ProductController::class, 'store'])->name('products.store');
        Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
        Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
        Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
    });

    // Settings: owner only.
    Route::middleware('ability:settings.manage')->prefix('settings')->name('settings.')->group(function () {
        Route::get('/shop', [ShopController::class, 'edit'])->name('shop');
        Route::put('/shop', [ShopController::class, 'update'])->name('shop.update');
        Route::get('/couriers', [CourierAccountController::class, 'index'])->name('couriers');
        Route::post('/couriers', [CourierAccountController::class, 'store'])->name('couriers.store');
        Route::post('/couriers/{account}/default', [CourierAccountController::class, 'makeDefault'])->name('couriers.default');
        Route::delete('/couriers/{account}', [CourierAccountController::class, 'destroy'])->name('couriers.destroy');
        Route::get('/staff', [StaffController::class, 'index'])->name('staff');
        Route::post('/staff', [StaffController::class, 'store'])->name('staff.store');
        Route::delete('/staff/{user}', [StaffController::class, 'destroy'])->name('staff.destroy');
    });
});

// Public checkout links and buyer tracking (no login).
Route::get('/s/{shop}/track/{token}', [CheckoutController::class, 'track'])->name('checkout.track');
Route::get('/s/{shop}/{product}', [CheckoutController::class, 'show'])->name('checkout.show');
Route::post('/s/{shop}/{product}', [CheckoutController::class, 'store'])->middleware('throttle:checkout')->name('checkout.store');

// Courier status webhooks.
Route::post('/webhooks/{provider}/{account}', CourierWebhookController::class)
    ->whereIn('provider', ['steadfast', 'pathao'])->whereUuid('account')
    ->middleware('throttle:600,1')->name('webhooks.courier');
