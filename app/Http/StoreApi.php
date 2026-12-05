<?php

namespace App\Http;

use App\Models\Store;
use App\Models\User;
use App\Services\IssueInvoice;
use Closure;
use Illuminate\Http\Request;

final class StoreApi
{
    public function handle(Request $r, Closure $next)
    {
        $token = $r->bearerToken();
        abort_unless(is_string($token) && preg_match('/^rp_[a-f0-9]{64}$/D', $token), 401);
        $store = Store::where('api_digest', hash('sha256', $token))->where('suspended', false)
            ->whereIn('user_id',User::whereNull('disabled_at')->select('id'))->first();
        abort_unless($store, 401);
        $r->attributes->set('api_store', $store);
        return $next($r);
    }

    public function create(Request $r, IssueInvoice $issuer)
    {
        $store = $r->attributes->get('api_store');
        $r->merge(['request_key' => $r->header('Idempotency-Key')]);
        $data = $r->validate(MerchantController::invoiceRules() + ['external_order' => ['nullable','string','max:100']]);
        $invoice = $issuer->create(User::findOrFail($store->user_id), $data['description'], $data['amount'], $data['request_key'], $data['external_order'] ?? null,$data['price_currency'] ?? 'USDT');
        return response()->json($this->resource($invoice), 201);
    }

    public function show(Request $r, string $reference)
    {
        return response()->json($this->resource($r->attributes->get('api_store')->invoices()->where('reference',$reference)->firstOrFail()));
    }

    private function resource($invoice): array
    {
        return ['reference' => $invoice->reference, 'amount' => $invoice->subtotal ?? $invoice->amount, 'total_due' => $invoice->amount, 'customer_fee' => $invoice->customer_fee, 'price_amount' => $invoice->price_amount ?? $invoice->amount, 'price_currency' => $invoice->price_currency, 'currency' => $invoice->currency,
            'status' => $invoice->status, 'network' => $invoice->chain, 'external_order' => $invoice->external_order,
            'payment_url' => rtrim(config('app.url'),'/').'/i/'.$invoice->public_token];
    }
}
