<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Journal\Journal;
use App\Services\Securite\PolitiqueSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Politique de session côté serveur (admin : verrouillage 10 min, expiration 30 min ; pair : 15 min, 60 min).
 * Le verrouillage est un état de session serveur : il ne dépend pas du JavaScript.
 */
final class AppliquerPolitiqueSession
{
    /** Routes autorisées quand la session est verrouillée. */
    private const ROUTES_VERROUILLAGE = ['session.verrouillage', 'session.deverrouiller', 'session.verrouiller', 'session.masquer', 'logout'];

    public function __construct(private readonly PolitiqueSession $politique) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null) {
            return $next($request);
        }

        $maintenant = time();
        $derniere = (int) $request->session()->get('activite_a', $maintenant);
        $debut = (int) $request->session()->get('debut_a', $maintenant);
        $request->session()->put('debut_a', $debut);

        $inactif = $maintenant - $derniere;
        $depuisDebut = $maintenant - $debut;

        if ($inactif > $this->politique->delaiExpiration($user) || $depuisDebut > $this->politique->dureeAbsolue($user)) {
            Journal::securite('session.expiree', $user);
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $this->refuser($request, 'Votre session a expiré. Reconnectez-vous.', route('login', ['expire' => 1]), 401);
        }

        if ($inactif > $this->politique->delaiVerrouillage($user) && ! $request->session()->get('verrouille')) {
            $request->session()->put('verrouille', 'inactivite');
            Journal::securite('session.verrouillee', $user, ['motif' => 'inactivite']);
        }

        if ($request->session()->get('verrouille')) {
            if (! $request->routeIs(...self::ROUTES_VERROUILLAGE)) {
                return $this->refuser($request, null, route('session.verrouillage'), 423);
            }
            // Session verrouillée : l'activité n'est pas prolongée (seul le déverrouillage la réinitialise).
        } else {
            $request->session()->put('activite_a', $maintenant);
        }

        return $next($request);
    }

    private function refuser(Request $request, ?string $message, string $url, int $statut): Response
    {
        if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
            return response()->json(['message' => $message ?? 'Session verrouillée.', 'redirect' => $url], $statut);
        }
        if ($message !== null) {
            $request->session()->flash('toast', ['type' => 'warning', 'message' => $message]);
        }

        return redirect($url);
    }
}
