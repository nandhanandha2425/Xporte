<?php

use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\SearchSuggestionController;
use App\Http\Controllers\Api\V1\SupplierController;
use Illuminate\Support\Facades\Route;

/*
 * Public JSON API v1 (docs/plan.md §9.4): read-only, rate-limited, reading only the public catalog. Responses are API
 * Resources that list their fields explicitly (PV-03). An API for signed-in customers waits for the mobile app.
 */

Route::prefix('v1')->name('api.v1.')->middleware('throttle:catalog-api')->group(function () {
    Route::get('/categories', CategoryController::class)->name('categories.index');
    Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    Route::get('/products/{slug}', [ProductController::class, 'show'])->name('products.show');
    Route::get('/suppliers/{slug}', SupplierController::class)->name('suppliers.show');
    Route::get('/search/suggest', SearchSuggestionController::class)->name('search.suggest');
});
