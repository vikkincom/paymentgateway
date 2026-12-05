<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('platform_controls',function (Blueprint $t) {
            $t->unsignedTinyInteger('id')->primary();
            $t->boolean('issuance_paused')->default(false);
        });
        DB::table('platform_controls')->insert(['id'=>1,'issuance_paused'=>false]);
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_controls');
    }
};
