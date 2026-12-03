<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>PaymentHub | Sandbox Operations</title>
    @if (file_exists(public_path('build/manifest.json')))
        @vite(['resources/css/app.css'])
    @endif
    <link rel="stylesheet" href="{{ asset('operations.css') }}">
    @livewireStyles
</head>
<body>
    <header class="topbar"><div class="brand">Payment<span>Hub</span><small> / OPERATIONS</small></div><span class="sandbox">SYNTHETIC DATA ONLY</span></header>
    <main class="shell">@yield('content')</main>
    <footer>PaymentHub &middot; Independent engineering sandbox. No real funds or payment credentials.</footer>
    @livewireScripts(['nonce' => \Illuminate\Support\Facades\Vite::cspNonce()])
</body>
</html>
