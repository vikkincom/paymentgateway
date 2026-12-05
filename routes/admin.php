<?php

use App\Http\AdminActions;
use App\Http\AdminOnly;
use App\Http\AuthController;
use App\Http\Platform;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/admin/login', fn (Request $r) => $r->user()?->is_admin ? redirect('/admin')
    : view('app',['screen' => 'login','data' => ['admin_login' => true]]))->name('admin.login');
Route::post('/admin/login',[AuthController::class,'login'])->name('admin.authenticate')->middleware('throttle:10,1');

Route::prefix('admin')->middleware(AdminOnly::class)->group(function () {
    Route::get('/assets',[\App\Http\AssetPayments::class,'index'])->name('admin.assets');
    Route::post('/assets/wallets',[\App\Http\AssetPayments::class,'wallet']);
    Route::post('/assets/methods/{code}',[\App\Http\AssetPayments::class,'settings']);
    Route::get('/revenue',[\App\Http\Commerce::class,'billing'])->name('admin.revenue');
    Route::post('/revenue/charges',[\App\Http\Commerce::class,'charges']);
    Route::post('/revenue/currencies/{code?}',[\App\Http\Commerce::class,'currency'])->where('code','[A-Z]{3,8}');
    Route::post('/revenue/statements',[\App\Http\Commerce::class,'statement']);
    Route::get('/',[Platform::class,'show']);
    Route::get('/stores/{id}',[Platform::class,'store'])->whereNumber('id');
    Route::get('/{section}',[Platform::class,'register'])->whereIn('section',['accounts','stores','invoices','payments','deliveries','audit']);
    Route::post('/accounts/{id}/role',[AdminActions::class,'role'])->whereNumber('id')->middleware('throttle:10,1');
    Route::post('/accounts/{id}/access',[AdminActions::class,'access'])->whereNumber('id');
    Route::post('/issuance',[AdminActions::class,'issuance']);
    Route::post('/password',[AdminActions::class,'password'])->middleware('throttle:10,1');
    Route::post('/stores/{id}',[Platform::class,'update'])->whereNumber('id');
    Route::post('/stores/{id}/mode',[AdminActions::class,'mode'])->whereNumber('id');
    Route::post('/stores/{id}/addresses',[AdminActions::class,'address'])->whereNumber('id');
    Route::post('/stores/{id}/revoke-key',[AdminActions::class,'revokeKey'])->whereNumber('id');
    Route::post('/payments/{id}/review',[\App\Http\Operations::class,'review'])->whereNumber('id')->name('admin.review');
    Route::post('/deliveries/{id}/retry',[AdminActions::class,'retry'])->whereUuid('id');
});
