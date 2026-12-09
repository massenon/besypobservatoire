<?php

declare(strict_types=1);

namespace App\Actions\Pairs;

use App\Domain\Enums\TypePieceJointe;
use App\Models\User;
use App\Services\Fichiers\FichiersPrives;
use App\Services\Journal\Journal;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Photo de profil PRIVÉE et facultative (EX-PAI-05, RG-026) : même service de fichiers que les victimes (type vérifié par le contenu,
 * 5 Mo, ré-encodage, nom généré, disque privé). Une seule photo : la nouvelle remplace l'ancienne. Visible de l'intéressé et des admins.
 */
final class GererPhotoProfil
{
    public function __construct(private readonly FichiersPrives $fichiers) {}

    public function remplacer(User $utilisateur, UploadedFile $fichier): void
    {
        DB::transaction(function () use ($utilisateur, $fichier): void {
            $this->supprimerAnciennes($utilisateur);
            $this->fichiers->stocker($fichier, $utilisateur, TypePieceJointe::Photo, $utilisateur);
            Journal::gestion('profil', 'profil.photo_modifiee', $utilisateur, $utilisateur);
        });
    }

    public function retirer(User $utilisateur): void
    {
        DB::transaction(function () use ($utilisateur): void {
            $this->supprimerAnciennes($utilisateur);
            Journal::gestion('profil', 'profil.photo_retiree', $utilisateur, $utilisateur);
        });
    }

    private function supprimerAnciennes(User $utilisateur): void
    {
        foreach ($utilisateur->photoProfil()->get() as $ancienne) {
            $this->fichiers->supprimerFichier($ancienne);
            $ancienne->delete();
        }
    }
}
