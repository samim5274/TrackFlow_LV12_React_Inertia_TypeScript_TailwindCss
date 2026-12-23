<form method="post" action="{{ route('locale') }}" class="mt-6 flex gap-4 border-t pt-4 text-sm">
    @csrf
    @foreach (App\Http\Middleware\SetLanguage::LANGUAGES as $code => $name)
        <button name="locale" value="{{ $code }}" lang="{{ $code }}" @if (app()->getLocale() === $code) aria-current="true" @endif class="{{ app()->getLocale() === $code ? 'font-medium' : 'text-brand hover:underline' }}">{{ $name }}</button>
    @endforeach
</form>
