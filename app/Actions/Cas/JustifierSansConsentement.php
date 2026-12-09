<?php

declare(strict_types=1);

namespace App\Actions\Cas;

use App\Domain\Enums\StatutUtilisateur;
use App\Domain\Exceptions\ActionCasRefusee;
use App\Models\Cas;
use App\Models\DerogationConsentement;
use App\Models\MotifSansConsentement;
use App\Models\SuiviCas;
use App\Models\User;
use App\Notifications\CasSansConsentement;
use App\Services\Journal\Journal;
use Illuminate\Support\Facades\Notification;

/**
 * Dérogation au consentement (D-46) : un cas ou un suivi peut être enregistré SANS consentement actif à condition de
 * le justifier (motif choisi dans un référentiel paramétrable + commentaire). La justification est conservée en ajout seul,
 * visible des administrateurs, notifiée aux administrateurs (numéro de cas seulement) et journalisée sans commentaire ni identité.
 */
final class JustifierSansConsentement
{
    public const COMMENTAIRE_MIN = 10;

    public const COMMENTAIRE_MAX = 1000;

    /**
     * @param  array<string, mixed>|null  $derogation  motif_id, commentaire
     * @return array{motif: MotifSansConsentement, commentaire: string}
     */
    public function controler(?array $derogation): array
    {
        $motif = MotifSansConsentement::query()->where('actif', true)->find((int) ($derogation['motif_id'] ?? 0));
        $commentaire = is_string($derogation['commentaire'] ?? null) ? trim($derogation['commentaire']) : '';
        if ($derogation === null || $motif === null || mb_strlen($commentaire) < self::COMMENTAIRE_MIN || mb_strlen($commentaire) > self::COMMENTAIRE_MAX) {
            throw $derogation === null ? ActionCasRefusee::sansConsentement() : ActionCasRefusee::derogationInvalide();
        }

        return ['motif' => $motif, 'commentaire' => $commentaire];
    }

    /** @param array{motif: MotifSansConsentement, commentaire: string} $controlee */
    public function enregistrer(Cas $cas, ?SuiviCas $suivi, array $controlee, User $acteur): DerogationConsentement
    {
        $ligne = new DerogationConsentement;
        $ligne->forceFill([
            'cas_id' => $cas->id, 'suivi_id' => $suivi?->id, 'motif_id' => $controlee['motif']->id,
            'auteur_id' => $acteur->id, 'commentaire' => $controlee['commentaire'],
        ])->save();
        if (! $cas->sans_consentement) {
            $cas->forceFill(['sans_consentement' => true])->save();
        }

        Journal::gestion('cas', 'cas.derogation_consentement', $acteur, $cas, [
            'portee' => $suivi === null ? 'declaration' : 'suivi',
            'motif_id' => $controlee['motif']->id,
        ]);

        $admins = User::query()->role(['admin', 'super_admin'])->where('statut', StatutUtilisateur::Actif->value)->get();
        Notification::send($admins, new CasSansConsentement($cas->ulid, $cas->numero, $suivi !== null));

        return $ligne;
    }
}
