<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('Enter your code') }} · TrackFlow</title>
    @vite(['resources/css/app.css'])
</head>
<body class="grid min-h-screen place-items-center bg-plane p-6 text-ink">
    <main class="card w-full max-w-md p-8">
        <p class="text-sm font-semibold text-brand">TrackFlow</p>
        <h1 class="mt-3 text-xl font-semibold">{{ __('Enter your code') }}</h1>
        <p class="mt-2 text-sm text-muted">{{ __('Use the 6 digits from your authenticator app, or a recovery code.') }}</p>
        <form method="post" action="{{ route('login.verify') }}" class="mt-6 space-y-4">
            @csrf
            <div>
                <label for="code" class="label">{{ __('Code') }}</label>
                <input id="code" name="code" type="text" autocomplete="one-time-code" autocapitalize="none" spellcheck="false" required autofocus class="input font-mono"
                    @error('code') aria-invalid="true" aria-describedby="code_error" @enderror>
                @error('code')<p id="code_error" class="field-error" role="alert">{{ $message }}</p>@enderror
            </div>
            <button class="btn btn-primary w-full">{{ __('Continue') }}</button>
        </form>
        <p class="mt-5 text-sm"><a class="text-brand hover:underline" href="{{ route('login') }}">{{ __('Start again') }}</a></p>
        @include('language-switch')
    </main>
</body>
</html>
