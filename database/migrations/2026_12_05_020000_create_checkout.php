<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('is_admin')->default(false);
        });
        Schema::table('stores', function (Blueprint $t) {
            $t->string('checkout_mode', 12)->default('preview');
            $t->unsignedSmallInteger('fee_bps')->default(0);
            $t->char('api_digest', 64)->nullable()->unique();
            $t->string('webhook_url', 512)->nullable();
            $t->text('webhook_secret')->nullable();
            $t->boolean('suspended')->default(false);
        });
        Schema::table('invoices', function (Blueprint $t) {
            $t->string('chain', 12)->default('preview')->index();
            $t->char('token_contract', 34)->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->unsignedSmallInteger('fee_bps')->default(0);
            $t->string('external_order', 100)->nullable();
            $t->timestamp('paid_at')->nullable();
        });
        Schema::create('deposit_addresses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained();
            $t->string('chain', 12);
            $t->char('address', 34)->collation('ascii_bin')->charset('ascii');
            $t->unique(['chain', 'address']);
            $t->foreignId('invoice_id')->nullable()->unique()->constrained();
        });
        Schema::create('transfers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->constrained();
            $t->string('chain', 12);
            $t->char('txid', 64)->index();
            $t->unsignedInteger('log_index');
            $t->unique(['chain', 'txid', 'log_index']);
            $t->unsignedBigInteger('block_height');
            $t->timestamp('confirmed_at');
            $t->decimal('amount', 65, 6);
            $t->decimal('fee', 20, 6)->default(0);
            $t->string('outcome', 32);
            $t->text('review_note')->nullable();
            $t->timestamp('reviewed_at')->nullable();
        });
        Schema::create('webhook_events', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('invoice_id')->unique()->constrained();
            $t->text('body');
            $t->string('destination', 512);
            $t->text('signing_key');
            $t->integer('attempts')->default(0);
            $t->timestamp('available_at')->index();
            $t->timestamp('delivered_at')->nullable();
            $t->string('last_error', 120)->nullable();
        });
        Schema::create('audit_log', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('store_id')->nullable()->index();
            $t->string('actor', 120);
            $t->string('action', 80);
            $t->string('detail', 512);
            $t->timestamp('created_at');
        });
        Schema::create('worker_health', function (Blueprint $t) {
            $t->string('worker')->primary();
            $t->timestamp('last_success_at')->nullable();
            $t->timestamp('last_run_at');
            $t->string('problem')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['worker_health','audit_log','webhook_events','transfers','deposit_addresses'] as $name) {
            Schema::dropIfExists($name);
        }
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn(['chain','token_contract','expires_at','fee_bps','external_order','paid_at']));
        Schema::table('stores', function (Blueprint $t) {
            $t->dropUnique(['api_digest']);
            $t->dropColumn(['checkout_mode','fee_bps','api_digest','webhook_url','webhook_secret','suspended']);
        });
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('is_admin'));
    }
};
