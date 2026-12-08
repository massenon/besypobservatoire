<?php

declare(strict_types=1);

namespace App\Http\Responses;

use Illuminate\Contracts\Support\Responsable;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;

/**
 * Même réponse que le compte existe ou non (pas d'énumération), avec une latence aléatoire de 50 à 150 ms (R-NEU-2).
 * Sert à la fois de réponse « succès » et « échec » de Fortify : le jeton n'est jamais renvoyé à l'écran.
 */
final class ReponseLienReinitialisationNeutre implements FailedPasswordResetLinkRequestResponse, Responsable, SuccessfulPasswordResetLinkRequestResponse
{
    public function __construct(protected ?string $status = null) {}

    public function toResponse($request)
    {
        usleep(random_int(50_000, 150_000));

        $message = "Si un compte correspond à cette adresse, un e-mail contenant un lien valable 60 minutes vient d'être envoyé.";

        return $request->wantsJson()
            ? response()->json(['message' => $message])
            : back()->with('status', $message);
    }
}
