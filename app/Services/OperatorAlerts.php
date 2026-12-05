<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

final class OperatorAlerts
{
    public static function send(string $message, bool $test = false): bool
    {
        $target = config('gateway.alert_email');
        if (!$target) return false;
        $key = 'gateway-health-alert:'.hash('sha256',$message);
        if (!$test && !Cache::add($key,true,now()->addMinutes(30))) return true;
        try {
            Mail::mailer('smtp')->raw($message, fn ($mail) => $mail->to($target)->subject($test ? 'Rillpay alert delivery test' : 'Rillpay worker alert'));
        } catch (\Throwable $e) {
            Cache::forget($key);
            throw $e;
        }
        return true;
    }
}
