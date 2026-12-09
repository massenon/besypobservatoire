<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Parametres;

use App\Actions\Parametres\PublierTexteConsentement;
use App\Domain\Enums\TypeParametre;
use App\Domain\Enums\TypeTexteConsentement;
use App\Models\Parametre;
use App\Models\TexteConsentement;
use App\Services\Journal\Journal;
use App\Services\Parametres\Parametres;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Onglet « Conformité » (FRS §11) : textes de consentement versionnés, durées de rétention, mentions légales, contact droits.
 * Rétention : vide = conservation illimitée (décision client, ADR-012) ; aucune purge automatique n'existe.
 */
class Conformite extends Component
{
    use AuthorizesRequests;

    public string $retentionVictimes = '';

    public string $retentionMessages = '';

    public string $retentionJournal = '';

    public string $editeur = '';

    public string $hebergeur = '';

    public string $dpo = '';

    public string $contactDroits = '';

    public string $typeTexte = 'standard';

    public string $versionTexte = '';

    public string $contenuTexte = '';

    public function mount(Parametres $p): void
    {
        $this->authorize('viewAny', Parametre::class);
        $this->retentionVictimes = (string) $p->entier('retention.victimes_mois');
        $this->retentionMessages = (string) $p->entier('retention.messages_mois');
        $this->retentionJournal = (string) $p->entier('retention.journal_acces_mois');
        $this->editeur = (string) $p->texte('conformite.editeur', '');
        $this->hebergeur = (string) $p->texte('conformite.hebergeur', '');
        $this->dpo = (string) $p->texte('conformite.dpo', '');
        $this->contactDroits = (string) $p->texte('conformite.contact_droits', '');
    }

    public function enregistrer(Parametres $p): void
    {
        $this->authorize('update', Parametre::class);
        $this->validate([
            'retentionVictimes' => ['nullable', 'integer', 'between:6,600'],
            'retentionMessages' => ['nullable', 'integer', 'between:6,600'],
            'retentionJournal' => ['nullable', 'integer', 'between:6,600'],
            'editeur' => ['nullable', 'string', 'max:190'],
            'hebergeur' => ['nullable', 'string', 'max:190'],
            'dpo' => ['nullable', 'string', 'max:190'],
            'contactDroits' => ['nullable', 'email:rfc', 'max:190'],
        ], ['between' => 'La durée doit être comprise entre :min et :max mois, ou laissée vide (conservation illimitée).'], [
            'retentionVictimes' => 'durée de conservation des victimes', 'retentionMessages' => 'durée de conservation des messages',
            'retentionJournal' => 'durée de conservation du journal d\'accès', 'contactDroits' => 'contact pour les droits',
        ]);
        $acteur = auth()->user();
        $parId = $acteur?->id;
        $valeurs = [
            ['retention.victimes_mois', 'retention', $this->retentionVictimes, TypeParametre::Entier],
            ['retention.messages_mois', 'retention', $this->retentionMessages, TypeParametre::Entier],
            ['retention.journal_acces_mois', 'retention', $this->retentionJournal, TypeParametre::Entier],
            ['conformite.editeur', 'conformite', $this->editeur, TypeParametre::Texte],
            ['conformite.hebergeur', 'conformite', $this->hebergeur, TypeParametre::Texte],
            ['conformite.dpo', 'conformite', $this->dpo, TypeParametre::Texte],
            ['conformite.contact_droits', 'conformite', $this->contactDroits, TypeParametre::Texte],
        ];
        foreach ($valeurs as [$cle, $groupe, $valeur, $type]) {
            $p->definir($cle, $groupe, trim((string) $valeur) === '' ? null : trim((string) $valeur), $type, $parId);
        }
        Journal::gestion('parametres', 'parametres.conformite_modifies', $acteur, null, ['cles' => array_column($valeurs, 0)]);
        $this->dispatch('toast', type: 'success', message: 'Les modifications ont été enregistrées.');
    }

    public function publier(PublierTexteConsentement $publier): void
    {
        $this->authorize('update', Parametre::class);
        $this->versionTexte = trim($this->versionTexte);
        $this->validate([
            'typeTexte' => ['required', Rule::in(['standard', 'mineur'])],
            'versionTexte' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9._\-]+$/', Rule::unique('textes_consentement', 'version')],
            'contenuTexte' => ['required', 'string', 'min:40', 'max:5000'],
        ], [
            'versionTexte.unique' => 'Cette version existe déjà : choisissez un autre libellé de version.',
            'versionTexte.regex' => 'Utilisez seulement des lettres, chiffres, points, tirets et soulignés.',
            'contenuTexte.min' => 'Le texte est trop court pour valoir consentement (40 caractères minimum).',
        ], ['versionTexte' => 'version', 'contenuTexte' => 'texte', 'typeTexte' => 'type']);

        $acteur = auth()->user();
        abort_if($acteur === null, 401);
        $publier->handle(TypeTexteConsentement::from($this->typeTexte), $this->versionTexte, trim($this->contenuTexte), $acteur);
        $this->reset('versionTexte', 'contenuTexte');
        $this->dispatch('toast', type: 'success', message: 'Nouvelle version publiée. Les consentements déjà recueillis ne changent pas.');
    }

    public function render(): View
    {
        return view('livewire.admin.parametres.conformite', [
            'peutModifier' => (bool) auth()->user()?->can('update', Parametre::class),
            'textes' => TexteConsentement::query()->whereIn('type', ['standard', 'mineur'])->latest('publie_le')->latest('id')->limit(20)->get(),
        ]);
    }
}
