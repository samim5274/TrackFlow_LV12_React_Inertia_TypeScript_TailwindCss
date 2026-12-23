<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The dashboard's language: the account's choice, then this browser's, then APP_LOCALE. The API stays in APP_LOCALE. */
class SetLanguage
{
    public const LANGUAGES = ['en' => 'English', 'bn' => 'বাংলা'];

    public const COOKIE = 'trackflow_language';

    public function handle(Request $request, Closure $next): Response
    {
        $chosen = $request->user()?->locale ?? $request->cookie(self::COOKIE);
        if (! is_string($chosen) || ! isset(self::LANGUAGES[$chosen])) {
            return $next($request);
        }

        $default = app()->getLocale();
        app()->setLocale($chosen);
        try {
            return $next($request);
        } finally {
            app()->setLocale($default);
        }
    }
}
