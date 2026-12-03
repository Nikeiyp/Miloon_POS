<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\HoldOrderController;
use App\Http\Controllers\Owner\CategoryController;
use App\Http\Controllers\Owner\ModifierController;
use App\Http\Controllers\Owner\ProductController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OwnerDashboardController;
use App\Http\Controllers\PosController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

// Admin POS
// Admin POS
Route::middleware(['auth', 'role:admin'])
    ->prefix('pos')->name('pos.')
    ->group(function () {
        Route::get('/', [PosController::class, 'index'])->name('index');
        Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout');
        Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
        Route::post('/orders/{order}/confirm-qris', [OrderController::class, 'confirmQris'])->name('orders.confirm-qris');

        Route::get('/holds', [HoldOrderController::class, 'index'])->name('holds.index');
        Route::post('/holds', [HoldOrderController::class, 'store'])->name('holds.store');
        Route::get('/holds/{hold}', [HoldOrderController::class, 'show'])->name('holds.show');
        Route::put('/holds/{hold}', [HoldOrderController::class, 'update'])->name('holds.update');
        Route::delete('/holds/{hold}', [HoldOrderController::class, 'destroy'])->name('holds.destroy');
    });

// Owner app
Route::middleware(['auth', 'role:owner'])
    ->prefix('owner')->name('owner.')
    ->group(function () {
        Route::get('/', [OwnerDashboardController::class, 'index'])->name('dashboard');

        Route::resource('categories', CategoryController::class)->except('show');
        Route::resource('products', ProductController::class)->except('show');
        Route::resource('modifiers', ModifierController::class)->except('show');
    });