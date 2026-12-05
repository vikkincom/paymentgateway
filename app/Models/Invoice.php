<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    protected $fillable = ['request_key', 'reference', 'public_token', 'store_name', 'receiving_address', 'description', 'amount',
        'price_currency','price_amount','price_rate','subtotal','customer_fee','customer_fee_bps','customer_fee_fixed',
        'chain', 'network', 'token_contract', 'expires_at', 'fee_bps', 'external_order'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:6', 'expires_at' => 'datetime', 'paid_at' => 'datetime'];
    }

    public function customerDetails(): array
    {
        $result = $this->only('reference', 'store_name', 'description', 'amount', 'currency', 'network', 'status');
        if ($this->price_currency !== 'USDT' || (string)$this->customer_fee !== '0.000000') {
            $result['pricing'] = $this->only('price_currency','price_amount','price_rate','subtotal','customer_fee');
        }
        if ($this->purpose === 'platform_fee') {
            $received = (string)\Illuminate\Support\Facades\DB::table('transfers')->where('invoice_id',$this->id)->sum('amount');
            $due = \Brick\Math\BigDecimal::of($this->amount)->minus($received);
            $result['purpose']='platform_fee';
            $result['remittance']=['received'=>$received,'remaining'=>$due->isNegative()?'0.000000':(string)$due];
        }
        if ($this->chain !== 'preview') {
            $result['checkout'] = [
                'chain' => $this->chain, 'address' => $this->receiving_address, 'contract' => $this->token_contract,
                'expires_at' => $this->expires_at?->toIso8601String(),
                 'paused' => $this->chain === 'mainnet' && (!config('gateway.pilot_enabled') || (int)$this->store_id !== config('gateway.pilot_store') || !Store::whereKey($this->store_id)->where('suspended',false)->exists()),
                'receipt' => $this->paid_at ? '/i/'.$this->public_token.'/receipt' : null,
            ];
        }
        return $result;
    }

    public function merchantDetails(): array
    {
        return $this->customerDetails() + [
            'id' => $this->id, 'issued_at' => $this->created_at->toIso8601String(),
            'public_path' => route('invoice.public', ['token' => $this->public_token], false),
        ];
    }
}
