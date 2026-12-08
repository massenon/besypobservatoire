<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Les administrateurs sans 2FA confirmée ne peuvent qu'activer la 2FA (ROLES_ET_PERMISSIONS, R-APP-1). */
final class ExigerDoubleFacteur
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && $user->doitActiverDoubleFacteur()) {
            if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
                return response()->json(['message' => 'Activez la double authentification.'], 403);
            }

            return redirect()->route('profil.securite')->with('toast', [
                'type' => 'warning',
                'message' => 'Activez la double authentification pour continuer.',
            ]);
        }

        return $next($request);
    }
}
