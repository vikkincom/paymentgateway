<?php

use App\Services\AssetVerifier;
use App\Services\FiatCheckout;
use App\Services\Gateway;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('gateway:monitor-assets',function (AssetVerifier $verifier,FiatCheckout $cards) {
    $errors=0;
    DB::table('asset_claims')->where('result','Pending')->where('updated_at','<',now()->subDays(7))->update(['result'=>'Expired']);
    $claims=DB::table('asset_claims as c')->join('asset_invoices as i','i.id','=','c.invoice_id')
        ->where('i.status','Awaiting payment')->where('c.result','Pending')->select('c.*');
    $claims->chunkById(50,function($rows) use($verifier,&$errors) {
        foreach ($rows as $row) {
            try { $verifier->verify($row); }
            catch (\Throwable $e) { $errors++; $this->error('Verification unavailable for claim '.$row->id); }
        }
    },'c.id','id');
    DB::table('asset_invoices')->where('status','Awaiting payment')->whereNotNull('provider_session')
        ->chunkById(50,function($rows) use($cards,&$errors) {
            foreach ($rows as $row) {
                try { $cards->refresh($row); }
                catch (\Throwable $e) { $errors++; $this->error('Card verification unavailable for '.$row->reference); }
            }
        });
    Gateway::workerHealth('asset-monitor',$errors);
    return $errors?1:0;
})->purpose('Verify submitted testnet transactions and Stripe test payments');
Schedule::command('gateway:monitor-assets')->everyMinute()->withoutOverlapping(60);
