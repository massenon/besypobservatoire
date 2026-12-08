<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-têtes de sécurité, CSP à nonce, noindex des zones privées et Cache-Control no-store (SECURITE_LOGIN §4).
 * Routes indexables : uniquement celles listées ci-dessous.
 */
final class SecurityHeaders
{
    /** Routes publiques indexables ; tout le reste reçoit noindex. */
    private const ROUTES_INDEXABLES = ['accueil', 'sitemap', 'robots'];

    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('correlation', strtoupper(Str::random(8)));
        Vite::useCspNonce();
        $nonce = Vite::cspNonce();

        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('Content-Security-Policy', $this->csp($nonce));
        $response->headers->set('X-Request-Id', (string) $request->attributes->get('correlation'));
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $response->headers->set('Cross-Origin-Resource-Policy', 'same-origin');
        $response->headers->set('X-Frame-Options', 'DENY');

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        $nom = $request->route()?->getName();
        $indexable = $response->isSuccessful() && in_array($nom, self::ROUTES_INDEXABLES, true);

        if (! $indexable) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        // Jamais de mise en cache d'une page privée, d'un formulaire ou d'une réponse authentifiée.
        if ($request->user() !== null || ! $indexable) {
            $response->headers->set('Cache-Control', 'no-store, private');
            $response->headers->set('Pragma', 'no-cache');
        }

        return $response;
    }

    private function csp(?string $nonce): string
    {
        $script = ["'self'"];
        $style = ["'self'"];
        $connect = ["'self'"];

        if ($nonce) {
            $script[] = "'nonce-{$nonce}'";
            $style[] = "'nonce-{$nonce}'";
        }

        // Matomo auto-hébergé (pages publiques, sous consentement) : seul domaine tiers éventuel, le nôtre.
        $matomo = config('besypo.analytics.url');
        if ($matomo && ($hote = parse_url((string) $matomo, PHP_URL_HOST))) {
            $origine = (parse_url((string) $matomo, PHP_URL_SCHEME) ?: 'https').'://'.$hote;
            $script[] = $origine;
            $connect[] = $origine;
        }

        // Serveur de développement Vite (fichier public/hot) : local uniquement.
        if (app()->isLocal() && is_file(public_path('hot'))) {
            $hot = trim((string) file_get_contents(public_path('hot')));
            $script[] = $hot;
            $style[] = $hot;
            $connect[] = $hot;
            $connect[] = str_replace('http', 'ws', $hot);
        }

        return implode('; ', [
            "default-src 'self'",
            'script-src '.implode(' ', $script),
            'style-src '.implode(' ', $style),
            "img-src 'self' data:",
            "font-src 'self'",
            'connect-src '.implode(' ', $connect),
            "object-src 'none'",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "form-action 'self'",
        ]);
    }
}
