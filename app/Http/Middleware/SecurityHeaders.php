<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();
        $response = $next($request);
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Content-Security-Policy', $this->policy($nonce, $response));
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }

    private function policy(string $nonce, Response $response): string
    {
        $base = "frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'";
        if (config('app.debug') && $response->getStatusCode() >= 500) {
            return $base; // Laravel's own debug page needs inline scripts. It never appears in production.
        }

        // `npm run dev` serves scripts from its own address.
        $dev = Vite::isRunningHot() ? ' '.rtrim(trim((string) file_get_contents(Vite::hotFile())), '/') : '';
        $socket = $dev ? $dev.' '.preg_replace('/^ http/', 'ws', $dev) : '';

        // Styles may be inline: Inertia's progress bar adds its own. Scripts may not.
        return "default-src 'self'; script-src 'self' 'nonce-{$nonce}'{$dev}; style-src 'self' 'unsafe-inline'{$dev}; img-src 'self' data:{$dev}; font-src 'self' data:{$dev}; connect-src 'self'{$socket}; {$base}";
    }
}
