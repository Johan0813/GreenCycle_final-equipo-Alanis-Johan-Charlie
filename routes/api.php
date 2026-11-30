<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\ItemUseController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\TreeCareController;
use App\Http\Controllers\TreeHarvestController;
use App\Http\Controllers\TreesController;
use Illuminate\Support\Facades\Route;

Route::name('greencycle.')
    ->group(function (): void {
        Route::post('register', [AuthController::class, 'register'])
            ->middleware('throttle:5,1')
            ->name('register');

        Route::post('login', [AuthController::class, 'login'])
            ->middleware('throttle:5,1')
            ->name('login');

        Route::middleware('auth:sanctum')->group(function (): void {
            Route::get('user', [AuthController::class, 'me'])
                ->name('user');

            Route::post('logout', [AuthController::class, 'logout'])
                ->name('logout');

            Route::get('trees', [TreesController::class, 'index'])
                ->name('trees.index');

            Route::get('trees/{tree}', [TreesController::class, 'show'])
                ->name('trees.show');

            Route::post('trees', [TreesController::class, 'store'])
                ->name('trees.store');

            Route::post('trees/{tree}/care', [TreeCareController::class, 'care'])
                ->name('trees.care');

            Route::post('trees/{tree}/harvest', [TreeHarvestController::class, 'harvest'])
                ->name('trees.harvest');

            Route::get('shop/items', [ShopController::class, 'index'])
                ->name('items.index');

            Route::get('shop/items/{item}', [ShopController::class, 'show'])
                ->name('items.show');

            Route::post('shop/purchases', [PurchaseController::class, 'store'])
                ->name('purchases.store');

            Route::get('inventory', [InventoryController::class, 'index'])
                ->name('inventory.index');

            Route::post('inventory/{item}/use', [ItemUseController::class, 'store'])
                ->name('items.use');
        });
    });
