<?php

declare(strict_types=1);

namespace App\Actions\Victimes;

use App\Domain\Enums\MoyenRecueil;
use App\Domain\Enums\StatutUtilisateur;
use App\Domain\Enums\TypePieceJointe;
use App\Domain\Enums\TypeTexteConsentement;
use App\Domain\Exceptions\ActionVictimeRefusee;
use App\Models\Consentement;
use App\Models\TexteConsentement;
use App\Models\User;
use App\Models\Victime;
use App\Services\Fichiers\FichiersPrives;
use App\Services\Journal\Journal;
use App\Services\Parametres\Parametres;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Création d'une victime (EX-VIC-01, 02, RG-014, RG-015) : fiche, consentement versionné et pièces en UNE transaction.
 * Sans consentement explicite rien n'est enregistré. Le code VIC est généré côté serveur. Un dossier de mineur exige un pair habilité.
 */
final class EnregistrerVictime
{
    public function __construct(private readonly FichiersPrives $fichiers, private readonly Parametres $parametres) {}

    /**
     * @param  array<string, mixed>  $donnees  champs assignables de la victime
     * @param  array{accorde: bool, moyen: MoyenRecueil, partage: bool, sensibles: bool}  $consentement
     * @param  list<UploadedFile>  $documents
     */
    public function handle(array $donnees, array $consentement, User $acteur, User $referent, ?UploadedFile $photo = null, array $documents = []): Victime
    {
        if (! $consentement['accorde']) {
            throw ActionVictimeRefusee::consentementManquant();
        }
        if (! $referent->estPair() && ! $referent->estAdmin() || $referent->statut !== StatutUtilisateur::Actif) {
            throw ActionVictimeRefusee::referentInvalide();
        }
        if (! $acteur->estAdmin() && ! $acteur->is($referent)) {
            throw ActionVictimeRefusee::referentInvalide();
        }

        $victime = new Victime;
        $victime->fill($donnees);
        $mineur = $victime->trancheCalculee()->estMineur();
        if ($mineur && (! Victime::peutConsulterMineurs($acteur) || ! Victime::peutConsulterMineurs($referent))) {
            throw ActionVictimeRefusee::mineurNonHabilite();
        }
        if ($photo !== null && ($mineur || ! $this->parametres->booleen('securite.photos_autorisees'))) {
            throw ActionVictimeRefusee::photoInterdite();
        }
        $texte = TexteConsentement::query()->actifPour($mineur ? TypeTexteConsentement::Mineur : TypeTexteConsentement::Standard)->first();
        if ($texte === null) {
            throw ActionVictimeRefusee::texteConsentementAbsent();
        }

        $stockes = [];
        try {
            return DB::transaction(function () use ($victime, $consentement, $acteur, $referent, $texte, $photo, $documents, $mineur, &$stockes): Victime {
                $victime->forceFill(['pair_referent_id' => $referent->id, 'consentement_actif' => true]);
                $victime->save();

                $ligne = new Consentement;
                $ligne->forceFill([
                    'victime_id' => $victime->id,
                    'texte_id' => $texte->id,
                    'accorde' => true,
                    'partage_autorise' => $consentement['partage'],
                    'donnees_sensibles_autorise' => $consentement['sensibles'] && ! $mineur,
                    'moyen_recueil' => $consentement['moyen'],
                    'recueilli_par_id' => $acteur->id,
                    'recueilli_le' => now(),
                ])->save();

                if ($photo !== null) {
                    $stockes[] = $this->fichiers->stocker($photo, $victime, TypePieceJointe::Photo, $acteur);
                }
                foreach ($documents as $document) {
                    $stockes[] = $this->fichiers->stocker($document, $victime, TypePieceJointe::Document, $acteur);
                }

                Journal::gestion('victimes', 'victime.creee', $acteur, $victime, [
                    'tranche_age' => $victime->tranche_age->value,
                    'texte_version' => $texte->version,
                    'pieces' => count($stockes),
                ]);

                return $victime;
            });
        } catch (Throwable $e) {
            foreach ($stockes as $piece) {
                Storage::disk(FichiersPrives::DISQUE)->delete($piece->chemin);
            }
            throw $e;
        }
    }
}
