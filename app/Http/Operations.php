<?php

namespace App\Http;

use App\Models\Invoice;
use App\Models\Store;
use App\Services\Gateway;
use App\Services\Ledger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class Operations
{
    private function storeId(Request $r): int
    {
        return (int) ($r->user()->store?->id ?? 0);
    }

    public function history(Request $r)
    {
        $id = $this->storeId($r);
        $filter = $r->validate(['txid' => ['nullable','string','max:64'], 'review' => ['nullable','in:1']]);
        $query = Ledger::rows($id);
        if (!empty($filter['txid'])) {
            $query->where('t.txid',$filter['txid']);
        }
        if (isset($filter['review'])) {
            $query->where('t.outcome','!=','Settled')->whereNull('t.reviewed_at');
        }
        $page = Ledger::entries($query)->paginate(30)->withQueryString();
        return view('app',['screen' => 'operations','data' => ['totals' => Ledger::totals($id),
            'records' => $page->items(), 'next' => $page->nextPageUrl(), 'prev' => $page->previousPageUrl(), 'filter' => $filter]]);
    }

    public function export(Request $r)
    {
        $rows = Ledger::entries(Ledger::rows($this->storeId($r)));
        return response()->streamDownload(function () use ($rows) {
            $fh = fopen('php://output','w');
            fputcsv($fh, ['network','invoice','txid','log_index','block','confirmed_utc','received_usdt','fee_usdt','outcome','merchant_net_usdt'], ',', '"', '');
            foreach ($rows->cursor() as $row) {
                fputcsv($fh, [$row->chain,$row->reference,$row->txid,$row->log_index,$row->block_height,$row->confirmed_at,
                    $row->amount,$row->fee,$row->outcome,$row->outcome==='Settled'?(string)\Brick\Math\BigDecimal::of($row->amount)->minus($row->fee):'0.000000'], ',', '"', '');
            }
            fclose($fh);
        }, 'rillpay-transactions.csv', ['Content-Type' => 'text/csv']);
    }

    public function review(Request $r, int $id)
    {
        $data = $r->validate(['note' => ['required','string','max:500']]);
        DB::transaction(function () use ($r,$id,$data) {
            $admin = $r->routeIs('admin.review');
            $row = Ledger::rows($admin ? null : $this->storeId($r))->where('t.id',$id)->where('t.outcome','!=','Settled')
                ->select('t.id','t.reviewed_at','i.store_id')->lockForUpdate()->first();
            abort_unless($row,404);
            abort_if($row->reviewed_at,409,'This exception has already been reviewed.');
            DB::table('transfers')->where('id',$id)->update(['review_note' => $data['note'], 'reviewed_at' => now()]);
            Gateway::audit($row->store_id,($admin ? 'admin:' : 'merchant:').$r->user()->id,'review.closed','Transfer '.$id);
        });
        return back()->with('admin_notice','Review recorded.');
    }

    public function receipt(string $token)
    {
        $i = Invoice::where('public_token',$token)->whereNotNull('paid_at')->firstOrFail();
        $row = DB::table('transfers')->where(['invoice_id' => $i->id, 'outcome' => 'Settled'])->firstOrFail();
        $payments = $i->purpose === 'platform_fee' ? DB::table('transfers')->where('invoice_id',$i->id)
            ->orderBy('id')->paginate(25,['txid','log_index','confirmed_at','amount']) : null;
        return view('app',['screen' => 'receipt','data' => ['invoice' => $i->customerDetails(),
            'payments' => $payments?->items(), 'next' => $payments?->nextPageUrl(), 'prev' => $payments?->previousPageUrl(), 'txid' => $row->txid,
            'block' => $row->block_height, 'confirmed_at' => $row->confirmed_at, 'log_index' => $row->log_index]]);
    }

    public function integrations(Request $r)
    {
        $s = $r->user()->store;
        return view('app',['screen' => 'integrations','data' => ['store' => $s?->only('id','checkout_mode','webhook_url'),
            'has_key' => (bool) $s?->api_digest, 'credentials' => session('new_credentials'),
            'available' => DB::table('deposit_addresses')->where('store_id',$s?->id ?? 0)->whereNull('invoice_id')->selectRaw('chain, COUNT(*) as available')->groupBy('chain')->get(),
            'deliveries' => DB::table('webhook_events as w')->join('invoices as i','i.id','=','w.invoice_id')->where('i.store_id',$s?->id ?? 0)
                ->orderByDesc('i.id')->limit(20)->get(['i.reference','w.attempts','w.last_error','w.delivered_at'])]]);
    }

    public function credentials(Request $r)
    {
        $data = $r->validate(['action' => ['required','in:key,revoke,webhook'], 'webhook_url' => ['required_if:action,webhook','nullable','url:https','max:512']]);
        $result = DB::transaction(function () use ($r,$data) {
            $s = $r->user()->store()->lockForUpdate()->firstOrFail();
            abort_if($s->suspended,403);
            $secret = null;
            if ($data['action'] === 'webhook') {
                $url = parse_url($data['webhook_url']);
                abort_if(isset($url['user']) || isset($url['pass']) || isset($url['fragment']) || ($url['port'] ?? 443) !== 443,422,'Use an HTTPS endpoint on port 443.');
                $secret = bin2hex(random_bytes(32));
                $s->webhook_url = $data['webhook_url'];
                $s->webhook_secret = Crypt::encryptString($secret);
                // A callback rotation also moves all undelivered events to the current endpoint and key.
                DB::table('webhook_events')->whereNull('delivered_at')->whereIn('invoice_id',$s->invoices()->select('id'))
                    ->update(['destination' => $s->webhook_url, 'signing_key' => $s->webhook_secret]);
            } elseif ($data['action'] === 'key') {
                $secret = 'rp_'.bin2hex(random_bytes(32));
                $s->api_digest = hash('sha256',$secret);
            } else {
                $s->api_digest = null;
            }
            $s->save();
            Gateway::audit($s->id,'merchant:'.$r->user()->id,'integration.'.$data['action'],'Credentials updated');
            return $secret;
        });
        return redirect('/integrations')->with('new_credentials',$result);
    }
}
