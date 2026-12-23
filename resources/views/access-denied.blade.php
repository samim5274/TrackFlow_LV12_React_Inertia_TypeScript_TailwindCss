<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('Access not allowed') }} · TrackFlow</title>
    @vite(['resources/css/app.css'])
</head>
<body class="grid min-h-screen place-items-center bg-plane p-6 text-ink">
    <main class="card w-full max-w-md p-8">
        <p class="text-sm font-semibold text-brand">TrackFlow</p>
        <h1 class="mt-3 text-xl font-semibold">{{ __('Access not allowed') }}</h1>
        <p class="mt-2 text-sm text-muted">{{ __('This dashboard does not accept visitors from your network. If you manage it, change the access mode on the server with this command:') }} <code>php artisan trackflow:access</code></p>
        @include('language-switch')
    </main>
</body>
</html>
