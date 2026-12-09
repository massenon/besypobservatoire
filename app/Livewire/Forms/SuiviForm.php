<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use App\Actions\Cas\JustifierSansConsentement;
use App\Actions\Suivi\AjouterSuivi;
use App\Domain\Enums\StatutCas;
use Illuminate\Validation\Rule;
use Livewire\Form;

/** Champs du dialogue « Ajouter un suivi » (SCR-CAS-04). Au moins l'action ou le suivi (vérifié aussi par l'Action). */
class SuiviForm extends Form
{
    public string $dateSuivi = '';

    public string $qualification = '';

    public string $actionMenee = '';

    public string $observations = '';

    public string $nouveauStatut = '';

    /** Justification d'un suivi sans consentement actif (D-46). */
    public string $derogMotif = '';

    public string $derogCommentaire = '';

    /** @return array<string, mixed> */
    public function regles(): array
    {
        return [
            'dateSuivi' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'qualification' => ['nullable', 'string', 'max:'.AjouterSuivi::QUALIFICATION_MAX],
            'actionMenee' => ['nullable', 'string', 'max:'.AjouterSuivi::TEXTE_MAX],
            'observations' => ['nullable', 'string', 'max:'.AjouterSuivi::TEXTE_MAX],
            'nouveauStatut' => ['nullable', Rule::enum(StatutCas::class)],
            'derogMotif' => ['nullable', 'integer'],
            'derogCommentaire' => ['nullable', 'string', 'max:'.JustifierSansConsentement::COMMENTAIRE_MAX],
        ];
    }

    public function vider(): void
    {
        $this->reset();
        $this->dateSuivi = now()->format('Y-m-d\TH:i');
    }

    /** @return array{date_suivi: ?string, qualification: ?string, action: ?string, suivi: ?string, statut: ?StatutCas, derogation: ?array{motif_id: int, commentaire: string}} */
    public function donnees(): array
    {
        return [
            'date_suivi' => $this->dateSuivi === '' ? null : $this->dateSuivi,
            'qualification' => $this->qualification === '' ? null : $this->qualification,
            'action' => $this->actionMenee === '' ? null : $this->actionMenee,
            'suivi' => $this->observations === '' ? null : $this->observations,
            'statut' => StatutCas::tryFrom($this->nouveauStatut),
            'derogation' => ($this->derogMotif === '' && trim($this->derogCommentaire) === '') ? null : ['motif_id' => (int) $this->derogMotif, 'commentaire' => $this->derogCommentaire],
        ];
    }
}
