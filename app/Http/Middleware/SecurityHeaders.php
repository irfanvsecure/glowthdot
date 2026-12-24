<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * HSTS: once a browser has seen the site over HTTPS it never tries plain HTTP for a year.
 * Sent only on HTTPS (directly or behind a proxy that says so), so a local http:// copy is unaffected.
 * Subdomains are not included: they may not all have certificates.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $https = $request->isSecure() || strtolower((string) $request->headers->get('X-Forwarded-Proto')) === 'https';
        if ($https && ! $response->headers->has('Strict-Transport-Security')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
