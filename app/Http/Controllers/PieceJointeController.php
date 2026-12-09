<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Cas;
use App\Models\PieceJointe;
use App\Models\User;
use App\Models\Victime;
use App\Services\Fichiers\FichiersPrives;
use App\Services\Journal\Journal;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Seul point d'accès aux pièces jointes (disque privé). Hors périmètre ou inexistante : 404 identique (SEC-C4).
 * Réponse : type stocké, `nosniff`, aucun cache, téléchargement forcé sauf image affichée dans la fiche (`?apercu=1`).
 */
final class PieceJointeController extends Controller
{
    public function __invoke(Request $request, string $ulid, FichiersPrives $fichiers): StreamedResponse
    {
        $utilisateur = $request->user();
        abort_unless($utilisateur instanceof User, 404);
        $piece = PieceJointe::query()->where('ulid', $ulid)->first();
        abort_if($piece === null || ! $utilisateur->can('view', $piece), 404);

        $flux = $fichiers->existe($piece) ? $fichiers->flux($piece) : null;
        abort_if($flux === null, 404);

        $objet = $piece->attachable;
        Journal::gestion('acces', 'piece.telechargee', $utilisateur, $objet, ['type' => $piece->type->value, 'mime' => $piece->mime]);
        if (($objet instanceof Victime && $objet->estMineur()) || ($objet instanceof Cas && $objet->victime->estMineur())) {
            Journal::gestion('acces', 'piece.telechargee_mineur', $utilisateur, $objet);
        }

        $apercu = $request->boolean('apercu') && str_starts_with($piece->mime, 'image/');

        return response()->stream(function () use ($flux): void {
            fpassthru($flux);
            fclose($flux);
        }, 200, [
            'Content-Type' => $piece->mime,
            'Content-Length' => (string) $piece->taille,
            'Content-Disposition' => ($apercu ? 'inline' : 'attachment').'; filename="'.$piece->ulid.'.'.pathinfo($piece->chemin, PATHINFO_EXTENSION).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }
}
