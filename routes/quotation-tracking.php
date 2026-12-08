<?php

use App\Http\Controllers\Storefront\GuestQuotationMessageController;
use App\Http\Controllers\Storefront\QuotationTrackingController;
use Illuminate\Support\Facades\Route;

Route::prefix('track')->name('storefront.quote.track')->middleware('private:no-referrer')->group(function (): void {
    Route::get('/', [QuotationTrackingController::class, 'show']);
    Route::post('/exchange', [QuotationTrackingController::class, 'exchange'])->name('.exchange');
    Route::post('/revoke', [QuotationTrackingController::class, 'revoke'])->name('.revoke');
    Route::post('/renew', [QuotationTrackingController::class, 'renew'])->name('.renew');
    Route::post('/renew/verify', [QuotationTrackingController::class, 'verifyRenewal'])->name('.renew.verify');
    Route::post('/messages', [GuestQuotationMessageController::class, 'store'])
        ->middleware('throttle:12,1')
        ->name('.messages.store');
    Route::get('/offers/{offer}/pdf', [QuotationTrackingController::class, 'downloadOffer'])->where('offer', '[0-9]{1,18}')->name('.offers.pdf');
    Route::post('/offers/{offer}/decision/send', [QuotationTrackingController::class, 'sendDecisionCode'])->where('offer', '[0-9]{1,18}')->name('.offers.decision.send');
    Route::post('/offers/{offer}/decision/verify', [QuotationTrackingController::class, 'verifyDecision'])->where('offer', '[0-9]{1,18}')->name('.offers.decision.verify');
});
