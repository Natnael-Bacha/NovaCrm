<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class LimitRequestBodySize
{
    private const MAX_BYTES = 1_048_576;

    public function handle(Request $request, Closure $next): Response
    {
        $contentLength = $request->headers->get('Content-Length');

        if (is_string($contentLength) && ctype_digit($contentLength)) {
            abort_if((int) $contentLength > self::MAX_BYTES, 413, 'Request body exceeds the 1 MiB limit.');
        } elseif (strlen($request->getContent()) > self::MAX_BYTES) {
            abort(413, 'Request body exceeds the 1 MiB limit.');
        }

        return $next($request);
    }
}
