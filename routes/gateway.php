<?php

use App\Http\Guides;
use App\Http\Operations;
use App\Http\StoreApi;
use Illuminate\Support\Facades\Route;

require __DIR__.'/admin.php';

Route::get('/docs/{section?}', [Guides::class,'show']);
Route::get('/i/{token}/receipt',[Operations::class,'receipt'])->where('token','[0-9a-f]{64}');
Route::middleware('auth')->group(function () {
    Route::get('/transactions',[Operations::class,'history']);
    Route::get('/transactions.csv',[Operations::class,'export']);
    Route::post('/transactions/{id}/review',[Operations::class,'review'])->whereNumber('id');
    Route::get('/integrations',[Operations::class,'integrations']);
    Route::post('/integrations',[Operations::class,'credentials'])->middleware('throttle:20,1');

});

