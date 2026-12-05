<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PaymentAssets
{
    public const USDC_CONTRACT = '0x1c7d4b196cb0c7b01d743fbc6116a902379c7238';
    public const CATALOG = [
        'BTC'=>['Bitcoin','signet',8], 'ETH'=>['Ether','sepolia',18], 'USDC'=>['USD Coin','sepolia',6],
        'USD'=>['US dollar','stripe-test',2], 'BRL'=>['Brazilian real','stripe-test',2],
        'EUR'=>['Euro','stripe-test',2], 'INR'=>['Indian rupee','stripe-test',2],
    ];

    public static function catalog(bool $all=false): array
    {
        return DB::table('asset_methods')->when(!$all,fn($q)=>$q->where('enabled',true))->get()
            ->map(function($row) {
                [$name,$network,$precision]=self::CATALOG[$row->code];
                return ['code'=>$row->code,'name'=>$name,'network'=>$network,'precision'=>$precision,
                    'enabled'=>(bool)$row->enabled,'fixed_fee'=>self::display($row->fixed_fee)];
            })->sortBy(fn($a)=>array_search($a['code'],array_keys(self::CATALOG),true))->values()->all();
    }

    public static function display(string $amount): string
    {
        return (string) BigDecimal::of($amount)->strippedOfTrailingZeros();
    }

    public static function amount(string $value,string $asset,bool $allowZero=false): BigDecimal
    {
        $precision=self::CATALOG[$asset][2];
        if (!preg_match('/^(?:0|[1-9]\d{0,17})(?:\.\d{1,'.$precision.'})?$/D',$value)
            || (!$allowZero && BigDecimal::of($value)->isZero())) {
            throw ValidationException::withMessages(['amount'=>"Enter a valid $asset amount with up to $precision decimal places."]);
        }
        return BigDecimal::of($value);
    }

    public static function walletAddress(string $network,string $address): string
    {
        if ($network==='sepolia' && preg_match('/^0x[0-9a-fA-F]{40}$/D',$address)
            && !in_array(strtolower($address),['0x'.str_repeat('0',40),self::USDC_CONTRACT],true)) return strtolower($address);
        if ($network==='signet' && self::validWitnessAddress($address)) return $address;
        throw ValidationException::withMessages(['address'=>'Enter a valid fresh receiving address for the selected test network.']);
    }

    private static function validWitnessAddress(string $address): bool
    {
        if (!preg_match('/^tb1[02-9ac-hj-np-z]{11,87}$/D',$address)) return false;
        $alphabet='qpzry9x8gf2tvdw0s3jn54khce6mua7l';
        $data=array_map(fn($c)=>strpos($alphabet,$c),str_split(substr($address,3)));
        if (in_array(false,$data,true)) return false;
        $check=1;
        foreach (array_merge([3,3,0,20,2],$data) as $part) {
            $top=$check>>25;
            $check=(($check&0x1ffffff)<<5)^$part;
            foreach ([0x3b6a57b2,0x26508e6d,0x1ea119fa,0x3d4233dd,0x2a1462b3] as $i=>$generator) {
                if (($top>>$i)&1) $check^=$generator;
            }
        }
        $groups=array_slice($data,1,-6);
        $bits=count($groups)*5;
        $padding=$bits%8;
        if ($padding>=5 || (end($groups)&((1<<$padding)-1))!==0) return false;
        $bytes=intdiv($bits,8);
        return ($data[0]===0 && $check===1 && in_array($bytes,[20,32],true))
            || ($data[0]===1 && $check===0x2bc830a3 && $bytes===32);
    }
}
