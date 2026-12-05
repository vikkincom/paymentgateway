<?php

namespace App\Http;

use App\Services\AssetInvoices;
use App\Services\FiatCheckout;
use App\Services\Gateway;
use App\Services\PaymentAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AssetPayments
{
    public function index(Request $r)
    {
        $admin=$r->routeIs('admin.assets');
        $store=$r->user()->store;
        $query=DB::table('asset_invoices')->when(!$admin,fn($q)=>$q->where('store_id',$store?->id??0));
        $totals=(clone $query)->where('status','Paid')->groupBy('asset')->orderBy('asset')
            ->selectRaw('asset, SUM(total) as gross, SUM(customer_fee+processing_fee) as earned, SUM(subtotal-processing_fee) as net')->get();
        $networks=$store?DB::table('asset_wallets')->where('store_id',$store->id)
            ->whereNotIn('id',DB::table('asset_invoices')->whereNotNull('wallet_id')->select('wallet_id'))->distinct()->pluck('network'):collect();
        $ready=['signet'=>$networks->contains('signet'),'sepolia'=>$networks->contains('sepolia') && (bool)config('assets.sepolia_rpc'),
            'stripe-test'=>$store && AssetInvoices::stripeReady($store->id)];
        $page=$query->orderByDesc('id')->paginate(20,['reference','store_name','public_token','asset','mode','total','status','description']);
        return view('app',['screen'=>$admin?'asset-admin':'assets','data'=>['methods'=>PaymentAssets::catalog($admin),
            'bps'=>\App\Services\Pricing::settings()['bps'],'store'=>$store?->name,'invoices'=>$page->items(),'totals'=>$totals,'next'=>$page->nextPageUrl(),'prev'=>$page->previousPageUrl(),
            'ready'=>$ready,'request_key'=>(string)Str::uuid(),'notice'=>session('asset_notice'),
            'wallets'=>$admin?DB::table('asset_wallets as w')->join('stores as s','s.id','=','w.store_id')
                ->whereNotIn('w.id',DB::table('asset_invoices')->whereNotNull('wallet_id')->select('wallet_id'))
                ->groupBy('s.id','s.name','w.network')->selectRaw('s.id,s.name,w.network,count(*) as available')->get():[]]]);
    }

    public function create(Request $r)
    {
        $api=$r->attributes->get('api_store');
        $store=$api ?: $r->user()->store;
        abort_unless($store,422,'Create a store before issuing invoices.');
        if ($api) $r->merge(['request_key'=>$r->header('Idempotency-Key')]);
        $d=$r->validate(['asset'=>['required',Rule::in(array_keys(PaymentAssets::CATALOG))],
            'amount'=>['required','string','max:38'],'request_key'=>['required','uuid'],
            'mode'=>['sometimes','required','in:preview,sandbox'],'description'=>['required','string','max:500']]);
        $i=AssetInvoices::issue($store,$d);
        $public=AssetInvoices::resource($i);
        return $r->expectsJson()||$api ? response()->json($public+['payment_url'=>rtrim(config('app.url'),'/').$public['public_path']],201)
            :redirect($public['public_path']);
    }

    public function apiShow(Request $r,string $reference)
    {
        $i=DB::table('asset_invoices')->where(['store_id'=>$r->attributes->get('api_store')->id,'reference'=>$reference])->firstOrFail();
        return response()->json(AssetInvoices::resource($i));
    }

    public function show(Request $r,string $token)
    {
        $i=DB::table('asset_invoices')->where('public_token',$token)->firstOrFail();
        $public=AssetInvoices::resource($i);
        return $r->expectsJson()?response()->json($public):view('app',['screen'=>'asset-public','data'=>['invoice'=>$public,'notice'=>session('asset_notice')]]);
    }

    public function claim(Request $r,string $token)
    {
        DB::transaction(function() use($r,$token) {
            $i=DB::table('asset_invoices')->where('public_token',$token)->lockForUpdate()->firstOrFail();
            abort_unless($i->mode==='sandbox' && $i->wallet_id && $i->status==='Awaiting payment',422);
            $pattern=$i->network==='signet'?'/^[0-9a-f]{64}$/iD':'/^0x[0-9a-f]{64}$/iD';
            $d=$r->validate(['txid'=>['required','string','regex:'.$pattern]]);
            $key=['invoice_id'=>$i->id,'txid'=>strtolower($d['txid'])];
            $prior=DB::table('asset_claims')->where($key)->first();
            if (!$prior) DB::table('asset_claims')->insert($key+['created_at'=>now(),'updated_at'=>now()]);
            elseif ($prior->result==='Expired') DB::table('asset_claims')->where('id',$prior->id)->update(['result'=>'Pending','updated_at'=>now()]);
        },3);
        return back()->with('asset_notice','Transaction submitted for verification.');
    }

    public function card(string $token,FiatCheckout $checkout)
    {
        $i=DB::table('asset_invoices')->where('public_token',$token)->firstOrFail();
        try { $url=$checkout->start($i); }
        catch (\Illuminate\Http\Client\HttpClientException|\UnexpectedValueException $e) {
            throw ValidationException::withMessages(['card'=>'The provider could not open test checkout. Check the amount and provider configuration, then retry.']);
        }
        return redirect()->away($url);
    }

    public function settings(Request $r,string $code)
    {
        abort_unless(isset(PaymentAssets::CATALOG[$code]),404);
        $d=$r->validate(['enabled'=>['required','boolean'],'fixed_fee'=>['required','string','max:38']]);
        $fixed=PaymentAssets::amount($d['fixed_fee'],$code,true);
        DB::transaction(function() use($r,$d,$code,$fixed) {
            DB::table('asset_methods')->where('code',$code)->update(['enabled'=>$d['enabled'],'fixed_fee'=>(string)$fixed]);
            Gateway::audit(null,'admin:'.$r->user()->id,'asset.settings',$code.' fixed='.$fixed.' enabled='.(int)$d['enabled']);
        });
        return redirect('/admin/assets')->with('asset_notice','Payment method saved.');
    }

    public function wallet(Request $r)
    {
        $d=$r->validate(['store_id'=>['required','integer','exists:stores,id'],'network'=>['required','in:signet,sepolia'],
            'address'=>['required','string','max:100']]);
        $d['address']=PaymentAssets::walletAddress($d['network'],$d['address']);
        DB::transaction(function() use($r,$d) {
            try {DB::table('asset_wallets')->insert($d);}
            catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
                throw ValidationException::withMessages(['address'=>'This test address has already been provisioned.']);
            }
            Gateway::audit($d['store_id'],'admin:'.$r->user()->id,'asset.wallet',$d['network'].' '.$d['address']);
        });
        return redirect('/admin/assets')->with('asset_notice','Test address added.');
    }
}
