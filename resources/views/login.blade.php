<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('Sign in') }} · TrackFlow</title>
    @vite(['resources/css/app.css'])
</head>
<body class="grid min-h-screen place-items-center bg-plane p-6 text-ink">
    <main class="card w-full max-w-md p-8">
        <p class="text-sm font-semibold text-brand">TrackFlow</p>
        <h1 class="mt-3 text-xl font-semibold">{{ __('Sign in') }}</h1>
        <form method="post" action="{{ route('login.store') }}" class="mt-6 space-y-4">
            @csrf
            <div>
                <label for="email" class="label">{{ __('Email address') }}</label>
                <input id="email" name="email" type="email" autocomplete="username" required autofocus class="input" value="{{ old('email') }}"
                    @error('email') aria-invalid="true" aria-describedby="email_error" @enderror>
                @error('email')<p id="email_error" class="field-error" role="alert">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="password" class="label">{{ __('Password') }}</label>
                <input id="password" name="password" type="password" autocomplete="current-password" required class="input">
            </div>
            <button class="btn btn-primary w-full">{{ __('Sign in') }}</button>
        </form>
        <p class="mt-5 text-sm text-muted">{{ __('Forgot your password? Ask an owner to reset it.') }}</p>
        @include('language-switch')
    </main>
</body>
</html>
