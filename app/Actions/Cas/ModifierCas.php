<?php

declare(strict_types=1);

namespace App\Actions\Cas;

use App\Domain\Enums\PrioriteCas;
use App\Domain\Enums\StatutCas;
use App\Domain\Exceptions\ActionCasRefusee;
use App\Models\Cas;
use App\Models\CategorieCas;
use App\Models\TypeService;
use App\Models\TypeViolence;
use App\Models\User;
use App\Services\Journal\Journal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Modification des faits d'un cas ouvert, en cours ou transmis. Le journal ne conserve que les NOMS des champs modifiés,
 * jamais leur valeur. Un cas clos ou supprimé est figé (un administrateur le rouvre ou le restaure).
 */
final class ModifierCas
{
    /**
     * @param  array<string, mixed>  $donnees
     * @param  list<int>  $services
     */
    public function handle(Cas $cas, array $donnees, array $services, User $acteur): Cas
    {
        Gate::forUser($acteur)->authorize('update', $cas);

        return DB::transaction(function () use ($cas, $donnees, $services, $acteur): Cas {
            $courant = Cas::withTrashed()->whereKey($cas->getKey())->lockForUpdate()->firstOrFail();
            if ($courant->trashed()) {
                throw ActionCasRefusee::supprime();
            }
            if ($courant->statut === StatutCas::Clos) {
                throw ActionCasRefusee::cloture();
            }
            $services = array_values(array_unique(array_map('intval', $services)));
            $this->controler($courant, $donnees, $services);

            $texte = static fn (mixed $v): ?string => is_string($v) && trim($v) !== '' ? trim($v) : null;
            $courant->fill([
                'date_faits' => (string) $donnees['date_faits'],
                'heure_faits' => $texte($donnees['heure_faits'] ?? null),
                'lieu' => $texte($donnees['lieu'] ?? null),
                'recit' => trim((string) $donnees['recit']),
                'priorite' => (PrioriteCas::tryFrom((string) ($donnees['priorite'] ?? '')) ?? PrioriteCas::Normale)->value,
                'danger_imminent' => (bool) ($donnees['danger_imminent'] ?? false),
                'mesures_protection' => $texte($donnees['mesures_protection'] ?? null),
            ]);
            $courant->forceFill([
                'categorie_id' => (int) $donnees['categorie_id'],
                'type_violence_id' => (int) $donnees['type_violence_id'],
            ]);

            $champs = array_keys($courant->getDirty());
            $avant = $courant->typesService()->pluck('types_service.id')->map(fn ($i) => (int) $i)->sort()->values()->all();
            $apres = collect($services)->sort()->values()->all();
            if ($avant !== $apres) {
                $champs[] = 'services';
            }
            $champs = array_values(array_diff($champs, ['updated_at']));
            if ($champs === []) {
                return $courant;
            }

            $courant->save();
            $courant->typesService()->sync($services);
            Journal::gestion('cas', 'cas.modifie', $acteur, $courant, ['champs' => $champs]);
            $cas->setRawAttributes($courant->getAttributes(), true);

            return $courant;
        });
    }

    /**
     * Un référentiel désactivé reste valable s'il était déjà celui du cas ; un nouveau choix doit être actif.
     *
     * @param  array<string, mixed>  $donnees
     * @param  list<int>  $services
     */
    private function controler(Cas $cas, array $donnees, array $services): void
    {
        if ($services === []) {
            throw ActionCasRefusee::serviceObligatoire();
        }
        $recit = trim((string) ($donnees['recit'] ?? ''));
        if ($recit === '' || mb_strlen($recit) > DeclarerCas::RECIT_MAX) {
            throw new ActionCasRefusee('Le récit est obligatoire et limité à '.DeclarerCas::RECIT_MAX.' caractères.');
        }
        $date = (string) ($donnees['date_faits'] ?? '');
        if (strtotime($date) === false || $date > now()->format('Y-m-d')) {
            throw new ActionCasRefusee('La date des faits est obligatoire et ne peut pas être dans le futur.');
        }
        $existants = $cas->typesService()->pluck('types_service.id')->map(fn ($i) => (int) $i)->all();
        $categorie = (int) ($donnees['categorie_id'] ?? 0);
        $violence = (int) ($donnees['type_violence_id'] ?? 0);
        $categorieOk = CategorieCas::query()->whereKey($categorie)->where(fn ($q) => $q->where('actif', true)->orWhere('id', $cas->categorie_id))->exists();
        $violenceOk = TypeViolence::query()->whereKey($violence)->where(fn ($q) => $q->where('actif', true)->orWhere('id', $cas->type_violence_id))->exists();
        $servicesOk = TypeService::query()->whereIn('id', $services)->where(fn ($q) => $q->where('actif', true)->orWhereIn('id', $existants))->count() === count($services);
        if (! $categorieOk || ! $violenceOk || ! $servicesOk) {
            throw ActionCasRefusee::referentielInvalide();
        }
    }
}
