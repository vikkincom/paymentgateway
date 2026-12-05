<?php

require __DIR__.'/asset-worker.php';

use App\Models\User;
use App\Services\IssueInvoice;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/workers.php';

Artisan::command('demo:invoice', function (IssueInvoice $issuer) {
    if (!app()->environment('local')) {
        $this->error('Demo accounts are available in the local environment only.');
        return 1;
    }
    $password = Str::random(26);
    $secondPassword = Str::random(26);
    $suffix = Str::lower(Str::random(12));
    [$one, $two, $invoice] = DB::transaction(function () use ($issuer, $password, $secondPassword, $suffix) {
        $one = User::create(['name' => 'Northline Studio', 'email' => "studio-$suffix@example.test", 'password' => $password]);
        $two = User::create(['name' => 'Second Merchant', 'email' => "second-$suffix@example.test", 'password' => $secondPassword]);
        $one->store()->create(['name' => 'Northline Studio', 'receiving_address' => 'T9yD14Nj9j7xAB4dbGeiX9h8unkKHxuWwb']);
        $invoice = $issuer->create($one, 'Design consultation', '10.000000');
        return [$one, $two, $invoice];
    });
    $this->line('Merchant: '.$one->email);
    $this->line('Local demo password: '.$password);
    $this->line('Second merchant: '.$two->email);
    $this->line('Second merchant password: '.$secondPassword);
    $this->line('Customer invoice: '.route('invoice.public', $invoice->public_token));
})->purpose('Create an isolated local demonstration with a 10 USDT invoice');
