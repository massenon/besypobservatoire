<?php

declare(strict_types=1);

namespace App\Actions\Suivi;

use App\Actions\Cas\ChangerStatutCas;
use App\Actions\Cas\JustifierSansConsentement;
use App\Domain\Enums\StatutCas;
use App\Domain\Exceptions\ActionCasRefusee;
use App\Models\Cas;
use App\Models\SuiviCas;
use App\Models\User;
use App\Services\Journal\Journal;
use App\Services\Notifications\AvisCas;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * Ajout d'un suivi (RG-023, EX-CAS-05) : le suivi est en ajout seul. Une correction est un NOUVEAU suivi qui rectifie
 * l'ancien (`rectifie_suivi_id`). Au moins l'action ou le suivi. Un nouveau statut facultatif suit la machine d'états
 * dans la même transaction. Refusé sur un cas clos, supprimé, ou dont la personne a retiré son consentement.
 */
final class AjouterSuivi
{
    public const TEXTE_MAX = 2000;

    public const QUALIFICATION_MAX = 255;

    public function __construct(private readonly ChangerStatutCas $statuts, private readonly JustifierSansConsentement $derogations) {}

    /**
     * @param  array{date_suivi?: ?string, qualification?: ?string, action?: ?string, suivi?: ?string, statut?: ?StatutCas, derogation?: ?array<string, mixed>}  $donnees
     */
    public function handle(Cas $cas, array $donnees, User $acteur, ?SuiviCas $rectifie = null): SuiviCas
    {
        Gate::forUser($acteur)->authorize('ajouterSuivi', $cas);

        $texte = static fn (mixed $v): ?string => is_string($v) && trim($v) !== '' ? trim($v) : null;
        $action = $texte($donnees['action'] ?? null);
        $suivi = $texte($donnees['suivi'] ?? null);
        $qualification = $texte($donnees['qualification'] ?? null);
        if ($action === null && $suivi === null) {
            throw ActionCasRefusee::suivi();
        }
        if (($action !== null && mb_strlen($action) > self::TEXTE_MAX) || ($suivi !== null && mb_strlen($suivi) > self::TEXTE_MAX)
            || ($qualification !== null && mb_strlen($qualification) > self::QUALIFICATION_MAX)) {
            throw new ActionCasRefusee('Un champ dépasse sa longueur maximale ('.self::TEXTE_MAX.' caractères pour l\'action et le suivi).');
        }

        return DB::transaction(function () use ($cas, $donnees, $acteur, $rectifie, $action, $suivi, $qualification): SuiviCas {
            $courant = $this->statuts->verrouiller($cas);
            if ($courant->statut->estFinal()) {
                throw ActionCasRefusee::cloture();
            }
            $justification = $courant->victime->consentement_actif ? null : $this->derogations->controler($donnees['derogation'] ?? null);
            $date = $this->date($donnees['date_suivi'] ?? null, $courant);

            $rectifieId = null;
            if ($rectifie !== null) {
                $cible = SuiviCas::query()->where('cas_id', $courant->id)->whereKey($rectifie->getKey())->first();
                if ($cible === null) {
                    throw ActionCasRefusee::suiviIntrouvable();
                }
                $rectifieId = $cible->id;
            }

            $statut = $donnees['statut'] ?? null;
            if ($statut instanceof StatutCas && $statut !== $courant->statut) {
                // Le texte du suivi tient lieu de motif de la transition (clore exige un motif).
                $this->statuts->transitionner($courant, $statut, $acteur, $suivi ?? $action);
            } else {
                $statut = null;
                $courant->forceFill(['derniere_activite_le' => now()])->save();
            }

            $ligne = new SuiviCas;
            $ligne->fill(['qualification' => $qualification, 'action' => $action, 'suivi' => $suivi, 'date_suivi' => $date]);
            $ligne->forceFill([
                'cas_id' => $courant->id,
                'auteur_id' => $acteur->id,
                'statut_apres' => $statut,
                'rectifie_suivi_id' => $rectifieId,
                'sans_consentement' => $justification !== null,
            ])->save();
            if ($justification !== null) {
                $this->derogations->enregistrer($courant, $ligne, $justification, $acteur);
            }

            Journal::gestion('cas', $rectifieId !== null ? 'cas.suivi_rectifie' : 'cas.suivi_ajoute', $acteur, $courant, [
                'suivi' => $ligne->ulid,
                'statut_apres' => $statut?->value,
            ]);
            $cas->setRawAttributes($courant->getAttributes(), true);
            app(AvisCas::class)->suivi($courant, $acteur);

            return $ligne;
        });
    }

    /** Date du suivi : maintenant par défaut ; ni dans le futur, ni avant la date des faits. */
    private function date(?string $valeur, Cas $cas): CarbonImmutable
    {
        if ($valeur === null || trim($valeur) === '') {
            return CarbonImmutable::now();
        }
        try {
            $date = CarbonImmutable::parse($valeur);
        } catch (Throwable) {
            throw new ActionCasRefusee('Saisissez une date de suivi valide.');
        }
        if ($date->greaterThan(CarbonImmutable::now()->addMinutes(5))) {
            throw new ActionCasRefusee('La date du suivi ne peut pas être dans le futur.');
        }
        if ($date->lessThan(CarbonImmutable::parse($cas->date_faits)->startOfDay())) {
            throw new ActionCasRefusee('La date du suivi ne peut pas précéder la date des faits.');
        }

        return $date;
    }
}
