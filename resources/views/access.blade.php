<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('Enter your access key') }} · TrackFlow</title>
    @vite(['resources/css/app.css'])
</head>
<body class="grid min-h-screen place-items-center bg-plane p-6 text-ink">
    <main class="card w-full max-w-md p-8">
        <p class="text-sm font-semibold text-brand">TrackFlow</p>
        <h1 class="mt-3 text-xl font-semibold">{{ __('Enter your access key') }}</h1>
        <form method="post" action="{{ route('access.store') }}" class="mt-6 space-y-4">
            @csrf
            <div>
                <label for="access_key" class="label">{{ __('Access key') }}</label>
                <input id="access_key" name="access_key" type="password" autocomplete="current-password" required autofocus class="input"
                    @error('access_key') aria-invalid="true" aria-describedby="access_key_error" @enderror>
                @error('access_key')<p id="access_key_error" class="field-error">{{ $message }}</p>@enderror
            </div>
            <button class="btn btn-primary w-full">{{ __('Open dashboard') }}</button>
        </form>
        @include('language-switch')
    </main>
</body>
</html>
