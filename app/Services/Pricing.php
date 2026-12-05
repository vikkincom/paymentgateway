<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Pricing
{
    public const MAX = '99999999999999.999999';

    public static function settings(): array
    {
        $c = DB::table('platform_controls')->where('id',1)->firstOrFail();
        return ['bps'=>(int)$c->customer_fee_bps,'fixed'=>(string)$c->customer_fee_fixed];
    }

    public static function options(): array
    {
        return ['charges'=>self::settings(),'currencies'=>DB::table('pricing_currencies')->where('enabled',true)
            ->orderBy('code')->get(['code','name','units_per_usdt'])];
    }

    public static function quote(string $amount,string $code,object $controls): array
    {
        $currency = DB::table('pricing_currencies')->where(['code'=>$code,'enabled'=>true])->sharedLock()->first();
        if (!$currency || !$currency->units_per_usdt) {
            throw ValidationException::withMessages(['price_currency'=>'Choose an enabled pricing currency.']);
        }
        $base = BigDecimal::of($amount)->dividedBy($currency->units_per_usdt,6,RoundingMode::Ceiling);
        $fee = $base->multipliedBy($controls->customer_fee_bps)->dividedBy(10000,6,RoundingMode::Down)->plus($controls->customer_fee_fixed);
        $total = $base->plus($fee);
        if ($base->isLessThanOrEqualTo(0) || $total->isGreaterThan(self::MAX)) {
            throw ValidationException::withMessages(['amount'=>'This quote exceeds the supported invoice range.']);
        }
        return ['price_currency'=>$code,'price_amount'=>$amount,'price_rate'=>(string)$currency->units_per_usdt,
            'subtotal'=>(string)$base,'customer_fee'=>(string)$fee,'amount'=>(string)$total,
            'customer_fee_bps'=>$controls->customer_fee_bps,'customer_fee_fixed'=>$controls->customer_fee_fixed];
    }
}
