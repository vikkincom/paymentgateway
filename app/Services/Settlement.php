<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Store;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Settlement
{
    public function record(int $id, string $txid, int $index, int $block, CarbonInterface $at, string $amount): void
    {
        DB::transaction(function () use ($id, $txid, $index, $block, $at, $amount) {
            $i = Invoice::lockForUpdate()->findOrFail($id);
            $key = ['chain' => $i->chain, 'txid' => $txid, 'log_index' => $index];
            if ($i->chain === 'preview' || DB::table('transfers')->where($key)->exists()) {
                return;
            }
            $value = BigDecimal::of($amount);
            if ($i->purpose === 'platform_fee') {
                $prior = DB::table('transfers')->where('invoice_id',$id)->sum('amount');
                $complete = $value->plus((string)$prior)->isGreaterThanOrEqualTo($i->amount);
                $outcome = $i->paid_at ? 'Additional remittance' : ($complete ? 'Settled' : 'Partial remittance');
                DB::table('transfers')->insert($key + ['invoice_id'=>$id,'amount'=>$amount,'fee'=>'0','block_height'=>$block,
                    'confirmed_at'=>$at,'outcome'=>$outcome]);
                if (!$i->paid_at) $i->forceFill(['status'=>$complete?'Paid':'Partially paid','paid_at'=>$complete?$at:null])->save();
                Gateway::audit($i->store_id,'tron-monitor','fees.received',$i->reference.' '.$amount.' USDT '.$txid);
                return;
            }
            $cmp = $value->compareTo($i->amount);
            $outcome = match (true) {
                $i->paid_at !== null => 'Additional payment',
                $i->expires_at && $at->gt($i->expires_at) => 'Late payment',
                $cmp < 0 => 'Underpayment',
                $cmp > 0 => 'Overpayment',
                $i->status === 'Needs review' => 'Prior exception',
                default => 'Settled',
            };
            $fee = $outcome === 'Settled' ? BigDecimal::of($i->subtotal ?? $i->amount)->multipliedBy($i->fee_bps)->dividedBy(10000, 6, RoundingMode::Down)->plus($i->customer_fee) : '0';
            DB::table('transfers')->insert($key + ['invoice_id' => $id, 'amount' => $amount, 'fee' => (string) $fee,
                'block_height' => $block, 'confirmed_at' => $at, 'outcome' => $outcome]);
            if ($outcome === 'Settled') {
                $i->forceFill(['status' => 'Paid', 'paid_at' => $at])->save();
                $this->notify($i, $txid);
            } elseif (!$i->paid_at) {
                $i->forceFill(['status' => 'Needs review'])->save();
            }
            Gateway::audit($i->store_id, 'tron-monitor', $outcome === 'Settled' ? 'invoice.paid' : 'transfer.review', $i->reference.' '.$outcome.' '.$txid);
        }, 3);
    }

    private function notify(Invoice $i, string $txid): void
    {
        $store = Store::lockForUpdate()->findOrFail($i->store_id);
        if (!$store->webhook_url || !$store->webhook_secret) {
            return;
        }
        $event = (string) Str::uuid();
        $body = json_encode(['id' => $event, 'type' => 'invoice.paid', 'invoice' => $i->reference,
            'external_order' => $i->external_order, 'amount' => $i->subtotal ?? $i->amount, 'total_due' => $i->amount, 'customer_fee' => $i->customer_fee, 'price_amount' => $i->price_amount ?? $i->amount, 'price_currency' => $i->price_currency, 'currency' => $i->currency,
            'network' => $i->chain, 'txid' => $txid], JSON_THROW_ON_ERROR);
        DB::table('webhook_events')->insert(['id' => $event, 'invoice_id' => $i->id, 'body' => $body,
            'destination' => $store->webhook_url, 'signing_key' => $store->webhook_secret, 'available_at' => now()]);
    }
}
