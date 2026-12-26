<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** En-têtes de sécurité HTTP communs à tout le site. */
class EnTetesSecurite
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $h = $response->headers;
        $h->set('X-Content-Type-Options', 'nosniff');
        $h->set('X-Frame-Options', 'SAMEORIGIN');
        $h->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $h->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(self), payment=()');
        $h->set('Cross-Origin-Opener-Policy', 'same-origin');
        $h->remove('X-Powered-By');
        // Pages seulement : un PDF avec cette règle ne s'ouvre pas dans certains navigateurs.
        if (str_contains((string) $h->get('Content-Type'), 'text/html') && ! $h->has('Content-Security-Policy')) {
            $h->set('Content-Security-Policy', "base-uri 'self'; object-src 'none'; frame-ancestors 'self'");
        }

        if ($request->isSecure() && app()->isProduction()) {
            $h->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Une page qui dépose un cookie de session est propre à son visiteur : le cache de l'hébergeur ne doit pas la resservir à un autre.
        if (count($h->getCookies()) > 0) {
            $h->set('Cache-Control', 'no-store, private');
            $h->set('X-Accel-Expires', '0');
            $h->set('Surrogate-Control', 'no-store');
        }

        // Pages personnelles (billets, profil, admin) : jamais en cache partagé.
        if ($request->user()) {
            $h->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
