<?php

namespace App\Services;

use App\Models\Store;
use App\Rules\TronAddress;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class Gateway
{
    public static function workerHealth(string $worker, int $failures): void
    {
        $record = ['last_run_at' => now(), 'problem' => $failures ? "$failures operation(s) failed" : null];
        if (!$failures) {
            $record['last_success_at'] = now();
        }
        DB::table('worker_health')->updateOrInsert(['worker' => $worker], $record);
    }

    public static function audit(?int $store, string $actor, string $action, string $detail): void
    {
        DB::table('audit_log')->insert(['store_id' => $store, 'actor' => $actor, 'action' => $action, 'detail' => $detail, 'created_at' => now()]);
    }

    public static function checkMode(Store $store, string $mode, ?string $amount = null): void
    {
        if (!in_array($mode, ['nile','mainnet'], true)) {
            throw ValidationException::withMessages(['network' => 'Choose Nile or mainnet.']);
        }
        if ($mode === 'mainnet' && (!config('gateway.pilot_enabled') || $store->id !== config('gateway.pilot_store'))) {
            throw ValidationException::withMessages(['network' => 'Live checkout requires approval for this store.']);
        }
        if ($mode === 'mainnet' && $amount !== null && BigDecimal::of($amount)->isGreaterThan(config('gateway.pilot_limit'))) {
            throw ValidationException::withMessages(['amount' => 'This amount exceeds the pilot invoice limit.']);
        }
        Validator::make(['contract' => config("gateway.contracts.$mode")], ['contract' => ['required', new TronAddress]])->validate();
    }

    public static function allocate(Store $store, string $amount): array
    {
        $mode = $store->checkout_mode;
        if ($mode === 'preview') {
            if (!$store->receiving_address) throw ValidationException::withMessages(['wallet'=>'Save a public TRON address in Store settings before issuing a USDT invoice.']);
            return ['receiving_address' => $store->receiving_address];
        }
        self::checkMode($store, $mode, $amount);
        $address = DB::table('deposit_addresses')->where(['store_id' => $store->id, 'chain' => $mode])
            ->whereNull('invoice_id')->orderBy('id')->lockForUpdate()->first();
        if (!$address) {
            throw ValidationException::withMessages(['wallet' => 'Add a fresh receiving address to the store wallet pool before issuing another invoice.']);
        }
        return ['receiving_address' => $address->address, 'chain' => $mode, 'token_contract' => config("gateway.contracts.$mode"),
            'network' => $mode === 'nile' ? 'TRON Nile testnet' : 'TRON mainnet', 'expires_at' => now()->addMinutes(30),
            'fee_bps' => $store->fee_bps];
    }
}
