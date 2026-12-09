<?php

use App\Http\Controllers\Storefront\CustomerQuotationMessageController;
use Illuminate\Support\Facades\Route;

Route::post('/account/quotations/{code}/messages', [CustomerQuotationMessageController::class, 'store'])
    ->middleware(['auth', 'customer:verified', 'private', 'throttle:12,1'])
    ->name('storefront.quotations.messages.store');
