<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Journal\Journal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Ping d'activité, verrouillage, masquage rapide et déverrouillage de la session. */
final class SessionController extends Controller
{
    /** L'activité réelle est enregistrée par le middleware AppliquerPolitiqueSession ; ce ping ne fait que le déclencher. */
    public function ping(): JsonResponse
    {
        return response()->json(['ok' => true]);
    }

    public function verrouiller(Request $request): JsonResponse
    {
        $this->poserVerrou($request, 'inactivite');

        return response()->json(['ok' => true]);
    }

    /**
     * Masquage rapide : verrouille immédiatement la session côté serveur. Le client a déjà remplacé l'écran par une
     * page neutre ; la redirection vers /verrouillage (sans historique) est faite par le JavaScript.
     */
    public function masquer(Request $request): JsonResponse
    {
        $this->poserVerrou($request, 'masque');

        return response()->json(['ok' => true]);
    }

    public function afficher(Request $request): View|RedirectResponse
    {
        if (! $request->session()->get('verrouille')) {
            return redirect()->route('tableau-de-bord');
        }

        return view('auth.verrouillage', ['masque' => $request->session()->get('verrouille') === 'masque']);
    }

    public function deverrouiller(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);
        $cle = 'deverrouillage:'.$user->id;

        $request->validate(['password' => ['required', 'string']]);

        if (! Hash::check((string) $request->input('password'), (string) $user->password)) {
            RateLimiter::hit($cle, 900);
            Journal::securite('session.deverrouillage_echec', $user);

            // Après 5 échecs : déconnexion complète (THREESTEP §5).
            if (RateLimiter::tooManyAttempts($cle, 5)) {
                RateLimiter::clear($cle);
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->with('toast', ['type' => 'error', 'message' => 'Trop de tentatives : vous avez été déconnecté.']);
            }

            return back()->withErrors(['password' => 'Mot de passe incorrect.']);
        }

        RateLimiter::clear($cle);
        $request->session()->forget('verrouille');
        $request->session()->put('activite_a', time());
        $request->session()->regenerate();
        Journal::securite('session.deverrouillee', $user);

        return redirect()->intended(route('tableau-de-bord'));
    }

    /** « Se déconnecter de tous les appareils » : purge les autres sessions et invalide les cookies « se souvenir ». */
    public function deconnecterAutresAppareils(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);
        $cle = 'autres-appareils:'.$user->id;
        $request->validate(['password' => ['required', 'string']]);

        if (RateLimiter::tooManyAttempts($cle, 5) || ! Hash::check((string) $request->input('password'), (string) $user->password)) {
            RateLimiter::hit($cle, 900);

            return back()->withErrors(['password' => 'Mot de passe incorrect.'], 'appareils');
        }
        RateLimiter::clear($cle);

        DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
        $user->forceFill(['remember_token' => Str::random(60)])->save();
        Journal::securite('session.autres_appareils_deconnectes', $user);

        return back()->with('toast', ['type' => 'success', 'message' => 'Vos autres appareils ont été déconnectés.']);
    }

    private function poserVerrou(Request $request, string $motif): void
    {
        $request->session()->put('verrouille', $motif);
        Journal::securite('session.verrouillee', $request->user(), ['motif' => $motif]);
    }
}
