<?php

namespace App\Services;

use App\Models\Invoice;
use Brick\Math\BigInteger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class TronMonitor
{
    private const TRANSFER = 'ddf252ad1be2c89b69c2b068fc378daa952ba7f163c4a11628f55a4df523b3ef';

    public static function addressHex(string $address): string
    {
        $n = BigInteger::zero();
        foreach (str_split($address) as $char) {
            $digit = strpos('123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz', $char);
            if ($digit === false) {
                throw new RuntimeException('Invalid TRON address.');
            }
            $n = $n->multipliedBy(58)->plus($digit);
        }
        return substr(str_pad($n->toBase(16), 50, '0', STR_PAD_LEFT), 2, 40);
    }

    public function scan(Invoice $invoice): void
    {
        $base = config('gateway.endpoints.'.$invoice->chain);
        if (!$base) {
            throw new RuntimeException('Unknown TRON network.');
        }
        $client = Http::baseUrl($base)->asJson()->acceptJson()->withoutRedirecting()->timeout(15);
        if ($key = config('gateway.trongrid_key')) {
            $client = $client->withHeaders(['TRON-PRO-API-KEY' => $key]);
        }
        $query = ['contract_address' => $invoice->token_contract, 'only_confirmed' => 'true', 'only_to' => 'true',
            'min_timestamp' => $invoice->created_at->timestamp * 1000, 'limit' => 200, 'order_by' => 'block_timestamp,asc'];
        $tokens = [];
        do {
            $page = $client->get('/v1/accounts/'.$invoice->receiving_address.'/transactions/trc20', $query)->throw()->json();
            if (($page['success'] ?? false) !== true || !is_array($page['data'] ?? null)) {
                throw new RuntimeException('Invalid transfer history response.');
            }
            foreach (array_unique(array_column($page['data'], 'transaction_id')) as $txid) {
                if (!is_string($txid) || !preg_match('/^[0-9a-f]{64}$/D', $txid)) {
                    throw new RuntimeException('Invalid transaction ID from provider.');
                }
                $receipt = $client->post('/walletsolidity/gettransactioninfobyid', ['value' => $txid])->throw()->json();
                if (($receipt['id'] ?? null) !== $txid || !isset($receipt['blockNumber'], $receipt['blockTimeStamp'])) {
                    throw new RuntimeException('Solidified receipt is unavailable. Retry this scan.');
                }
                if (($receipt['receipt']['result'] ?? null) !== 'SUCCESS' || ($receipt['result'] ?? null) === 'FAILED') {
                    continue;
                }
                $this->recordLogs($invoice, $txid, $receipt);
            }
            $next = $page['meta']['fingerprint'] ?? null;
            if ($next && isset($tokens[$next])) {
                throw new RuntimeException('The chain provider repeated its pagination cursor.');
            }
            if ($next) {
                $tokens[$next] = true;
                $query['fingerprint'] = $next;
            }
        } while ($next);
    }

    private function recordLogs(Invoice $invoice, string $txid, array $receipt): void
    {
        $destination = str_pad(self::addressHex($invoice->receiving_address), 64, '0', STR_PAD_LEFT);
        $contract = self::addressHex($invoice->token_contract);
        $at = CarbonImmutable::createFromTimestampMsUTC($receipt['blockTimeStamp']);
        if ($at->lt($invoice->created_at)) {
            return;
        }
        foreach ($receipt['log'] ?? [] as $index => $log) {
            $emitter = strtolower($log['address'] ?? '');
            $topics = $log['topics'] ?? [];
            if (!in_array($emitter, [$contract, '41'.$contract], true) || count($topics) !== 3 ||
                strtolower($topics[0]) !== self::TRANSFER || strtolower($topics[2]) !== $destination ||
                !preg_match('/^[a-f0-9]{64}$/iD', $log['data'] ?? '')) {
                continue;
            }
            $raw = BigInteger::fromBase($log['data'], 16);
            if ($raw->isZero()) {
                continue;
            }
            $amount = (string) $raw->toBigDecimal()->withPointMovedLeft(6);
            app(Settlement::class)->record($invoice->id, $txid, $index, (int) $receipt['blockNumber'], $at, $amount);
        }
    }
}
