<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LimitPayloadSize
{
    public function handle(Request $request, Closure $next): Response
    {
        $limit = config('tracking.max_payload_kb') * 1024;

        // The header is only a hint, so the body is measured as well.
        if ((int) $request->header('Content-Length') > $limit || strlen($request->getContent()) > $limit) {
            return response()->json(['message' => 'The payload is too large.'], 413);
        }

        return $next($request);
    }
}
