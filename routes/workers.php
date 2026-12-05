<?php

use App\Models\Invoice;
use App\Models\User;
use App\Services\Gateway;
use App\Services\TronMonitor;
use App\Services\WebhookDelivery;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('wallet:add {store} {chain} {address}', function () {
    try {
        \App\Services\WalletPool::add((int)$this->argument('store'),$this->argument('chain'),$this->argument('address'),'operator');
    } catch (\Illuminate\Validation\ValidationException $e) {
        $this->error($e->getMessage());
        return 1;
    }
    $this->info('Added one unused receiving address.');
});

Artisan::command('checkout:mode {store} {mode}', function () {
    try {
        \App\Services\WalletPool::mode((int)$this->argument('store'),$this->argument('mode'),'operator');
    } catch (\Illuminate\Validation\ValidationException $e) {
        $this->error($e->getMessage());
        return 1;
    }
    $this->info('Checkout mode updated.');
});

Artisan::command('platform:create-admin {email} {--name=Platform administrator}', function () {
    $password = $this->secret('New administrator password (12 or more characters)');
    if (!$password || $password !== $this->secret('Confirm password')) {
        $this->error('Passwords must match.');
        return 1;
    }
    \App\Services\AdminAccounts::create($this->argument('email'),$this->option('name'),$password);
    $this->info('Administrator created. Open /admin/login to sign in.');
});

Artisan::command('platform:admin {email} {--revoke}', function () {
    $u = User::where('email',$this->argument('email'))->firstOrFail();
    DB::transaction(function () use ($u) {
        $u->forceFill(['is_admin' => !$this->option('revoke'), 'access_version' => $u->access_version + 1])->save();
        Gateway::audit(null,'operator','admin.role','Account '.$u->id.' enabled='.(int)$u->is_admin);
    });
    $this->info('Role updated.');
});

Artisan::command('gateway:monitor', function (TronMonitor $monitor) {
    $failures = 0;
    Invoice::whereIn('chain',['nile','mainnet'])->chunkById(50,function ($invoices) use ($monitor,&$failures) {
        foreach ($invoices as $invoice) {
            try {
                $monitor->scan($invoice);
            } catch (Throwable $e) {
                $failures++;
                report($e);
            }
        }
    });
    Gateway::workerHealth('tron-monitor',$failures);
    $this->line("Invoice scans with errors: $failures");
    return $failures ? 1 : 0;
});

Artisan::command('gateway:deliver', function (WebhookDelivery $worker) {
    $failed = $worker->run();
    Gateway::workerHealth('webhooks',$failed);
    $this->line("Failed deliveries in this run: $failed");
    return $failed ? 1 : 0;
});

Artisan::command('gateway:health', function () {
    $issues = [];
    foreach (['tron-monitor','webhooks'] as $name) {
        $row = DB::table('worker_health')->where('worker',$name)->first();
        if (!$row || !$row->last_success_at || $row->problem || strtotime($row->last_success_at.' UTC') < now('UTC')->subMinutes(10)->timestamp) {
            $issues[] = "$name is stale or reported an error";
        }
    }
    if (DB::table('webhook_events')->whereNull('delivered_at')->where('attempts','>=',3)->exists()) {
        $issues[] = 'A callback has failed at least three times';
    }
    if ($issues) {
        Log::critical('Rillpay operator alert', ['issues' => $issues]);
        \App\Services\OperatorAlerts::send(implode(PHP_EOL,$issues));
        $this->error(implode(PHP_EOL,$issues));
        return 1;
    }
    $this->info('Workers healthy.');
});


Artisan::command('gateway:alert-test', function () {
    if (!\App\Services\OperatorAlerts::send('Rillpay pilot alert channel verification.',true)) {
        $this->error('Configure RILLPAY_ALERT_EMAIL and SMTP first.');
        return 1;
    }
    $this->info('Test alert submitted. Verify receipt at the operator inbox.');
});

Schedule::command('gateway:monitor')->everyMinute()->withoutOverlapping(60);
Schedule::command('gateway:deliver')->everyMinute()->withoutOverlapping(10);
Schedule::command('gateway:health')->everyFiveMinutes();
