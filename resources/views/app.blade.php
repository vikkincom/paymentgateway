<!doctype html>
<html lang="{{ str_replace('_','-',app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#18231e">
    <link rel="icon" type="image/svg+xml" href="/brand/mark.svg">
    <meta name="robots" content="noindex,nofollow">
    <title>{{ $screen==='landing' ? 'USDT merchant payments' : (in_array($screen,['public','receipt']) ? 'Customer invoice' : ($screen === 'admin' || !empty($data['admin_login']) ? 'Administration' : ($screen === 'docs' ? 'Documentation' : 'Merchant portal'))) }} · Rillpay</title>
    @vite('resources/js/app.js')
</head>
<body>
    @if(isset($errors) && $errors->any())
    <p role="alert" class="form-error">{{ $errors->first() }}</p>
    @endif
    <div id="app"></div>
    <script id="boot" type="application/json">{!! json_encode(['screen' => $screen, 'data' => $data, 'workspace' => !in_array($screen, ['public','receipt','login','register','landing','asset-public','payment-methods'], true) && auth()->check() ? ['mode' => auth()->user()->store?->checkout_mode ?? 'preview', 'admin' => (bool) auth()->user()->is_admin, 'merchant' => auth()->user()->name, 'store' => auth()->user()->store?->name] : null], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) !!}</script>
    <noscript>Enable JavaScript to open this test invoice portal.</noscript>
</body>
</html>
