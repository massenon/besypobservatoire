<?php

declare(strict_types=1);

namespace App\Actions\Cas;

use App\Domain\Enums\StatutUtilisateur;
use App\Domain\Exceptions\ActionCasRefusee;
use App\Models\AttributionCas;
use App\Models\Cas;
use App\Models\User;
use App\Models\Victime;
use App\Notifications\CasAttribue;
use App\Services\Journal\Journal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Attribution d'un cas à un autre pair par un administrateur (D-45, amende D-32) : par défaut le responsable est le référent
 * de la personne ; l'administrateur peut confier le cas à un autre pair actif (formation « mineurs » exigée si la personne est mineure).
 * Le pair attribué voit ce cas (périmètre = pair responsable) mais pas la fiche ni les autres cas de la personne. Historique en ajout
 * seul (motif chiffré) ; le journal ne garde que des identifiants de pairs, jamais d'identité de personne accompagnée ni le motif.
 */
final class AttribuerCas
{
    public const MOTIF_MAX = 255;

    public function handle(Cas $cas, User $cible, string $motif, User $acteur): Cas
    {
        $resultat = $this->lot([$cas], $cible, $motif, $acteur);

        return $resultat[0];
    }

    /**
     * Attribution de plusieurs cas dans UNE transaction : tout ou rien.
     *
     * @param  array<int, Cas>  $liste
     * @return list<Cas>
     */
    public function lot(array $liste, User $cible, string $motif, User $acteur): array
    {
        if (! $acteur->estAdmin()) {
            throw ActionCasRefusee::attributionReservee();
        }
        $motif = mb_substr(trim($motif), 0, self::MOTIF_MAX);
        if ($motif === '') {
            throw ActionCasRefusee::motifObligatoire();
        }
        if ($liste === []) {
            throw ActionCasRefusee::victimeIntrouvable();
        }

        $resultat = DB::transaction(function () use ($liste, $cible, $motif, $acteur): array {
            $destinataire = User::query()->whereKey($cible->getKey())->lockForUpdate()->firstOrFail();
            if (! $destinataire->estPair() || $destinataire->statut !== StatutUtilisateur::Actif) {
                throw ActionCasRefusee::cibleAttributionInvalide();
            }

            $faits = [];
            foreach ($liste as $cas) {
                $cas->loadMissing('victime');
                Gate::forUser($acteur)->authorize('attribuer', $cas);
                $courant = Cas::withTrashed()->with('victime')->whereKey($cas->getKey())->lockForUpdate()->firstOrFail();
                if ($courant->trashed()) {
                    throw ActionCasRefusee::supprime();
                }
                if ($courant->statut->estFinal()) {
                    throw ActionCasRefusee::attributionImpossibleFinal();
                }
                if ($courant->pair_responsable_id === $destinataire->id) {
                    throw ActionCasRefusee::cibleAttributionInvalide();
                }
                if ($courant->victime->estMineur() && ! Victime::peutConsulterMineurs($destinataire)) {
                    throw ActionCasRefusee::cibleNonHabilitee();
                }

                $ancien = $courant->pair_responsable_id;
                $ligne = new AttributionCas;
                $ligne->forceFill([
                    'cas_id' => $courant->id, 'de_pair_id' => $ancien, 'vers_pair_id' => $destinataire->id,
                    'attribue_par_id' => $acteur->id, 'motif' => $motif,
                ])->save();
                $courant->forceFill(['pair_responsable_id' => $destinataire->id, 'derniere_activite_le' => now()])->save();

                Journal::gestion('cas', 'cas.attribue', $acteur, $courant, [
                    'de_id' => $ancien, 'vers_ulid' => $destinataire->ulid, 'mineur' => $courant->victime->estMineur(), 'lot' => count($liste) > 1,
                ]);
                $cas->setRawAttributes($courant->getAttributes(), true);
                $faits[] = $courant;
            }

            return [$destinataire, $faits];
        });

        [$destinataire, $faits] = $resultat;
        $destinataire->notify(new CasAttribue($faits[0]->ulid, array_map(fn (Cas $c): string => $c->numero, $faits)));

        return $faits;
    }
}
