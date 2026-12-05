<?php

namespace App\Http;

use App\Models\Store;
use App\Models\User;
use App\Services\Gateway;
use App\Services\WalletPool;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AdminActions
{
    public function issuance(Request $r)
    {
        $d = $r->validate(['paused' => ['required','boolean']]);
        DB::transaction(function () use ($r,$d) {
            $current = DB::table('platform_controls')->where('id',1)->lockForUpdate()->firstOrFail();
            if ((bool)$current->issuance_paused === (bool)$d['paused']) return;
            DB::table('platform_controls')->where('id',1)->update(['issuance_paused' => (bool)$d['paused']]);
            Gateway::audit(null,'admin:'.$r->user()->id,'platform.issuance',$d['paused'] ? 'New issuance paused' : 'New issuance resumed');
        });
        return redirect('/admin')->with('admin_notice',$d['paused'] ? 'New invoices paused across the platform.' : 'New invoice issuance resumed.');
    }

    public function role(Request $r, int $id)
    {
        $d = $r->validate(['is_admin' => ['required','boolean'], 'current_password' => ['required','current_password']]);
        $actor = $r->user()->id;
        if ($actor === $id) {
            throw ValidationException::withMessages(['role' => 'A second administrator must change your own role.']);
        }
        DB::transaction(function () use ($actor,$id,$d) {
            $accounts = User::whereIn('id',[$actor,$id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            abort_unless($accounts->get($actor)?->is_admin,403);
            $target = $accounts->get($id);
            abort_unless($target,404);
            if ($target->disabled_at && $d['is_admin']) {
                throw ValidationException::withMessages(['role' => 'Enable the account before granting administrator access.']);
            }
            if ((bool)$target->is_admin === (bool)$d['is_admin']) return;
            $target->forceFill(['is_admin' => (bool)$d['is_admin'],'access_version' => $target->access_version + 1])->save();
            Gateway::audit($target->store?->id, 'admin:'.$actor,'admin.role','Account '.$id.' enabled='.(int)$target->is_admin);
        },3);
        return back()->with('admin_notice','Account access updated.');
    }

    public function access(Request $r, int $id)
    {
        $d = $r->validate(['enabled' => ['required','boolean']]);
        DB::transaction(function () use ($r,$id,$d) {
            $target = User::lockForUpdate()->findOrFail($id);
            if ($target->is_admin || $target->id === $r->user()->id) {
                throw ValidationException::withMessages(['access' => 'Administrator accounts must keep sign-in access.']);
            }
            $enabled = (bool)$d['enabled'];
            if (($target->disabled_at === null) === $enabled) return;
            $target->forceFill(['disabled_at' => $enabled ? null : now(),'access_version' => $target->access_version + 1])->save();
            Gateway::audit($target->store?->id,'admin:'.$r->user()->id,'account.access','Account '.$id.' enabled='.(int)$enabled);
        });
        return back()->with('admin_notice','Account access updated.');
    }

    public function password(Request $r)
    {
        $d = $r->validate(['current_password' => ['required','current_password'], 'password' => ['required','string','min:12','max:72','confirmed']]);
        if (strlen($d['password']) > 72) {
            throw ValidationException::withMessages(['password' => 'Use a password of up to 72 bytes.']);
        }
        DB::transaction(function () use ($r,$d) {
            $r->user()->forceFill(['password' => $d['password'],'access_version' => $r->user()->access_version + 1])->save();
            Gateway::audit(null,'admin:'.$r->user()->id,'admin.password','Changed own password');
        });
        $r->session()->regenerate();
        $r->session()->put('access_version',(int)$r->user()->access_version);
        return back()->with('admin_notice','Your password was changed.');
    }

    public function mode(Request $r, int $id)
    {
        $d = $r->validate(['mode' => ['required','in:preview,nile,mainnet']]);
        WalletPool::mode($id,$d['mode'],'admin:'.$r->user()->id);
        return back()->with('admin_notice','Checkout mode updated for future invoices.');
    }

    public function address(Request $r, int $id)
    {
        $d = $r->validate(['chain' => ['required','in:nile,mainnet'], 'address' => ['required','string','max:34']]);
        WalletPool::add($id,$d['chain'],$d['address'],'admin:'.$r->user()->id);
        return back()->with('admin_notice','Receiving address added.');
    }

    public function revokeKey(Request $r, int $id)
    {
        DB::transaction(function () use ($r,$id) {
            $store = Store::lockForUpdate()->findOrFail($id);
            $store->forceFill(['api_digest' => null])->save();
            Gateway::audit($id,'admin:'.$r->user()->id,'integration.revoke','Merchant API key revoked');
        });
        return back()->with('admin_notice','Merchant API key revoked.');
    }

    public function retry(Request $r, string $id)
    {
        DB::transaction(function () use ($r,$id) {
            $event = DB::table('webhook_events')->where('id',$id)->lockForUpdate()->first();
            abort_unless($event,404);
            if ($event->delivered_at || !$event->last_error) {
                throw ValidationException::withMessages(['delivery' => 'Only a failed, pending notification can be retried.']);
            }
            DB::table('webhook_events')->where('id',$id)->update(['available_at' => now(),'last_error' => null]);
            Gateway::audit(DB::table('invoices')->where('id',$event->invoice_id)->value('store_id'),
                'admin:'.$r->user()->id,'webhook.retry',$id);
        });
        return back()->with('admin_notice','Notification queued for the next delivery run.');
    }
}
