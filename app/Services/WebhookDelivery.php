<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

final class WebhookDelivery
{
    public function run(): int
    {
        $failed = 0;
        $ids = DB::table('webhook_events')->whereNull('delivered_at')->where('available_at','<=',now())
            ->orderBy('available_at')->limit(100)->pluck('id');
        foreach ($ids as $id) {
            $claimed = DB::table('webhook_events')->where('id',$id)->whereNull('delivered_at')->where('available_at','<=',now())
                ->update(['available_at' => now()->addMinutes(2), 'last_error' => null, 'attempts' => DB::raw('attempts + 1')]);
            if (!$claimed) {
                continue;
            }
            $event = DB::table('webhook_events')->find($id);
            $row = DB::table('webhook_events')->where(['id' => $id, 'attempts' => $event->attempts]);
            try {
                $this->send($event);
                $row->update(['delivered_at' => now(), 'last_error' => null]);
            } catch (Throwable $e) {
                $failed++;
                $row->update(['available_at' => now()->addSeconds(min(3600, 15 * (2 ** min(8, $event->attempts - 1)))),
                    'last_error' => 'Delivery failed. Verify endpoint, TLS and receiver logs.']);
                report($e);
            }
        }
        return $failed;
    }

    protected function send(object $event): void
    {
        $parts = parse_url($event->destination);
        $host = $parts['host'] ?? '';
        if (($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass']) ||
            ($parts['port'] ?? 443) !== 443 || !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) || !extension_loaded('curl')) {
            throw new RuntimeException('A public HTTPS callback on port 443 and PHP cURL are required.');
        }
        $ips = gethostbynamel($host) ?: [];
        $ip = $ips[0] ?? '';
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)) {
            throw new RuntimeException('The callback requires a public IPv4 address.');
        }
        $time = (string) now()->timestamp;
        $mac = hash_hmac('sha256', $time.'.'.$event->body, Crypt::decryptString($event->signing_key));
        $res = Http::withOptions(['proxy' => '', 'curl' => [CURLOPT_RESOLVE => ["$host:443:$ip"]]])
            ->withoutRedirecting()->timeout(12)->withHeaders(['X-Rillpay-Time' => $time,
                'X-Rillpay-Signature' => $mac, 'X-Rillpay-Event' => $event->id])
            ->withBody($event->body, 'application/json')->post($event->destination);
        if (!$res->successful()) {
            throw new RuntimeException('Callback returned HTTP '.$res->status());
        }
    }
}
