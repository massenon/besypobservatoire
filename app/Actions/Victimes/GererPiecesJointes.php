<?php

declare(strict_types=1);

namespace App\Actions\Victimes;

use App\Domain\Enums\TypePieceJointe;
use App\Domain\Exceptions\ActionVictimeRefusee;
use App\Models\PieceJointe;
use App\Models\User;
use App\Models\Victime;
use App\Services\Fichiers\FichiersPrives;
use App\Services\Journal\Journal;
use App\Services\Parametres\Parametres;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Ajout et retrait de pièces d'une victime (RG-026). Photo : seulement si le paramètre l'autorise et jamais pour un mineur. */
final class GererPiecesJointes
{
    public const MAX_PAR_DOSSIER = 20;

    public function __construct(private readonly FichiersPrives $fichiers, private readonly Parametres $parametres) {}

    public function ajouter(Victime $victime, UploadedFile $fichier, TypePieceJointe $type, User $acteur): PieceJointe
    {
        if ($type === TypePieceJointe::Photo && ($victime->estMineur() || ! $this->parametres->booleen('securite.photos_autorisees'))) {
            throw ActionVictimeRefusee::photoInterdite();
        }
        if ($victime->piecesJointes()->count() >= self::MAX_PAR_DOSSIER) {
            throw ActionVictimeRefusee::trop(self::MAX_PAR_DOSSIER);
        }

        $piece = DB::transaction(function () use ($victime, $fichier, $type, $acteur): PieceJointe {
            if ($type === TypePieceJointe::Photo) {
                // Une seule photo : la précédente est retirée.
                foreach ($victime->piecesJointes()->where('type', TypePieceJointe::Photo->value)->get() as $ancienne) {
                    $this->fichiers->supprimerFichier($ancienne);
                    $ancienne->delete();
                }
            }
            $piece = $this->fichiers->stocker($fichier, $victime, $type, $acteur);
            Journal::gestion('victimes', 'victime.piece_ajoutee', $acteur, $victime, ['type' => $type->value, 'taille' => $piece->taille]);

            return $piece;
        });

        return $piece;
    }

    public function retirer(PieceJointe $piece, User $acteur): void
    {
        DB::transaction(function () use ($piece, $acteur): void {
            $objet = $piece->attachable;
            $this->fichiers->supprimerFichier($piece);
            $piece->delete();
            Journal::gestion('victimes', 'victime.piece_retiree', $acteur, $objet, ['type' => $piece->type->value]);
        });
    }
}
