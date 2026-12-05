<?php

namespace App\Services;

use App\Models\Store;
use App\Rules\TronAddress;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class WalletPool
{
    public static function add(int $storeId, string $chain, string $address, string $actor): void
    {
        DB::transaction(function () use ($storeId, $chain, $address, $actor) {
            $store = Store::lockForUpdate()->findOrFail($storeId);
            Gateway::checkMode($store, $chain);
            Validator::make(['address' => $address], ['address' => ['required', new TronAddress]])->validate();
            if ($address === config("gateway.contracts.$chain") || $address === 'T9yD14Nj9j7xAB4dbGeiX9h8unkKHxuWwb') {
                throw ValidationException::withMessages(['address' => 'Enter a fresh, merchant-controlled receiving address.']);
            }
            try {
                DB::table('deposit_addresses')->insert(['store_id' => $storeId, 'chain' => $chain, 'address' => $address]);
            } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
                throw ValidationException::withMessages(['address' => 'This address is already provisioned on this network.']);
            }
            Gateway::audit($storeId, $actor, 'wallet.added', "$chain $address");
        }, 3);
    }

    public static function mode(int $storeId, string $mode, string $actor): void
    {
        DB::transaction(function () use ($storeId, $mode, $actor) {
            $s = Store::lockForUpdate()->findOrFail($storeId);
            if ($mode !== 'preview') {
                Gateway::checkMode($s, $mode);
                if ($s->suspended || !DB::table('deposit_addresses')->where(['store_id' => $s->id, 'chain' => $mode])->whereNull('invoice_id')->exists()) {
                    throw ValidationException::withMessages(['mode' => 'An active store and an unused receiving address are required.']);
                }
            }
            $s->forceFill(['checkout_mode' => $mode])->save();
            Gateway::audit($s->id, $actor, 'checkout.mode', $mode);
        }, 3);
    }
}
