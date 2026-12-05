<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('stores',fn(Blueprint $t)=>$t->char('receiving_address',34)->nullable()->change());
    }
    public function down(): void
    {
        if (DB::table('stores')->whereNull('receiving_address')->exists()) {
            throw new RuntimeException('Assign a TRON address to native-only stores before reverting this migration.');
        }
        Schema::table('stores',fn(Blueprint $t)=>$t->char('receiving_address',34)->nullable(false)->change());
    }
};
