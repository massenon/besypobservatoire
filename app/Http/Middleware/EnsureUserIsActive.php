<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Journal\Journal;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Un compte suspendu, archivé ou en attente est déconnecté à la requête suivante (message neutre). */
final class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->estActif()) {
            Journal::securite('compte.inactif_deconnecte', $user);
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('toast', ['type' => 'error', 'message' => 'Identifiants invalides ou compte indisponible.']);
        }

        return $next($request);
    }
}
