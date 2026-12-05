<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use UnexpectedValueException;

final class FiatCheckout
{
    private function client(object $i)
    {
        if ($i->mode!=='sandbox' || $i->network!=='stripe-test' || !AssetInvoices::stripeReady($i->store_id)) {
            throw ValidationException::withMessages(['checkout'=>'Card test checkout is unavailable for this store.']);
        }
        return Http::baseUrl('https://api.stripe.com/v1')->withToken(config('assets.stripe_key'))
            ->asForm()->withoutRedirecting()->timeout(12);
    }

    private function minor(object $i): int
    {
        return BigDecimal::of($i->total)->withPointMovedRight(2)->toInt();
    }

    private function matches(mixed $s,object $i): bool
    {
        return is_array($s) && ($s['livemode']??null)===false && ($s['mode']??null)==='payment'
            && ($s['client_reference_id']??null)===$i->reference && ($s['currency']??null)===strtolower($i->asset)
            && ($s['amount_total']??null)===$this->minor($i);
    }

    public function start(object $i): string
    {
        $client=$this->client($i);
        if ($i->provider_session) {
            $this->refresh($i);
            $i=DB::table('asset_invoices')->find($i->id);
        }
        $origin=rtrim(config('app.url'),'/').'/pay/'.$i->public_token;
        if ($i->status==='Paid') return $origin;
        if ($i->checkout_url) return $i->checkout_url;
        $s=$client->withHeaders(['Idempotency-Key'=>'rillpay-'.$i->public_token.'-'.$i->stripe_attempt])
            ->post('/checkout/sessions',['mode'=>'payment','payment_method_types'=>['card'],'client_reference_id'=>$i->reference,
                'success_url'=>$origin,'cancel_url'=>$origin,'line_items'=>[['quantity'=>1,'price_data'=>['currency'=>strtolower($i->asset),
                    'unit_amount'=>$this->minor($i),'product_data'=>['name'=>$i->reference.' · '.$i->store_name]]]]])->throw()->json();
        if (!$this->matches($s,$i) || !preg_match('/^cs_test_[A-Za-z0-9]+$/D',$s['id']??'')
            || !str_starts_with($s['url']??'','https://checkout.stripe.com/')) throw new UnexpectedValueException('Invalid test checkout response.');
        DB::table('asset_invoices')->where('id',$i->id)->where('stripe_attempt',$i->stripe_attempt)->whereNull('provider_session')
            ->update(['provider_session'=>$s['id'],'checkout_url'=>$s['url'],'updated_at'=>now()]);
        return DB::table('asset_invoices')->where('id',$i->id)->value('checkout_url') ?? $origin;
    }

    public function refresh(object $i): void
    {
        if ($i->status==='Paid' || !$i->provider_session) return;
        $s=$this->client($i)->get('/checkout/sessions/'.$i->provider_session)->throw()->json();
        if (($s['id']??null)!==$i->provider_session || !$this->matches($s,$i)) throw new UnexpectedValueException('Session does not match this invoice.');
        if (($s['status']??null)==='complete' && ($s['payment_status']??null)==='paid') {
            AssetInvoices::settle($i->id,$s['id']);
        } elseif (($s['status']??null)==='expired' && ($s['payment_status']??null)==='unpaid') {
            DB::table('asset_invoices')->where(['id'=>$i->id,'provider_session'=>$i->provider_session,'status'=>'Awaiting payment'])
                ->update(['stripe_attempt'=>DB::raw('stripe_attempt+1'),'provider_session'=>null,'checkout_url'=>null,'updated_at'=>now()]);
        }
    }
}
