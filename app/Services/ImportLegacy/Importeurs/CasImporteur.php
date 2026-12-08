<?php

declare(strict_types=1);

namespace App\Services\ImportLegacy\Importeurs;

use App\Domain\Enums\GraviteAnomalie;
use App\Domain\Enums\StatutCas;
use App\Models\Cas;
use App\Models\CategorieCas;
use App\Models\Referentiel;
use App\Models\TypeService;
use App\Models\TypeViolence;
use App\Models\Victime;
use App\Services\Chiffrement\Empreintes;
use App\Services\ImportLegacy\ContexteImport;
use App\Services\ImportLegacy\Normaliseur;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * `cas` vers `cas` et `cas_types_service`. Le numéro legacy (non unique) est conservé ; le nouveau numéro CAS-AAAA-NNNNN
 * est attribué UNE fois, dans l'ordre de création (puis de l'identifiant), et ne change plus aux exécutions suivantes.
 */
final class CasImporteur extends Importeur
{
    private const SERVICES = [
        'information utiles' => 'informations-utiles',
        'informations utiles' => 'informations-utiles',
        'ecoute et conseils' => 'ecoute-et-conseils',
        'ecoute et conseil' => 'ecoute-et-conseils',
        'consultations' => 'consultations',
        'consultation' => 'consultations',
    ];

    /** @var array<int, int> nombre de suivis par cas legacy */
    private array $suivisParCas = [];

    public function table(): string
    {
        return 'cas';
    }

    protected function cle(): string
    {
        return 'id_cas';
    }

    protected function modele(): string
    {
        return Cas::class;
    }

    protected function colonnesAttendues(): array
    {
        return ['id_cas', 'id_profile', 'id_violence_type', 'id_category', 'date_cas', 'time_cas', 'message_cas', 'number_cas', 'type_service', 'created_at'];
    }

    protected function champsFiges(): array
    {
        return ['statut', 'pair_responsable_id', 'ouvert_le', 'derniere_activite_le'];
    }

    protected function preparer(ContexteImport $ctx): void
    {
        $this->suivisParCas = [];
        foreach ($ctx->source->lignes('suivicas') as $suivi) {
            $cas = (int) ($suivi['id_cas'] ?? 0);
            $this->suivisParCas[$cas] = ($this->suivisParCas[$cas] ?? 0) + 1;
        }
    }

    protected function lignes(ContexteImport $ctx): iterable
    {
        $lignes = iterator_to_array($ctx->source->lignes('cas'), false);
        usort($lignes, fn (array $a, array $b): int => [(string) ($a['created_at'] ?? ''), (int) ($a['id_cas'] ?? 0)] <=> [(string) ($b['created_at'] ?? ''), (int) ($b['id_cas'] ?? 0)]);

        return $lignes;
    }

    protected function attributs(ContexteImport $ctx, array $ligne, int $id, ?Model $existant): ?array
    {
        $victimeId = $ctx->modeleId('profile', $ligne['id_profile'] ?? null);
        $victime = $victimeId !== null ? Victime::withTrashed()->find($victimeId) : null;
        if ($victime === null) {
            $ctx->anomalie($this->table(), $id, 'victime_introuvable', GraviteAnomalie::Erreur, 'Cas sans victime importée : non importé.', ['id_profile']);

            return null;
        }

        $cree = Normaliseur::date($ligne['created_at'] ?? null) ?? now();
        $dateFaits = Normaliseur::date($ligne['date_cas'] ?? null);
        if ($dateFaits === null) {
            $ctx->anomalie($this->table(), $id, 'date_invalide', GraviteAnomalie::Avertissement, 'Date des faits invalide : date de création utilisée.', ['date_cas']);
            $dateFaits = $cree;
        }

        $brutHeure = Normaliseur::texte($ligne['time_cas'] ?? null);
        $heure = Normaliseur::heure($brutHeure);
        if ($brutHeure !== null && $heure === null) {
            $ctx->anomalie($this->table(), $id, 'date_invalide', GraviteAnomalie::Info, 'Heure des faits invalide : non reprise.', ['time_cas']);
        }

        $recit = $ctx->anonymise
            ? $ctx->anonymiseur->texte('cas', $id, mb_strlen((string) ($ligne['message_cas'] ?? '')))
            : Normaliseur::texteLibre($ligne['message_cas'] ?? null);
        if ($recit === null) {
            $ctx->anomalie($this->table(), $id, 'champ_vide', GraviteAnomalie::Avertissement, 'Récit vide : mention de remplacement.', ['message_cas']);
            $recit = '(récit non renseigné dans l\'historique)';
        }

        $numeroLegacy = Normaliseur::texte($ligne['number_cas'] ?? null, 30);
        $activite = $cree;

        return [
            'victime_id' => $victime->id,
            'pair_responsable_id' => $victime->pair_referent_id,
            'categorie_id' => $this->reference($ctx, 'category', $ligne['id_category'] ?? null, $id, CategorieCas::class),
            'type_violence_id' => $this->reference($ctx, 'violence_type', $ligne['id_violence_type'] ?? null, $id, TypeViolence::class),
            'statut' => ($this->suivisParCas[$id] ?? 0) > 0 ? StatutCas::EnCours : StatutCas::Ouvert,
            'date_faits' => $dateFaits->toDateString(),
            'heure_faits' => $heure,
            'recit' => $recit,
            'numero_legacy' => $numeroLegacy,
            'ouvert_le' => $cree,
            'derniere_activite_le' => $activite,
            'legacy_id' => $id,
            'created_at' => $cree,
        ];
    }

    protected function apresEnregistrement(ContexteImport $ctx, array $ligne, Model $modele, bool $cree): void
    {
        if (! $modele instanceof Cas) {
            return;
        }
        $slugs = $this->services($ctx, $ligne, (int) $modele->legacy_id);
        $ids = TypeService::query()->whereIn('slug', $slugs)->pluck('id')->all();
        $modele->typesService()->sync($ids);

        if ($cree) {
            $ctx->correspondanceNumeros[] = ['id_legacy' => (int) $modele->legacy_id, 'numero_legacy' => $modele->numero_legacy, 'numero' => $modele->numero];
        }
    }

    /**
     * @param  class-string<Referentiel>  $classe
     */
    private function reference(ContexteImport $ctx, string $tableLegacy, mixed $idLegacy, int $idCas, string $classe): int
    {
        $id = $ctx->modeleId($tableLegacy, $idLegacy);
        if ($id !== null) {
            return $id;
        }
        $ctx->anomalie($this->table(), $idCas, 'valeur_inconnue', GraviteAnomalie::Avertissement, 'Catégorie ou type de violence introuvable : valeur « Non précisé ».', [$tableLegacy === 'category' ? 'id_category' : 'id_violence_type']);
        $element = $classe::query()->firstOrCreate(['slug' => 'non-precise'], ['libelle' => 'Non précisé', 'actif' => false, 'ordre' => 999]);
        if ($element->wasRecentlyCreated) {
            $ctx->enregistrerDerive('non_precise_'.$element->getTable(), $element->getTable(), $element->id);
        }

        return $element->id;
    }

    /**
     * @param  array<string, mixed>  $ligne
     * @return list<string>
     */
    private function services(ContexteImport $ctx, array $ligne, int $id): array
    {
        $slugs = [];
        $brut = Normaliseur::texte($ligne['type_service'] ?? null);
        foreach (preg_split('/[,;|]/', (string) $brut) ?: [] as $morceau) {
            $cle = Empreintes::normaliser($morceau);
            if ($cle === '') {
                continue;
            }
            if (isset(self::SERVICES[$cle])) {
                $slugs[] = self::SERVICES[$cle];
            } else {
                $ctx->anomalie($this->table(), $id, 'valeur_inconnue', GraviteAnomalie::Avertissement, 'Type de service inconnu : ignoré.', ['type_service']);
            }
        }
        if ($brut === null) {
            $ctx->anomalie($this->table(), $id, 'valeur_inconnue', GraviteAnomalie::Info, 'Aucun type de service renseigné.', ['type_service']);
        }
        foreach (array_unique($slugs) as $slug) {
            TypeService::query()->firstOrCreate(['slug' => $slug], ['libelle' => Str::of($slug)->replace('-', ' ')->ucfirst()->toString(), 'actif' => true]);
        }

        return array_values(array_unique($slugs));
    }
}
