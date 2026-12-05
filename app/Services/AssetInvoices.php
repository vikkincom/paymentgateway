<?php

namespace App\Services;

use App\Models\Store;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AssetInvoices
{
    public static function issue(Store $store,array $data): object
    {
        return DB::transaction(function() use($store,$data) {
            $store=Store::lockForUpdate()->findOrFail($store->id);
            $asset=$data['asset'];
            [, $network,$precision]=PaymentAssets::CATALOG[$asset];
            $subtotal=PaymentAssets::amount($data['amount'],$asset);
            $mode=$data['mode'] ?? 'preview';
            $existing=DB::table('asset_invoices')->where(['store_id'=>$store->id,'request_key'=>$data['request_key']])->first();
            if ($existing) {
                abort_if($existing->description!==$data['description'] || $existing->asset!==$asset ||
                    $existing->mode!==$mode || !$subtotal->isEqualTo($existing->subtotal),409,'Invoice request already used.');
                return $existing;
            }
            $control=DB::table('platform_controls')->where('id',1)->sharedLock()->firstOrFail();
            $method=DB::table('asset_methods')->where('code',$asset)->sharedLock()->firstOrFail();
            if ($control->issuance_paused || $store->suspended || !$method->enabled) {
                throw ValidationException::withMessages(['asset'=>'Issuance is paused for this store or payment method.']);
            }
            $wallet=null;
            if ($mode==='sandbox') {
                if ($network==='stripe-test') {
                    if (!self::stripeReady($store->id)) throw ValidationException::withMessages(['mode'=>'Configure the store’s Stripe test account first.']);
                } else {
                    if ($network==='sepolia' && !config('assets.sepolia_rpc')) throw ValidationException::withMessages(['mode'=>'Configure the Sepolia test RPC first.']);
                    $wallet=DB::table('asset_wallets')->where(['store_id'=>$store->id,'network'=>$network])
                        ->whereNotIn('id', DB::table('asset_invoices')->whereNotNull('wallet_id')->select('wallet_id'))
                        ->orderBy('id')->lockForUpdate()->value('id');
                    if (!$wallet) throw ValidationException::withMessages(['mode'=>'Add a fresh test address for this store and network first.']);
                }
            }
            $customer=$subtotal->multipliedBy($control->customer_fee_bps)->dividedBy(10000,$precision,RoundingMode::Down)->plus($method->fixed_fee);
            $processing=$subtotal->multipliedBy($store->fee_bps)->dividedBy(10000,$precision,RoundingMode::Down);
            $total=$subtotal->plus($customer);
            if ($mode==='sandbox' && $network==='stripe-test' && $total->withPointMovedRight(2)->isGreaterThan('99999999')) {
                throw ValidationException::withMessages(['amount'=>'The total exceeds the card checkout limit.']);
            }
            $id=DB::table('asset_invoices')->insertGetId(['store_id'=>$store->id,'store_name'=>$store->name,
                'request_key'=>$data['request_key'],'reference'=>'PAY-'.strtoupper(Str::random(16)),
                'public_token'=>bin2hex(random_bytes(32)),'description'=>$data['description'],'asset'=>$asset,
                'network'=>$network,'mode'=>$mode,'wallet_id'=>$wallet,'contract'=>$asset==='USDC'?PaymentAssets::USDC_CONTRACT:null,
                'subtotal'=>(string)$subtotal,'customer_fee'=>(string)$customer,'processing_fee'=>(string)$processing,'total'=>(string)$total,
                'created_at'=>now(),'updated_at'=>now()]);
            Gateway::audit($store->id,'merchant:'.$store->user_id,'asset.issued',$asset.' '.$total.' '.$mode);
            return DB::table('asset_invoices')->find($id);
        },3);
    }

    public static function activity(?int $storeId)
    {
        return DB::table('asset_invoices')->when($storeId!==null,fn($q)=>$q->where('store_id',$storeId))
            ->groupBy('asset')->orderBy('asset')->selectRaw("asset,COUNT(*) as issued,SUM(CASE WHEN status='Paid' THEN total ELSE 0 END) as paid")->get();
    }

    public static function stripeReady(int $store): bool
    {
        return $store===config('assets.stripe_store') && str_starts_with((string)config('assets.stripe_key'),'sk_test_');
    }

    public static function resource(object $invoice): array
    {
        $data=(array)$invoice;
        $public=array_intersect_key($data,array_flip(['reference','store_name','description','asset','network','mode','contract','status','paid_at','proof']));
        foreach (['subtotal','customer_fee','total'] as $field) $public[$field]=PaymentAssets::display($data[$field]);
        $public['address']=$invoice->wallet_id?DB::table('asset_wallets')->where('id',$invoice->wallet_id)->value('address'):null;
        $public['verification']=$invoice->wallet_id && !$invoice->paid_at ? DB::table('asset_claims')->where('invoice_id',$invoice->id)->latest('id')->value('result') : null;
        $public['public_path']='/pay/'.$invoice->public_token;
        return $public;
    }

    public static function settle(int $id,string $proof): void
    {
        DB::transaction(function() use($id,$proof) {
            $i=DB::table('asset_invoices')->where('id',$id)->lockForUpdate()->firstOrFail();
            if ($i->status==='Paid' || $i->mode!=='sandbox') return;
            DB::table('asset_invoices')->where('id',$id)->update(['status'=>'Paid','paid_at'=>now(),'proof'=>$proof,'updated_at'=>now()]);
            Gateway::audit($i->store_id,'asset-monitor','asset.paid',$i->reference.' '.$i->asset.' '.$proof);
        },3);
    }
}
