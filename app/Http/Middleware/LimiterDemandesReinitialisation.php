<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/** Réinitialisation du mot de passe : 6 demandes / 15 min par IP et 3 / heure par adresse (R-RATE-3). */
final class LimiterDemandesReinitialisation
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('POST') || ! $request->routeIs('password.email')) {
            return $next($request);
        }

        $ipCle = 'reset-ip:'.$request->ip();
        $mailCle = 'reset-mail:'.hash('sha256', mb_strtolower((string) $request->input('email')));

        if (RateLimiter::tooManyAttempts($ipCle, 6) || RateLimiter::tooManyAttempts($mailCle, 3)) {
            abort(429, 'Trop de demandes. Réessayez plus tard.');
        }

        RateLimiter::hit($ipCle, 900);
        RateLimiter::hit($mailCle, 3600);

        return $next($request);
    }
}
