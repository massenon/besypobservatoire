<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use App\Actions\Cas\DeclarerCas;
use App\Domain\Enums\PrioriteCas;
use App\Models\Cas;
use Illuminate\Validation\Rule;
use Livewire\Form;

/** Champs et règles de la déclaration d'un cas (SCR-CAS-02), validés étape par étape : 2 faits, 3 services, 4 récit. */
class CasForm extends Form
{
    public string $dateFaits = '';

    public string $heureFaits = '';

    public string $lieu = '';

    public string $categorieId = '';

    public string $typeViolenceId = '';

    public string $priorite = 'normale';

    public bool $dangerImminent = false;

    /** @var array<int, string> */
    public array $services = [];

    public string $recit = '';

    public string $mesuresProtection = '';

    /** @return array<string, mixed> */
    public function reglesEtape(string $etape, bool $actifsSeulement = true): array
    {
        $actif = static fn (string $table) => $actifsSeulement
            ? Rule::exists($table, 'id')->where('actif', true)
            : Rule::exists($table, 'id');

        return match ($etape) {
            'faits' => [
                'dateFaits' => ['required', 'date_format:Y-m-d', 'before:tomorrow', 'after:1950-01-01'],
                'heureFaits' => ['nullable', 'date_format:H:i'],
                'lieu' => ['nullable', 'string', 'max:150'],
                'categorieId' => ['required', 'integer', $actif('categories_cas')],
                'typeViolenceId' => ['required', 'integer', $actif('types_violence')],
                'priorite' => ['required', Rule::enum(PrioriteCas::class)],
                'dangerImminent' => ['boolean'],
            ],
            'services' => [
                'services' => ['required', 'array', 'min:1', 'max:20'],
                'services.*' => ['integer', 'distinct', $actif('types_service')],
            ],
            'recit' => [
                'recit' => ['required', 'string', 'max:'.DeclarerCas::RECIT_MAX],
                'mesuresProtection' => ['nullable', 'string', 'max:1000'],
            ],
            default => [],
        };
    }

    /** @return array<string, string> */
    public function messagesFr(): array
    {
        return [
            'form.dateFaits.required' => 'Indiquez la date des faits.',
            'form.dateFaits.date_format' => 'Saisissez une date valide.',
            'form.dateFaits.before' => 'La date des faits ne peut pas être dans le futur.',
            'form.dateFaits.after' => 'Saisissez une date valide.',
            'form.heureFaits.date_format' => 'Saisissez une heure valide (HH:MM).',
            'form.categorieId.required' => 'Choisissez une catégorie.',
            'form.categorieId.exists' => 'Cette catégorie n\'est plus disponible.',
            'form.typeViolenceId.required' => 'Choisissez un type de violence.',
            'form.typeViolenceId.exists' => 'Ce type de violence n\'est plus disponible.',
            'form.services.required' => 'Choisissez au moins un type de service.',
            'form.services.min' => 'Choisissez au moins un type de service.',
            'form.services.*.exists' => 'Un type de service choisi n\'est plus disponible.',
            'form.recit.required' => 'Le récit est obligatoire.',
            'form.recit.max' => 'Le récit ne peut pas dépasser '.DeclarerCas::RECIT_MAX.' caractères.',
        ];
    }

    /** @return array<string, string> */
    public function attributsFr(): array
    {
        return [
            'form.dateFaits' => 'date des faits', 'form.heureFaits' => 'heure', 'form.lieu' => 'lieu', 'form.categorieId' => 'catégorie',
            'form.typeViolenceId' => 'type de violence', 'form.services' => 'services', 'form.recit' => 'récit', 'form.mesuresProtection' => 'mesures de protection',
        ];
    }

    public function normaliser(): void
    {
        $this->lieu = trim((string) preg_replace('/\s+/u', ' ', $this->lieu));
        $this->recit = trim($this->recit);
        $this->mesuresProtection = trim($this->mesuresProtection);
        $this->services = array_values(array_unique(array_map('strval', $this->services)));
    }

    public function remplirDepuis(Cas $cas): void
    {
        $this->dateFaits = $cas->date_faits->format('Y-m-d');
        $this->heureFaits = $cas->heure_faits !== null ? substr($cas->heure_faits, 0, 5) : '';
        $this->lieu = (string) $cas->lieu;
        $this->categorieId = (string) $cas->categorie_id;
        $this->typeViolenceId = (string) $cas->type_violence_id;
        $this->priorite = $cas->priorite->value;
        $this->dangerImminent = $cas->danger_imminent;
        $this->services = $cas->typesService()->pluck('types_service.id')->map(fn ($i) => (string) $i)->all();
        $this->recit = $cas->recit;
        $this->mesuresProtection = (string) $cas->mesures_protection;
    }

    /** @return array<string, mixed> */
    public function donnees(): array
    {
        return [
            'date_faits' => $this->dateFaits, 'heure_faits' => $this->heureFaits === '' ? null : $this->heureFaits,
            'lieu' => $this->lieu === '' ? null : $this->lieu,
            'categorie_id' => (int) $this->categorieId, 'type_violence_id' => (int) $this->typeViolenceId,
            'priorite' => $this->priorite, 'danger_imminent' => $this->dangerImminent,
            'recit' => $this->recit, 'mesures_protection' => $this->mesuresProtection === '' ? null : $this->mesuresProtection,
        ];
    }

    /** @return list<int> */
    public function servicesIds(): array
    {
        return array_values(array_map('intval', $this->services));
    }
}
