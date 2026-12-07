<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CompressResponse
{
    private const MIN_BYTES = 1024;

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response instanceof BinaryFileResponse || $response instanceof StreamedResponse) {
            return $response;
        }

        if (!function_exists('gzencode') || $response->headers->has('Content-Encoding')) {
            return $response;
        }

        $acceptEncoding = strtolower((string) $request->header('Accept-Encoding', ''));
        if (!str_contains($acceptEncoding, 'gzip')) {
            return $response;
        }

        $contentType = strtolower((string) $response->headers->get('Content-Type', ''));
        if (!str_contains($contentType, 'json') && !str_starts_with($contentType, 'text/')) {
            return $response;
        }

        $content = $response->getContent();
        if (!is_string($content) || strlen($content) < self::MIN_BYTES) {
            return $response;
        }

        $compressed = gzencode($content, 6);
        if ($compressed === false) {
            return $response;
        }

        $response->setContent($compressed);
        $response->headers->set('Content-Encoding', 'gzip');

        $existingVary = trim(implode(', ', $response->headers->all('Vary')));
        if ($existingVary === '') {
            $response->headers->set('Vary', 'Accept-Encoding');
        } elseif (!in_array('accept-encoding', array_map('trim', explode(',', strtolower($existingVary))), true)) {
            $response->headers->set('Vary', $existingVary . ', Accept-Encoding');
        }

        $response->headers->set('Content-Length', (string) strlen($compressed));

        return $response;
    }
}
