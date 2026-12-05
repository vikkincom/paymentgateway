<?php

namespace App\Http;

use App\Models\Store;
use App\Services\Gateway;
use App\Services\Ledger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class Platform
{
    public function show(Request $r)
    {
        $workers = DB::table('worker_health')->get()->keyBy('worker');
        $checks = [];
        foreach (['tron-monitor','webhooks'] as $name) {
            $w = $workers->get($name);
            $checks[] = ['name' => $name, 'last_run' => $w?->last_run_at, 'problem' => $w?->problem,
                'healthy' => $w && !$w->problem && $w->last_success_at &&
                    strtotime($w->last_success_at.' UTC') >= now('UTC')->subMinutes(10)->timestamp];
        }
        $stores = DB::table('stores')->latest('id')->limit(6)->get(['id','name','checkout_mode','suspended']);
        return $this->page('overview', ['asset_activity'=>\App\Services\AssetInvoices::activity(null), 'stores' => $stores, 'totals' => Ledger::totals(),
            'counts' => ['stores' => DB::table('stores')->count(), 'invoices' => DB::table('invoices')->where('purpose','sale')->count(),
                'review' => Ledger::rows()->where('t.outcome','!=','Settled')->whereNull('t.reviewed_at')->count(),
                'deliveries' => DB::table('webhook_events')->whereNull('delivered_at')->whereNotNull('last_error')->count()],
            'issuance_paused' => (bool)DB::table('platform_controls')->where('id',1)->value('issuance_paused'),
            'workers' => $checks, 'audit' => DB::table('audit_log')->latest('id')->limit(5)->get()]);
    }

    public function register(Request $r, string $section)
    {
        $v = $r->validate(['q' => ['nullable','string','max:140'], 'filter' => ['nullable','in:open,failed,admin']]);
        $q = trim($v['q'] ?? '');
        $filter = $v['filter'] ?? '';
        switch ($section) {
            case 'accounts':
                $query = DB::table('users as u')->leftJoin('stores as s','s.user_id','=','u.id')
                    ->select('u.id','u.name','u.email','u.is_admin','u.disabled_at','s.name as store','s.id as store_id')
                    ->when($filter === 'admin',fn($b) => $b->where('u.is_admin',true))->orderByDesc('u.is_admin')->orderBy('u.id');
                $fields = ['u.name','u.email','s.name'];
                break;
            case 'stores':
                $query = DB::table('stores as s')->join('users as u','s.user_id','=','u.id')
                    ->select('s.id','s.name','s.suspended','s.checkout_mode','s.fee_bps','u.email')->orderByDesc('s.id');
                $fields = ['s.name','u.email','s.id'];
                break;
            case 'invoices':
                $query = DB::table('invoices as i')->where('i.purpose','sale')->select('i.id','i.store_id','i.store_name','i.reference','i.description',
                    'i.status','i.amount','i.chain','i.public_token','i.created_at')->orderByDesc('i.id');
                $fields = ['i.store_name','i.reference','i.description','i.status'];
                break;
            case 'payments':
                $query = Ledger::entries(Ledger::rows())->when($filter === 'open',fn($b) =>
                    $b->where('t.outcome','!=','Settled')->whereNull('t.reviewed_at'));
                $fields = ['t.txid','i.reference','i.store_name','t.outcome'];
                break;
            case 'deliveries':
                $query = DB::table('webhook_events as w')->join('invoices as i','i.id','=','w.invoice_id')
                    ->select('w.id','i.reference','i.store_name','w.attempts','w.delivered_at','w.available_at','w.last_error')
                    ->when($filter === 'failed',fn($b) => $b->whereNull('w.delivered_at')->whereNotNull('w.last_error'))->orderByDesc('i.id');
                $fields = ['w.id','i.reference','i.store_name'];
                break;
            case 'audit':
                $query = DB::table('audit_log as a')->leftJoin('stores as s','s.id','=','a.store_id')
                    ->select('a.id','a.actor','a.action','a.detail','a.created_at','s.name as store')->orderByDesc('a.id');
                $fields = ['a.actor','a.action','a.detail','s.name'];
                break;
            default:
                abort(404);
        }
        if ($q !== '') {
            $query->where(function ($group) use ($fields,$q) {
                foreach ($fields as $field) {
                    $group->orWhereRaw("LOCATE(?, $field) > 0",[$q]);
                }
            });
        }
        $rows = $query->paginate(20)->withQueryString();
        return $this->page($section, ['rows' => $rows->items(),'total' => $rows->total(),'page' => $rows->currentPage(),
            'last_page' => $rows->lastPage(),'next' => $rows->nextPageUrl(),'prev' => $rows->previousPageUrl(),
            'q' => $q, 'filter' => $filter, 'self' => $r->user()->id]);
    }

    public function store(int $id)
    {
        $s = Store::findOrFail($id);
        $pool = DB::table('deposit_addresses')->where('store_id',$id)->whereNull('invoice_id')->selectRaw('chain, COUNT(*) AS total')->groupBy('chain')->pluck('total','chain');
        return $this->page('store',['store' => $s->only('id','name','fee_bps','suspended','checkout_mode','receiving_address'),
            'has_key' => (bool)$s->api_digest,'pool' => $pool,
            'pilot' => config('gateway.pilot_enabled') && $id === config('gateway.pilot_store'),
            'nile' => (bool)config('gateway.contracts.nile'),
            'owner' => DB::table('users')->where('id',$s->user_id)->value('email')]);
    }

    public function update(Request $r, int $id)
    {
        $d = $r->validate(['fee_bps' => ['required','integer','between:0,10000'], 'suspended' => ['required','boolean']]);
        DB::transaction(function () use ($r,$id,$d) {
            $s = Store::lockForUpdate()->findOrFail($id);
            $before = "$s->fee_bps bps, suspended=".(int)$s->suspended;
            $s->forceFill($d)->save();
            Gateway::audit($id,'admin:'.$r->user()->id,'store.updated',"$before to $s->fee_bps bps, suspended=".(int)$s->suspended);
        });
        return redirect($r->input('return_to') === 'store' ? "/admin/stores/$id" : '/admin')->with('admin_notice','Store settings saved.');
    }

    private function page(string $section, array $data)
    {
        return view('app',['screen' => 'admin','data' => ['section' => $section,'notice' => session('admin_notice')] + $data]);
    }
}
