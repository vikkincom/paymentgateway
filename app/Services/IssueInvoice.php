<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class IssueInvoice
{
    public function create(User $merchant, string $description, string $amount, ?string $requestKey = null, ?string $externalOrder = null, string $priceCurrency = 'USDT'): Invoice
    {
        return DB::transaction(function () use ($merchant, $description, $amount, $requestKey, $externalOrder, $priceCurrency) {
            $store = $merchant->store()->lockForUpdate()->first();
            if (!$store || $store->suspended) {
                throw ValidationException::withMessages(['store' => 'An active store is required to issue an invoice.']);
            }
            $key = $requestKey ?? (string) Str::uuid();
            $existing = $store->invoices()->where('request_key', $key)->first();
            if ($existing) {
                abort_if($existing->price_currency !== $priceCurrency || !BigDecimal::of($amount)->isEqualTo($existing->price_amount ?? $existing->amount) || $existing->description !== $description
                    || $existing->external_order !== $externalOrder, 409, 'This request has already issued a different invoice.');
                return $existing;
            }
            $controls = DB::table('platform_controls')->where('id',1)->sharedLock()->firstOrFail();
            if ($controls->issuance_paused) {
                throw ValidationException::withMessages(['platform' => 'New invoice issuance is temporarily paused by the platform administrator.']);
            }
            $quote = Pricing::quote($amount,$priceCurrency,$controls);
            $wallet = Gateway::allocate($store,$quote['amount']);
            $invoice = $store->invoices()->create($wallet + $quote + [
                'request_key' => $key, 'reference' => 'INV-'.strtoupper(Str::random(16)),
                'public_token' => bin2hex(random_bytes(32)), 'store_name' => $store->name,
                'description' => $description, 'external_order' => $externalOrder,
            ])->refresh();
            if ($invoice->chain !== 'preview') {
                DB::table('deposit_addresses')->where(['chain' => $invoice->chain, 'address' => $invoice->receiving_address])
                    ->update(['invoice_id' => $invoice->id]);
            }
            Gateway::audit($store->id, 'merchant:'.$merchant->id, 'invoice.issued', $invoice->reference);
            return $invoice;
        }, 3);
    }
}
