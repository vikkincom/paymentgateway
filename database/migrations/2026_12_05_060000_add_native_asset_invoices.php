<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('asset_methods', function(Blueprint $t) {
            $t->string('code',8)->primary();
            $t->boolean('enabled')->default(true);
            $t->decimal('fixed_fee',38,18)->default(0);
        });
        foreach (['BTC','ETH','USDC','USD','BRL','EUR','INR'] as $code) {
            DB::table('asset_methods')->insert(['code'=>$code]);
        }
        Schema::create('asset_wallets', function(Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained();
            $t->string('network',20);
            $t->string('address',100);
            $t->unique(['network','address']);
        });
        Schema::create('asset_invoices', function(Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained();
            $t->string('store_name',100);
            $t->uuid('request_key');
            $t->unique(['store_id','request_key']);
            $t->string('reference',30)->unique();
            $t->char('public_token',64)->unique();
            $t->string('description',500);
            $t->string('asset',8);
            $t->string('network',20);
            $t->string('mode',12);
            $t->foreignId('wallet_id')->nullable()->unique()->constrained('asset_wallets');
            $t->string('contract',42)->nullable();
            foreach (['subtotal','customer_fee','processing_fee','total'] as $field) $t->decimal($field,38,18);
            $t->string('status',24)->default('Awaiting payment');
            $t->unsignedInteger('stripe_attempt')->default(0);
            $t->string('provider_session')->nullable()->unique();
            $t->text('checkout_url')->nullable();
            $t->string('proof',100)->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
            $t->index(['store_id','asset','status']);
        });
        Schema::create('asset_claims', function(Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->constrained('asset_invoices');
            $t->string('txid',66);
            $t->unique(['invoice_id','txid']);
            $t->string('result',24)->default('Pending');
            $t->timestamps();
        });
    }
    public function down(): void
    {
        foreach (['asset_claims','asset_invoices','asset_wallets','asset_methods'] as $table) Schema::dropIfExists($table);
    }
};
