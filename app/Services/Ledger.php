<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class Ledger
{
    public static function rows(?int $store = null): Builder
    {
        return DB::table('transfers as t')->join('invoices as i','i.id','=','t.invoice_id')
            ->where('i.purpose','sale')->when($store !== null, fn ($q) => $q->where('i.store_id',$store));
    }

    public static function totals(?int $store = null)
    {
        return self::rows($store)->selectRaw("t.chain, COUNT(*) as transfers, SUM(t.amount) as received,
            SUM(CASE WHEN t.outcome='Settled' THEN t.amount ELSE 0 END) as settled, SUM(t.fee) as fees, SUM(CASE WHEN t.outcome='Settled' THEN t.amount-t.fee ELSE 0 END) as merchant_net")
            ->groupBy('t.chain')->orderBy('t.chain')->get();
    }

    public static function entries(Builder $q): Builder
    {
        return $q->select('t.id','t.chain','t.txid','t.log_index','t.block_height','t.confirmed_at','t.amount','t.fee','t.outcome',
            't.reviewed_at','t.review_note','i.reference','i.store_name','i.public_token')->orderByDesc('t.id');
    }
}
