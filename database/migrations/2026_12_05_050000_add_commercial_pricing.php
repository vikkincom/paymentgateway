<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('pricing_currencies', function (Blueprint $t) {
            $t->string('code',8)->primary();
            $t->string('name',60);
            $t->decimal('units_per_usdt',24,10)->nullable();
            $t->boolean('enabled')->default(false);
            $t->timestamps();
        });
        foreach (['USDT'=>'Tether USD','BRL'=>'Brazilian real','INR'=>'Indian rupee','USD'=>'US dollar','EUR'=>'Euro'] as $code=>$name) {
            DB::table('pricing_currencies')->insert(['code'=>$code,'name'=>$name,'units_per_usdt'=>$code==='USDT'?'1':null,
                'enabled'=>$code==='USDT','created_at'=>now(),'updated_at'=>now()]);
        }
        Schema::table('platform_controls',function(Blueprint $t) {
            $t->unsignedSmallInteger('customer_fee_bps')->default(0);
            $t->decimal('customer_fee_fixed',20,6)->default(0);
        });
        Schema::table('invoices',function(Blueprint $t) {
            $t->string('purpose',12)->default('sale')->index();
            $t->string('price_currency',8)->default('USDT');
            $t->decimal('price_amount',20,6)->nullable();
            $t->decimal('price_rate',24,10)->default(1);
            $t->decimal('subtotal',20,6)->nullable();
            $t->decimal('customer_fee',20,6)->default(0);
            $t->unsignedSmallInteger('customer_fee_bps')->default(0);
            $t->decimal('customer_fee_fixed',20,6)->default(0);
        });
        Schema::table('transfers',fn(Blueprint $t) => $t->foreignId('fee_bill_id')->nullable()->constrained('invoices'));
    }
    public function down(): void
    {
        Schema::table('transfers',function(Blueprint $t){$t->dropConstrainedForeignId('fee_bill_id');});
        Schema::table('invoices',fn(Blueprint $t)=>$t->dropColumn(['purpose','price_currency','price_amount','price_rate','subtotal','customer_fee','customer_fee_bps','customer_fee_fixed']));
        Schema::table('platform_controls',fn(Blueprint $t)=>$t->dropColumn(['customer_fee_bps','customer_fee_fixed']));
        Schema::dropIfExists('pricing_currencies');
    }
};
