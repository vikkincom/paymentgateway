<?php

namespace App\Http;

use App\Services\FeeBilling;
use App\Services\Gateway;
use App\Services\Pricing;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Commerce
{
    public function landing(Request $r)
    {
        return view('app',['screen'=>'landing','data'=>['charges'=>Pricing::settings(),'signed_in'=>(bool)$r->user()]]);
    }

    public function billing(Request $r)
    {
        $admin = $r->routeIs('admin.revenue');
        $store = $admin ? null : ($r->user()->store?->id ?? 0);
        $bills=FeeBilling::bills($store);
        $statement = null;
        if ($r->filled('statement')) {
            $id = $r->validate(['statement'=>['required','integer','min:1']])['statement'];
            $bill = \App\Models\Invoice::where('purpose','platform_fee')->when($store!==null, fn($q)=>$q->where('store_id',$store))->findOrFail($id);
            $statement = ['reference'=>$bill->reference,'items'=>FeeBilling::lines($bill->id)];
        }
        return view('app',['screen'=>$admin?'revenue':'billing','data'=>[
            'statement'=>$statement,'charges'=>Pricing::settings(),'balances'=>FeeBilling::balances($store),'bills'=>$bills->items(),
            'currencies'=>$admin?DB::table('pricing_currencies')->orderBy('code')->get():[],
            'next'=>$bills->nextPageUrl(),'prev'=>$bills->previousPageUrl(),'notice'=>session('commerce_notice')]]);
    }

    public function charges(Request $r)
    {
        $d=$r->validate(['percent'=>['required','regex:/^(?:0|[1-9][0-9]{0,2})(?:\.[0-9]{1,2})?$/D','numeric','between:0,100'],
            'fixed'=>['required','regex:/^(?:0|[1-9][0-9]{0,13})(?:\.[0-9]{1,6})?$/D']]);
        $bps=BigDecimal::of((string)$d['percent'])->multipliedBy(100)->toInt();
        DB::transaction(function () use($r,$d,$bps) {
            DB::table('platform_controls')->where('id',1)->update(['customer_fee_bps'=>$bps,'customer_fee_fixed'=>$d['fixed']]);
            Gateway::audit(null,'admin:'.$r->user()->id,'pricing.customer_fee',$bps.' bps + '.$d['fixed'].' USDT');
        });
        return back()->with('commerce_notice','Customer charges saved.');
    }

    public function currency(Request $r,?string $code=null)
    {
        $create=$code===null;
        $d=$r->validate(['code'=>[$create?'required':'sometimes','string','regex:/^[A-Z]{3}$/D'],
            'name'=>['required','string','max:60'],'enabled'=>['required','boolean'],
            'rate'=>['nullable','regex:/^(?:0|[1-9][0-9]{0,13})(?:\.[0-9]{1,10})?$/D']]);
        $code=$code ?? $d['code'];
        if ($code==='USDT') throw ValidationException::withMessages(['code'=>'USDT is the fixed settlement currency.']);
        $rate=$d['rate'] ?? null;
        if (($d['enabled'] && !$rate) || ($rate!==null && BigDecimal::of((string)$rate)->isLessThanOrEqualTo(0))) {
            throw ValidationException::withMessages(['rate'=>'Enter a positive exchange rate before enabling a currency.']);
        }
        DB::transaction(function () use($r,$d,$rate,$create,$code) {
            $row=['name'=>$d['name'],'enabled'=>(bool)$d['enabled'],'units_per_usdt'=>$rate,'updated_at'=>now()];
            if ($create) {
                try { DB::table('pricing_currencies')->insert($row+['code'=>$code,'created_at'=>now()]); }
                catch (\Illuminate\Database\UniqueConstraintViolationException $e) { throw ValidationException::withMessages(['code'=>'This currency already exists.']); }
            } else {
                DB::table('pricing_currencies')->where('code',$code)->lockForUpdate()->firstOrFail();
                DB::table('pricing_currencies')->where('code',$code)->update($row);
            }
            Gateway::audit(null,'admin:'.$r->user()->id,'pricing.currency',$code.' rate='.($rate??'unset').' enabled='.(int)$d['enabled']);
        });
        return back()->with('commerce_notice','Currency saved.');
    }

    public function statement(Request $r)
    {
        $d=$r->validate(['store_id'=>['required','integer'],'chain'=>['required','in:nile,mainnet'],'contract'=>['required','string','size:34'],
            'address'=>['required','string','size:34'],'limit'=>['required','integer','between:1,500']]);
        FeeBilling::issue((int)$d['store_id'],$d['chain'],$d['contract'],$d['address'],(int)$d['limit'],$r->user()->id);
        return redirect('/admin/revenue')->with('commerce_notice','Fee statement issued.');
    }
}
