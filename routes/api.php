<?php

use App\Http\NoStore;
use App\Http\StoreApi;
use Illuminate\Support\Facades\Route;

Route::middleware([StoreApi::class,'throttle:90,1',NoStore::class])->group(function () {
    Route::post('/asset-invoices',[\App\Http\AssetPayments::class,'create']);
    Route::get('/asset-invoices/{reference}',[\App\Http\AssetPayments::class,'apiShow']);
    Route::post('/invoices',[StoreApi::class,'create']);
    Route::get('/invoices/{reference}',[StoreApi::class,'show']);
});
