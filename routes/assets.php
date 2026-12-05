<?php

use App\Http\AssetPayments;
use Illuminate\Support\Facades\Route;

Route::get('/payment-methods',fn()=>view('app',['screen'=>'payment-methods','data'=>['methods'=>array_merge([['code'=>'USDT','name'=>'Tether USD','network'=>'tron']],\App\Services\PaymentAssets::catalog())]]));
Route::get('/asset-invoices',[AssetPayments::class,'index'])->middleware('auth');
Route::post('/asset-invoices',[AssetPayments::class,'create'])->middleware(['auth','throttle:60,1,asset-issue']);
Route::get('/pay/{token}',[AssetPayments::class,'show'])->where('token','[0-9a-f]{64}');
Route::post('/pay/{token}/transaction',[AssetPayments::class,'claim'])->where('token','[0-9a-f]{64}')->middleware('throttle:8,1,asset-proof');
Route::post('/pay/{token}/card',[AssetPayments::class,'card'])->where('token','[0-9a-f]{64}')->middleware('throttle:10,1,asset-card');
