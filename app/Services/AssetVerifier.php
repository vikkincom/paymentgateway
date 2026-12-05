<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

final class AssetVerifier
{
    private const TRANSFER='0xddf252ad1be2c89b69c2b068fc378daa952ba7f163c4a11628f55a4df523b3ef';

    public function verify(object $claim): void
    {
        $i=DB::table('asset_invoices')->find($claim->invoice_id);
        if ($i->mode!=='sandbox' || !$i->wallet_id) return;
        $address=DB::table('asset_wallets')->where('id',$i->wallet_id)->value('address');
        $amount=$i->network==='signet' ? $this->bitcoin($claim->txid,$address,$i) : $this->ethereum($claim->txid,$address,$i);
        if ($amount===null) return;
        $expected=BigDecimal::of($i->total)->withPointMovedRight(PaymentAssets::CATALOG[$i->asset][2])->toBigInteger();
        $result=$amount->isEqualTo($expected)?'Matched':($amount->isZero()?'Unrelated':'Amount mismatch');
        DB::transaction(function() use($claim,$i,$result) {
            if ($result==='Matched') AssetInvoices::settle($i->id,$claim->txid);
            DB::table('asset_claims')->where('id',$claim->id)->update(['result'=>$result,'updated_at'=>now()]);
        },3);
    }

    private function bitcoin(string $txid,string $address,object $invoice): ?BigInteger
    {
        $client=Http::baseUrl('https://mempool.space/signet/api')->withoutRedirecting()->timeout(8);
        $response=$client->get('/tx/'.$txid);
        if ($response->notFound()) return null;
        $tx=$response->throw()->json();
        if (($tx['txid']??null)!==$txid || empty($tx['status']['confirmed'])) return null;
        $status=$tx['status'];
        $height=$status['block_height']??null;
        if (!is_int($height) || !isset($status['block_time'],$status['block_hash'])) return null;
        $tip=trim($client->get('/blocks/tip/height')->throw()->body());
        if (!ctype_digit($tip) || (int)$tip-$height+1<6) return null;
        if (trim($client->get('/block-height/'.$height)->throw()->body())!==$status['block_hash']) return null;
        if ($status['block_time']<strtotime($invoice->created_at.' UTC')) return BigInteger::zero();
        $total=BigInteger::zero();
        foreach ($tx['vout']??[] as $out) {
            if (($out['scriptpubkey_address']??null)===$address && is_int($out['value']) && $out['value']>=0) $total=$total->plus($out['value']);
        }
        return $total;
    }

    private function rpc(string $method,array $params): mixed
    {
        $url=config('assets.sepolia_rpc');
        if (!$url) throw new UnexpectedValueException('Missing Sepolia RPC configuration.');
        $data=Http::withoutRedirecting()->timeout(8)->post($url,['jsonrpc'=>'2.0','id'=>1,'method'=>$method,'params'=>$params])->throw()->json();
        if (!array_key_exists('result',$data??[]) || isset($data['error'])) throw new UnexpectedValueException('RPC request failed.');
        return $data['result'];
    }

    private function hex(string $value): BigInteger
    {
        if (!preg_match('/^0x[0-9a-f]{1,64}$/iD',$value)) throw new UnexpectedValueException('Invalid RPC number.');
        return BigInteger::fromBase(substr($value,2),16);
    }

    private function ethereum(string $hash,string $address,object $i): ?BigInteger
    {
        if ($this->rpc('eth_chainId',[])!=='0xaa36a7') throw new UnexpectedValueException('Unexpected Ethereum network.');
        $r=$this->rpc('eth_getTransactionReceipt',[$hash]);
        if (!$r || ($r['transactionHash']??null)!==$hash) return null;
        $height=$r['blockNumber']??'';
        $final=$this->rpc('eth_getBlockByNumber',['finalized',false]);
        if (!$final || $this->hex($final['number'])->isLessThan($this->hex($height))) return null;
        $block=$this->rpc('eth_getBlockByNumber',[$height,false]);
        if (!$block || empty($r['blockHash']) || $block['hash']!==$r['blockHash']) return null;
        if (($r['status']??null)!=='0x1' || $this->hex($block['timestamp'])->isLessThan(strtotime($i->created_at.' UTC'))) return BigInteger::zero();
        if ($i->asset==='ETH') {
            $tx=$this->rpc('eth_getTransactionByHash',[$hash]);
            if (!$tx || $tx['hash']!==$hash || $tx['blockHash']!==$r['blockHash']) return null;
            return strtolower($tx['to']??'')===$address ? $this->hex($tx['value']) : BigInteger::zero();
        }
        $total=BigInteger::zero();
        $to='0x'.str_pad(substr($address,2),64,'0',STR_PAD_LEFT);
        foreach ($r['logs']??[] as $log) {
            $topics=$log['topics']??[];
            if (count($topics)===3 && strtolower($log['address']??'')===$i->contract && empty($log['removed'])
                && strtolower($topics[0])===self::TRANSFER && strtolower($topics[2])===$to
                && preg_match('/^0x[0-9a-f]{64}$/iD',$log['data']??'')) $total=$total->plus($this->hex($log['data']));
        }
        return $total;
    }
}
