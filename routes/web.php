<?php

use App\Http\AuthController;
use App\Http\MerchantController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

require __DIR__.'/assets.php';

require __DIR__.'/gateway.php';

Route::get('/', [\App\Http\Commerce::class,'landing']);
Route::get('/billing',[\App\Http\Commerce::class,'billing'])->middleware('auth');
Route::middleware('guest')->group(function () {
    Route::view('/login', 'app', ['screen' => 'login', 'data' => []])->name('login');
    Route::view('/register', 'app', ['screen' => 'register', 'data' => []]);
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:8,1');
});

Route::get('/i/{token}', [MerchantController::class, 'checkout'])->where('token', '[0-9a-f]{64}')->name('invoice.public');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/dashboard', [MerchantController::class, 'dashboard']);
    Route::get('/invoices', [MerchantController::class, 'index']);
    Route::get('/store', [MerchantController::class, 'settings']);
    Route::get('/invoices/new', fn (Request $r) => $r->user()->store
        ? view('app', ['screen' => 'new', 'data' => ['store' => $r->user()->store->only('name'), 'request_key' => (string) \Illuminate\Support\Str::uuid()] + \App\Services\Pricing::options()])
        : redirect('/store'));
    Route::get('/invoices/{id}', [MerchantController::class, 'details'])->whereNumber('id');
    Route::prefix('api')->group(function () {
        Route::put('/store', [MerchantController::class, 'save']);
        Route::get('/stores/{id}', [MerchantController::class, 'storeDetails'])->whereNumber('id');
        Route::get('/invoices', [MerchantController::class, 'invoicePage']);
        Route::get('/invoices/{id}', [MerchantController::class, 'details'])->whereNumber('id');
        Route::post('/invoices', [MerchantController::class, 'create'])->middleware('throttle:60,1');
    });
});
