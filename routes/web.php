<?php

use App\Domain\Quotations\OfferDelivery;
use App\Enums\OfferingType;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\ProductPreviewController;
use App\Http\Controllers\SecureFileController;
use App\Http\Controllers\Storefront\BecomeSupplierController;
use App\Http\Controllers\Storefront\CategoryIndexController;
use App\Http\Controllers\Storefront\ContactController;
use App\Http\Controllers\Storefront\ContentPageController;
use App\Http\Controllers\Storefront\CurrencyController;
use App\Http\Controllers\Storefront\CustomerQuotationController;
use App\Http\Controllers\Storefront\FaqController;
use App\Http\Controllers\Storefront\HomeController;
use App\Http\Controllers\Storefront\OfferController;
use App\Http\Controllers\Storefront\ProductIndexController;
use App\Http\Controllers\Storefront\ProductShowController;
use App\Http\Controllers\Storefront\QuoteController;
use App\Http\Controllers\Storefront\QuoteSubmissionController;
use App\Http\Controllers\Storefront\RobotsController;
use App\Http\Controllers\Storefront\SitemapController;
use App\Http\Controllers\Storefront\SupplierIndexController;
use App\Http\Controllers\Storefront\SupplierShowController;
use App\Http\Controllers\Storefront\WishlistController;
use App\Livewire\Storefront\Account\Profile;
use App\Livewire\Storefront\Auth\ForgotPassword;
use App\Livewire\Storefront\Auth\Login;
use App\Livewire\Storefront\Auth\Register;
use App\Livewire\Storefront\Auth\ResetPassword;
use App\Livewire\Storefront\Auth\VerifyEmail;
use Illuminate\Support\Facades\Route;

/*
 * Customer website. The admin (/admin) and supplier (/vendor) panels register their own routes through Filament.
 * tests/Feature/Access/RouteAccessTest.php (AC-01) lists every route with the expected result for every persona; a
 * route added here without an entry there fails the build.
 */

Route::get('/', HomeController::class)->name('home');
Route::get('/products', ProductIndexController::class)->name('storefront.products.index');
Route::get('/products/{slug}', ProductShowController::class)->name('storefront.products.show');
Route::get('/categories', CategoryIndexController::class)->name('storefront.categories.index');
Route::get('/categories/{slug}', ProductIndexController::class)->name('storefront.categories.show');
Route::get('/suppliers', SupplierIndexController::class)->name('storefront.suppliers.index');
Route::get('/suppliers/{slug}', SupplierShowController::class)->name('storefront.suppliers.show');
// The sourcing-type pages: /custom-manufacturing, /pre-order and /ready-to-ship. The old address still works.
Route::redirect('/white-labeling', '/custom-manufacturing', 301)->name('storefront.offerings.legacy');
Route::get('/{offering}', ProductIndexController::class)
    ->whereIn('offering', OfferingType::slugs())
    ->name('storefront.offerings.show');
Route::middleware('private:no-referrer')->group(function (): void {
    Route::get('/request-quote', QuoteController::class)->name('storefront.quote');
    Route::post('/request-quote', [QuoteSubmissionController::class, 'store'])->name('storefront.quote.store');
    Route::get('/request-quote/verify', [QuoteSubmissionController::class, 'verification'])->name('storefront.quote.verify');
    Route::post('/request-quote/verify', [QuoteSubmissionController::class, 'verify'])->middleware('throttle:40,1')->name('storefront.quote.verify.submit');
    Route::post('/request-quote/resend', [QuoteSubmissionController::class, 'resend'])->middleware('throttle:12,1')->name('storefront.quote.resend');
    Route::get('/request-quote/received', [QuoteSubmissionController::class, 'received'])->name('storefront.quote.received');
});
require __DIR__.'/quotation-tracking.php';
require __DIR__.'/customer-quotation-messages.php';

Route::get('/q/verify/{token}', [OfferController::class, 'verify'])
    ->where('token', OfferDelivery::VERIFICATION_PATTERN)
    ->middleware(['private:no-referrer', 'throttle:30,1'])->name('storefront.quotations.verify');
Route::middleware(['auth', 'customer:verified', 'private:no-referrer'])->group(function (): void {
    Route::get('/q/{number}/pdf', [OfferController::class, 'download'])->name('quotation-offers.pdf');
});

Route::get('/become-a-supplier', BecomeSupplierController::class)->name('storefront.become-supplier');

// Content pages. About, terms and privacy have fixed addresses; other published pages live under /pages.
Route::get('/about', ContentPageController::class)->defaults('slug', 'about')->name('storefront.about');
Route::get('/terms', ContentPageController::class)->defaults('slug', 'terms')->name('storefront.terms');
Route::get('/privacy', ContentPageController::class)->defaults('slug', 'privacy')->name('storefront.privacy');
Route::get('/pages/{slug}', ContentPageController::class)->name('storefront.pages.show');
Route::get('/faqs', FaqController::class)->name('storefront.faqs');
Route::get('/contact', [ContactController::class, 'show'])->name('storefront.contact');
Route::post('/contact', [ContactController::class, 'store'])->name('storefront.contact.store');

Route::post('/currency', CurrencyController::class)->middleware('throttle:60,1')->name('storefront.currency');
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/robots.txt', RobotsController::class)->name('robots');

Route::middleware(['guest', 'private'])->group(function () {
    Route::livewire('/login', Login::class)->name('login');
    Route::livewire('/register', Register::class)->name('register');
    Route::livewire('/forgot-password', ForgotPassword::class)->name('password.request');
});
Route::livewire('/reset-password/{token}', ResetPassword::class)
    ->middleware(['guest', 'private:no-referrer'])
    ->name('password.reset');

Route::middleware(['auth', 'customer', 'private'])->group(function () {
    Route::livewire('/verify-email', VerifyEmail::class)->name('verification.notice');
});
Route::middleware(['auth', 'customer:verified', 'private'])->group(function () {
    Route::livewire('/account', Profile::class)->name('account');
    Route::get('/account/quotations', [CustomerQuotationController::class, 'index'])->name('storefront.quotations.index');
    Route::get('/account/quotations/{code}', [CustomerQuotationController::class, 'show'])->name('storefront.quotations.show');
    Route::post('/account/quotations/{code}/offers/{number}/decision', [OfferController::class, 'decide'])
        ->middleware('throttle:30,1')->name('storefront.quotations.decide');
    Route::get('/wishlist', [WishlistController::class, 'index'])->name('storefront.wishlist');
    Route::post('/wishlist/{slug}', [WishlistController::class, 'toggle'])->middleware('throttle:60,1')->name('storefront.wishlist.toggle');
});

Route::post('/logout', LogoutController::class)->middleware('auth')->name('logout');

Route::get('/files/{media:uuid}', SecureFileController::class)
    ->middleware(['auth', 'signed', 'private'])
    ->name('files.show');

Route::get('/preview/products/{revision}', ProductPreviewController::class)
    ->whereNumber('revision')
    ->middleware(['auth', 'private'])
    ->name('products.preview');
