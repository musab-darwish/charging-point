<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Send pages compressed, about a tenth of their size: PHP's built-in server
 * doesn't do it, and the phone is often on a weak connection. Downloads
 * (the Excel export) are streamed, and go out as they are.
 */
class CompressPage
{
    /** Below this, compressing saves nothing worth the work. */
    private const MIN_BYTES = 1024;

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $content = $response->getContent();

        if (! is_string($content) || strlen($content) < self::MIN_BYTES || $response->headers->has('Content-Encoding') || ! $this->isText($response)) {
            return $response;
        }

        // What is sent depends on this header, whichever way it goes.
        $response->setVary('Accept-Encoding', replace: false);

        if (! in_array('gzip', $request->getEncodings(), true)) {
            return $response;
        }

        $response->setContent(gzencode($content, 6));
        $response->headers->set('Content-Encoding', 'gzip');
        $response->headers->remove('Content-Length');

        return $response;
    }

    private function isText(Response $response): bool
    {
        // Laravel fills in text/html later when nothing is set.
        $type = $response->headers->get('Content-Type') ?? 'text/html';

        return str_starts_with($type, 'text/') || str_starts_with($type, 'application/json');
    }
}
