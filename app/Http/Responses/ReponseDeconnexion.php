<?php

declare(strict_types=1);

namespace App\Http\Responses;

use Laravel\Fortify\Contracts\LogoutResponse;

/** Déconnexion : retour à la connexion avec un toast (flash lu par le <body>). */
final class ReponseDeconnexion implements LogoutResponse
{
    public function toResponse($request)
    {
        return $request->wantsJson()
            ? response()->json(['message' => 'Déconnecté.'])
            : redirect()->route('login')->with('toast', ['type' => 'success', 'message' => 'Vous êtes déconnecté.']);
    }
}
