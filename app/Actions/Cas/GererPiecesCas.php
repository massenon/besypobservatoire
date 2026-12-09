<?php

declare(strict_types=1);

namespace App\Actions\Cas;

use App\Domain\Enums\StatutCas;
use App\Domain\Enums\TypePieceJointe;
use App\Domain\Exceptions\ActionCasRefusee;
use App\Models\Cas;
use App\Models\PieceJointe;
use App\Models\User;
use App\Services\Fichiers\FichiersPrives;
use App\Services\Journal\Journal;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Pièces jointes d'un cas (documents seulement, jamais de photo), stockage privé (ADR-033). Cas clos : lecture seule. */
final class GererPiecesCas
{
    public const MAX_PAR_CAS = 20;

    public function __construct(private readonly FichiersPrives $fichiers) {}

    public function ajouter(Cas $cas, UploadedFile $fichier, User $acteur): PieceJointe
    {
        Gate::forUser($acteur)->authorize('gererPieces', $cas);
        if ($cas->statut === StatutCas::Clos) {
            throw ActionCasRefusee::cloture();
        }
        if ($cas->piecesJointes()->count() >= self::MAX_PAR_CAS) {
            throw ActionCasRefusee::trop(self::MAX_PAR_CAS);
        }

        return DB::transaction(function () use ($cas, $fichier, $acteur): PieceJointe {
            $piece = $this->fichiers->stocker($fichier, $cas, TypePieceJointe::Document, $acteur);
            Journal::gestion('cas', 'cas.piece_ajoutee', $acteur, $cas, ['taille' => $piece->taille]);

            return $piece;
        });
    }

    public function retirer(PieceJointe $piece, User $acteur): void
    {
        $cas = $piece->attachable;
        if (! $cas instanceof Cas) {
            abort(404);
        }
        Gate::forUser($acteur)->authorize('gererPieces', $cas);
        if ($cas->statut === StatutCas::Clos) {
            throw ActionCasRefusee::cloture();
        }
        if (! $acteur->estAdmin() && $piece->ajoute_par_id !== $acteur->id) {
            throw ActionCasRefusee::pieceNonRetirable();
        }

        DB::transaction(function () use ($piece, $acteur, $cas): void {
            $this->fichiers->supprimerFichier($piece);
            $piece->delete();
            Journal::gestion('cas', 'cas.piece_retiree', $acteur, $cas);
        });
    }
}
