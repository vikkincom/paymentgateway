<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Store;
use App\Rules\TronAddress;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class FeeBilling
{
    public static function balances(?int $storeId = null)
    {
        $sales=Ledger::rows($storeId)
            ->where('t.outcome','Settled')->where('t.fee','>',0)
            ->selectRaw("i.store_id, s.name AS store_name, t.chain, i.token_contract, COUNT(*) AS sales,
                SUM(t.fee) AS earned, SUM(IF(t.fee_bill_id IS NULL,t.fee,0)) AS unbilled,
                0 AS outstanding, 0 AS collected, 0 AS excess")
            ->join('stores as s','s.id','=','i.store_id')->groupBy('i.store_id','s.name','t.chain','i.token_contract');
        $receipts=DB::table('transfers')->selectRaw('invoice_id, SUM(amount) AS received')->groupBy('invoice_id');
        $bills=DB::table('invoices as b')->join('stores as s','s.id','=','b.store_id')
            ->leftJoinSub($receipts,'r','r.invoice_id','=','b.id')->where('b.purpose','platform_fee')
            ->when($storeId!==null,fn($q)=>$q->where('b.store_id',$storeId))
            ->selectRaw('b.store_id, s.name, b.chain, b.token_contract, 0, 0, 0,
                SUM(GREATEST(b.amount-COALESCE(r.received,0),0)),SUM(LEAST(b.amount,COALESCE(r.received,0))),
                SUM(GREATEST(COALESCE(r.received,0)-b.amount,0))')->groupBy('b.store_id','s.name','b.chain','b.token_contract');
        return DB::query()->fromSub($sales->unionAll($bills),'statements')
            ->selectRaw('store_id,store_name,chain,token_contract,SUM(sales) AS sales,SUM(earned) AS earned,
                SUM(unbilled) AS unbilled,SUM(outstanding) AS outstanding,SUM(collected) AS collected,SUM(excess) AS excess')
            ->groupBy('store_id','store_name','chain','token_contract')->orderBy('store_name')->orderBy('chain')->get();
    }

    public static function lines(int $billId)
    {
        return Ledger::rows()->where('t.fee_bill_id',$billId)->orderBy('t.id')
            ->selectRaw('i.reference,t.confirmed_at,t.fee AS total,i.customer_fee,t.fee-i.customer_fee AS processing_fee')->get();
    }

    public static function bills(?int $storeId = null)
    {
        return Invoice::where('purpose','platform_fee')->when($storeId!==null,fn($q)=>$q->where('store_id',$storeId))
            ->latest('id')->paginate(20,['id','reference','public_token','amount','chain','status','store_id','created_at'])->withQueryString();
    }

    public static function issue(int $storeId,string $chain,string $contract,string $address,int $limit,int $actor): Invoice
    {
        Validator::make(['address'=>$address],['address'=>['required',new TronAddress]])->validate();
        if ($address===$contract || $address==='T9yD14Nj9j7xAB4dbGeiX9h8unkKHxuWwb') {
            throw ValidationException::withMessages(['address'=>'Use a fresh platform-owned receiving address.']);
        }
        return DB::transaction(function () use ($storeId,$chain,$contract,$address,$limit,$actor) {
            $store=Store::lockForUpdate()->findOrFail($storeId);
            if(DB::table('platform_controls')->where('id',1)->sharedLock()->firstOrFail()->issuance_paused) {
                throw ValidationException::withMessages(['fees'=>'New invoices are paused.']);
            }
            $lines=Ledger::rows($storeId)->where(['t.chain'=>$chain,'i.token_contract'=>$contract,'t.outcome'=>'Settled'])
                ->where('t.fee','>',0)->whereNull('t.fee_bill_id')->orderBy('t.id')->limit($limit)->lockForUpdate()->get(['t.id','t.fee']);
            if ($lines->isEmpty()) throw ValidationException::withMessages(['fees'=>'No unbilled fees are available for this selection.']);
            $amount=BigDecimal::zero();
            foreach ($lines as $line) $amount=$amount->plus($line->fee);
            if ($amount->isGreaterThan(Pricing::MAX)) throw ValidationException::withMessages(['amount'=>'Select fewer sales per statement.']);
            Gateway::checkMode($store,$chain,(string)$amount);
            if ($chain==='mainnet' && $contract!==config('gateway.contracts.mainnet')) abort(422);
            $i=new Invoice();
            $i->forceFill(['store_id'=>$storeId,'purpose'=>'platform_fee','store_name'=>'Rillpay','description'=>'Platform fees · '.$store->name,
                'reference'=>'FEE-'.strtoupper(Str::random(16)),'public_token'=>bin2hex(random_bytes(32)),'request_key'=>(string)Str::uuid(),
                'receiving_address'=>$address,'chain'=>$chain,'network'=>$chain==='nile'?'TRON Nile testnet':'TRON mainnet',
                'token_contract'=>$contract,'amount'=>(string)$amount,'subtotal'=>(string)$amount,'price_amount'=>(string)$amount,
                'expires_at'=>null,'fee_bps'=>0])->save();
            try {
                // Every address is reserved for exactly one invoice on a network, including fee statements.
                DB::table('deposit_addresses')->insert(['store_id'=>$storeId,'chain'=>$chain,'address'=>$address,'invoice_id'=>$i->id]);
            } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
                throw ValidationException::withMessages(['address'=>'This receiving address has already been reserved.']);
            }
            DB::table('transfers')->whereIn('id',$lines->pluck('id'))->update(['fee_bill_id'=>$i->id]);
            Gateway::audit($storeId,'admin:'.$actor,'fees.billed',$i->reference.' '.$amount.' USDT '.$chain);
            return $i;
        },3);
    }
}
