<?php

use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\ProductPreviewController;
use App\Http\Controllers\SecureFileController;
use App\Http\Controllers\Storefront\HomeController;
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
});

Route::post('/logout', LogoutController::class)->middleware('auth')->name('logout');

Route::get('/files/{media:uuid}', SecureFileController::class)
    ->middleware(['auth', 'signed', 'private'])
    ->name('files.show');

Route::get('/preview/products/{revision}', ProductPreviewController::class)
    ->whereNumber('revision')
    ->middleware(['auth', 'private'])
    ->name('products.preview');
