<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers for every response (docs/10-sigurnost-gdpr.md → Aplikacija).
 *
 * The CSP is a basic one: Livewire/Alpine (public booking and Filament)
 * evaluate expressions at runtime, so scripts need 'unsafe-inline' and
 * 'unsafe-eval'. What it does enforce: no third-party scripts except
 * Cloudflare Turnstile, no framing by other sites, no plugins, no foreign
 * form targets or <base>. Skipped while the Vite dev server runs.
 */
class SecurityHeaders
{
    public const TURNSTILE = 'https://challenges.cloudflare.com';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');

        if (! $headers->has('Referrer-Policy')) {
            $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }

        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if (! Vite::isRunningHot()) {
            $headers->set('Content-Security-Policy', self::policy());
        }

        return $response;
    }

    public static function policy(): string
    {
        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' ".self::TURNSTILE,
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob:",
            "font-src 'self' data:",
            "connect-src 'self'",
            'frame-src '.self::TURNSTILE,
            "frame-ancestors 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
        ]);
    }
}
