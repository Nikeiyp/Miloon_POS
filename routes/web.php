<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\HoldOrderController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\Owner\ApprovalController;
use App\Http\Controllers\Owner\CategoryController;
use App\Http\Controllers\Owner\InventoryItemController;
use App\Http\Controllers\Owner\ModifierController;
use App\Http\Controllers\Owner\ProductController;
use App\Http\Controllers\Owner\RecipeController;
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
Route::middleware(['auth', 'role:admin'])
    ->prefix('pos')->name('pos.')
    ->group(function () {
        Route::get('/', [PosController::class, 'index'])->name('index');
        Route::get('/stock', [PosController::class, 'stock'])->name('stock');
        Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout');

        Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
        Route::post('/orders/{order}/advance', [OrderController::class, 'advance'])->name('orders.advance');
        Route::post('/orders/{order}/cancel-request', [OrderController::class, 'requestCancel'])->name('orders.cancel-request');
        Route::post('/orders/{order}/confirm-qris', [OrderController::class, 'confirmQris'])->name('orders.confirm-qris');
        Route::post('/orders/{order}/cancel', [OrderController::class, 'cancelPending'])->name('orders.cancel');

        Route::get('/holds', [HoldOrderController::class, 'index'])->name('holds.index');
        Route::post('/holds', [HoldOrderController::class, 'store'])->name('holds.store');
        Route::get('/holds/{hold}', [HoldOrderController::class, 'show'])->name('holds.show');
        Route::put('/holds/{hold}', [HoldOrderController::class, 'update'])->name('holds.update');
        Route::delete('/holds/{hold}', [HoldOrderController::class, 'destroy'])->name('holds.destroy');

        Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
        Route::post('/inventory/receive', [InventoryController::class, 'receive'])->name('inventory.receive');
        Route::post('/inventory/transfer', [InventoryController::class, 'transfer'])->name('inventory.transfer');
    });

// Owner app
Route::middleware(['auth', 'role:owner'])
    ->prefix('owner')->name('owner.')
    ->group(function () {
        Route::get('/', [OwnerDashboardController::class, 'index'])->name('dashboard');

        Route::resource('categories', CategoryController::class)->except('show');
        Route::resource('products', ProductController::class)->except('show');
        Route::resource('modifiers', ModifierController::class)->except('show');
        Route::resource('inventory', InventoryItemController::class)
            ->except('show')
            ->parameters(['inventory' => 'item']);

        Route::get('products/{product}/recipe', [RecipeController::class, 'editProduct'])->name('products.recipe');
        Route::put('products/{product}/recipe', [RecipeController::class, 'updateProduct'])->name('products.recipe.update');
        Route::get('modifiers/{modifier}/recipe', [RecipeController::class, 'editModifier'])->name('modifiers.recipe');
        Route::put('modifiers/{modifier}/recipe', [RecipeController::class, 'updateModifier'])->name('modifiers.recipe.update');

        Route::get('approvals', [ApprovalController::class, 'index'])->name('approvals.index');
        Route::post('approvals/{approval}/decide', [ApprovalController::class, 'decide'])->name('approvals.decide');
    });