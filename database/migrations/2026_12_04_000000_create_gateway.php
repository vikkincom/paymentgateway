<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->string('email')->unique();
            $t->string('password');
            $t->rememberToken();
            $t->timestamps();
        });
        Schema::create('stores', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('name', 100);
            $t->char('receiving_address', 34);
            $t->timestamps();
        });
        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained()->cascadeOnDelete();
            $t->uuid('request_key');
            $t->unique(['store_id', 'request_key']);
            $t->string('reference', 24)->unique();
            $t->char('public_token', 64)->unique();
            $t->string('store_name', 100);
            $t->char('receiving_address', 34);
            $t->string('description', 500);
            $t->decimal('amount', 20, 6);
            $t->string('network', 24)->default('TRON (TRC-20)');
            $t->string('currency', 8)->default('USDT');
            $t->string('status', 32)->default('Awaiting payment');
            $t->timestamps();
            $t->index(['store_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('stores');
        Schema::dropIfExists('users');
    }
};
