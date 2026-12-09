<?php

declare(strict_types=1);

namespace App\Actions\Cas;

use App\Actions\Victimes\EnregistrerVictime;
use App\Domain\Enums\MoyenRecueil;
use App\Domain\Enums\PrioriteCas;
use App\Domain\Enums\StatutCas;
use App\Domain\Exceptions\ActionCasRefusee;
use App\Models\Cas;
use App\Models\CategorieCas;
use App\Models\TypeService;
use App\Models\TypeViolence;
use App\Models\User;
use App\Models\Victime;
use App\Services\Journal\Journal;
use App\Services\Notifications\AvisCas;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Déclaration d'un cas (EX-CAS-01, RG-021, RG-024) : UNE transaction (nouvelle victime éventuelle + cas + services).
 * Un échec à n'importe quel point ne laisse aucune ligne. Le numéro CAS-AAAA-NNNNN est attribué sous verrou (RG-020).
 * Le pair responsable est toujours le pair référent de la personne : un cas ne se sépare jamais de sa fiche.
 */
final class DeclarerCas
{
    public const RECIT_MAX = 5000;

    public function __construct(private readonly EnregistrerVictime $victimes, private readonly JustifierSansConsentement $derogations) {}

    /**
     * @param  array<string, mixed>  $donnees  date_faits, heure_faits, lieu, categorie_id, type_violence_id, recit, priorite, danger_imminent, mesures_protection
     * @param  list<int>  $services  identifiants de types de service
     * @param  array<string, mixed>|null  $derogation  motif_id et commentaire : obligatoire si la personne n'a pas de consentement actif (D-33 amendé)
     */
    public function handle(Victime $victime, array $donnees, array $services, User $acteur, ?array $derogation = null): Cas
    {
        Gate::forUser($acteur)->authorize('create', Cas::class);

        return DB::transaction(fn (): Cas => $this->creer($victime, $donnees, $services, $acteur, $derogation));
    }

    /**
     * Nouvelle victime + cas, atomiques (RG-024). Les pièces de la victime se joignent ensuite, depuis sa fiche.
     *
     * @param  array<string, mixed>  $donneesVictime
     * @param  array{accorde: bool, moyen: MoyenRecueil, partage: bool, sensibles: bool}  $consentement
     * @param  array<string, mixed>  $donnees
     * @param  list<int>  $services
     */
    public function avecNouvelleVictime(array $donneesVictime, array $consentement, User $referent, array $donnees, array $services, User $acteur): Cas
    {
        Gate::forUser($acteur)->authorize('create', Cas::class);
        $this->controler($donnees, $services);

        return DB::transaction(function () use ($donneesVictime, $consentement, $referent, $donnees, $services, $acteur): Cas {
            $victime = $this->victimes->handle($donneesVictime, $consentement, $acteur, $referent);

            return $this->creer($victime, $donnees, $services, $acteur);
        });
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @param  list<int>  $services
     * @param  array<string, mixed>|null  $derogation
     */
    private function creer(Victime $victime, array $donnees, array $services, User $acteur, ?array $derogation = null): Cas
    {
        $this->controler($donnees, $services);

        $courante = Victime::withTrashed()->visiblePar($acteur)->whereKey($victime->getKey())->lockForUpdate()->first();
        if ($courante === null) {
            throw ActionCasRefusee::victimeIntrouvable();
        }
        if ($courante->trashed()) {
            throw ActionCasRefusee::victimeSupprimee();
        }
        $justification = $courante->consentement_actif ? null : $this->derogations->controler($derogation);
        $responsable = User::query()->find($courante->pair_referent_id);
        if ($responsable === null || $responsable->statut->value !== 'actif') {
            throw ActionCasRefusee::referentInactif();
        }

        $cas = new Cas;
        $cas->fill($this->champs($donnees));
        $cas->forceFill([
            'victime_id' => $courante->id,
            'pair_responsable_id' => $responsable->id,
            'categorie_id' => (int) $donnees['categorie_id'],
            'type_violence_id' => (int) $donnees['type_violence_id'],
            'statut' => StatutCas::Ouvert,
            'sans_consentement' => $justification !== null,
            'derniere_activite_le' => now(),
        ]);
        $cas->save();
        if ($justification !== null) {
            $this->derogations->enregistrer($cas, null, $justification, $acteur);
        }
        $cas->typesService()->sync(array_values(array_unique(array_map('intval', $services))));

        Journal::gestion('cas', 'cas.declare', $acteur, $cas, [
            'numero' => $cas->numero,
            'categorie_id' => $cas->categorie_id,
            'type_violence_id' => $cas->type_violence_id,
            'services' => count($services),
            'danger_imminent' => $cas->danger_imminent,
            'mineur' => $courante->estMineur(),
            'sans_consentement' => $justification !== null,
        ]);
        app(AvisCas::class)->declare($cas, $acteur);

        return $cas;
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @param  list<int>  $services
     */
    private function controler(array $donnees, array $services): void
    {
        $services = array_values(array_unique(array_map('intval', $services)));
        if ($services === []) {
            throw ActionCasRefusee::serviceObligatoire();
        }
        $recit = trim((string) ($donnees['recit'] ?? ''));
        if ($recit === '' || mb_strlen($recit) > self::RECIT_MAX) {
            throw new ActionCasRefusee('Le récit est obligatoire et limité à '.self::RECIT_MAX.' caractères.');
        }
        $date = (string) ($donnees['date_faits'] ?? '');
        if (strtotime($date) === false || $date > now()->format('Y-m-d')) {
            throw new ActionCasRefusee('La date des faits est obligatoire et ne peut pas être dans le futur.');
        }
        if (! CategorieCas::query()->where('actif', true)->whereKey((int) ($donnees['categorie_id'] ?? 0))->exists()
            || ! TypeViolence::query()->where('actif', true)->whereKey((int) ($donnees['type_violence_id'] ?? 0))->exists()
            || TypeService::query()->where('actif', true)->whereIn('id', $services)->count() !== count($services)) {
            throw ActionCasRefusee::referentielInvalide();
        }
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    private function champs(array $donnees): array
    {
        $texte = static fn (mixed $v): ?string => is_string($v) && trim($v) !== '' ? trim($v) : null;
        $priorite = PrioriteCas::tryFrom((string) ($donnees['priorite'] ?? '')) ?? PrioriteCas::Normale;

        return [
            'date_faits' => (string) $donnees['date_faits'],
            'heure_faits' => $texte($donnees['heure_faits'] ?? null),
            'lieu' => $texte($donnees['lieu'] ?? null),
            'recit' => trim((string) $donnees['recit']),
            'priorite' => $priorite->value,
            'danger_imminent' => (bool) ($donnees['danger_imminent'] ?? false),
            'mesures_protection' => $texte($donnees['mesures_protection'] ?? null),
        ];
    }
}
