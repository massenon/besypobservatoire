<?php

declare(strict_types=1);

namespace App\Livewire\Victimes;

use App\Actions\Victimes\DetecterDoublonVictime;
use App\Actions\Victimes\EnregistrerVictime;
use App\Actions\Victimes\ModifierVictime;
use App\Domain\Enums\Genre;
use App\Domain\Enums\MoyenRecueil;
use App\Domain\Enums\SituationMatrimoniale;
use App\Domain\Enums\StatutUtilisateur;
use App\Domain\Enums\TrancheAge;
use App\Domain\Enums\TypeTexteConsentement;
use App\Domain\Exceptions\ActionVictimeRefusee;
use App\Domain\Exceptions\FichierRefuse;
use App\Livewire\Forms\VictimeForm;
use App\Models\TexteConsentement;
use App\Models\User;
use App\Models\Victime;
use App\Services\Parametres\Parametres;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * SCR-VIC-02 : enregistrement (5 étapes : identité, contact, consentement, pièces, récapitulatif) et modification (2 étapes).
 * Le consentement n'est jamais pré-coché ; sans lui rien n'est enregistré (RG-015). Hors périmètre : 404.
 */
#[Layout('layouts.app')]
#[Title('Personne accompagnée')]
class Formulaire extends Component
{
    use AuthorizesRequests, WithFileUploads;

    public VictimeForm $form;

    #[Locked]
    public string $zone = 'pair';

    #[Locked]
    public ?string $ulid = null;

    public int $step = 1;

    public bool $consent = false;

    public bool $sensibles = false;

    public bool $partage = false;

    public string $moyen = '';

    public string $referent = '';

    public ?TemporaryUploadedFile $photo = null;

    /** @var array<int, TemporaryUploadedFile> */
    public array $documents = [];

    public function mount(?string $victime = null): void
    {
        $this->zone = $this->acteur()->estAdmin() ? 'admin' : 'pair';
        if ($victime === null) {
            $this->authorize('create', Victime::class);

            return;
        }
        $cible = $this->trouver($victime);
        $this->authorize('update', $cible);
        $this->ulid = $cible->ulid;
        $this->form->remplirDepuis($cible);
        $dernier = $cible->consentements()->reorder()->latest('recueilli_le')->latest('id')->first();
        $this->sensibles = $dernier !== null && $dernier->accorde && $dernier->donnees_sensibles_autorise && ! $cible->estMineur();
    }

    public function suivant(): void
    {
        $this->valider($this->step);
        $max = $this->ulid === null ? 5 : 2;
        if ($this->step < $max) {
            $this->step++;
        }
        $this->dispatch('etape-changee');
    }

    public function precedent(): void
    {
        $this->step = max(1, $this->step - 1);
        $this->dispatch('etape-changee');
    }

    public function aller(int $etape): void
    {
        // Retour vers une étape déjà validée seulement.
        if ($etape >= 1 && $etape < $this->step) {
            $this->step = $etape;
        }
    }

    public function enregistrer(EnregistrerVictime $creer, ModifierVictime $modifier): void
    {
        $acteur = $this->acteur();
        $this->form->normaliser();

        if ($this->ulid !== null) {
            $cible = $this->trouver($this->ulid);
            $this->authorize('update', $cible);
            $this->valider(1);
            $this->valider(2);
            try {
                $modifier->handle($cible, $this->form->donnees($this->sensibles), $acteur);
            } catch (ActionVictimeRefusee $e) {
                $this->addError('general', $e->getMessage());

                return;
            }
            session()->flash('toast', ['type' => 'success', 'message' => 'Modifications enregistrées.']);
            $this->redirectRoute($this->zone.'.victimes.show', ['victime' => $cible->ulid], navigate: true);

            return;
        }

        $this->authorize('create', Victime::class);
        $this->valider(1);
        $this->valider(2);
        $this->valider(3);
        $this->valider(4);

        $referent = $acteur;
        if ($acteur->estAdmin()) {
            $this->validate(['referent' => ['required', 'string', 'size:26']], ['referent.required' => 'Choisissez le pair référent.'], ['referent' => 'pair référent']);
            $referent = User::query()->pairs()->where('statut', StatutUtilisateur::Actif->value)->where('ulid', $this->referent)->first();
            if ($referent === null) {
                $this->addError('referent', 'Choisissez le pair référent.');
                $this->step = 3;

                return;
            }
        }

        try {
            $victime = $creer->handle(
                $this->form->donnees($this->sensibles),
                ['accorde' => $this->consent, 'moyen' => MoyenRecueil::from($this->moyen), 'partage' => $this->partage, 'sensibles' => $this->sensibles],
                $acteur,
                $referent,
                $this->photo,
                array_values($this->documents),
            );
        } catch (ActionVictimeRefusee|FichierRefuse $e) {
            $this->addError('general', $e->getMessage());

            return;
        }

        session()->flash('toast', ['type' => 'success', 'message' => "Personne enregistrée sous le code {$victime->code}."]);
        $this->redirectRoute($this->zone.'.victimes.show', ['victime' => $victime->ulid], navigate: true);
    }

    public function retirerPhoto(): void
    {
        $this->photo = null;
    }

    public function retirerDocument(int $index): void
    {
        unset($this->documents[$index]);
        $this->documents = array_values($this->documents);
    }

    public function render(): View
    {
        $acteur = $this->acteur();
        $edition = $this->ulid !== null;
        $tranche = $this->form->trancheRetenue();
        $mineur = $tranche->estMineur();
        $parametres = app(Parametres::class);

        $donnees = [
            'edition' => $edition, 'mineur' => $mineur, 'tranche' => $tranche,
            'maxEtape' => $edition ? 2 : 5,
            'genres' => Genre::cases(), 'situations' => SituationMatrimoniale::cases(), 'tranches' => TrancheAge::cases(), 'moyens' => MoyenRecueil::cases(),
            'photosAutorisees' => $parametres->booleen('securite.photos_autorisees') && ! $mineur,
            'peutMineurs' => Victime::peutConsulterMineurs($acteur),
            'texte' => null, 'doublons' => ['visibles' => collect(), 'masques' => 0], 'pairs' => collect(),
        ];

        if (! $edition && $this->step >= 3) {
            $donnees['texte'] = TexteConsentement::query()->actifPour($mineur ? TypeTexteConsentement::Mineur : TypeTexteConsentement::Standard)->first();
            $donnees['doublons'] = app(DetecterDoublonVictime::class)->handle(
                $this->form->telephone !== '' ? $this->form->telephone : null,
                $this->form->email !== '' ? $this->form->email : null,
                $acteur,
            );
            if ($acteur->estAdmin()) {
                $donnees['pairs'] = User::query()->pairs()->where('statut', StatutUtilisateur::Actif->value)->orderBy('nom')->orderBy('prenom')->limit(300)->get(['id', 'ulid', 'prenom', 'nom', 'ville']);
            }
        } elseif ($edition && $this->step === 2) {
            $cible = $this->trouver((string) $this->ulid);
            $donnees['doublons'] = app(DetecterDoublonVictime::class)->handle(
                $this->form->telephone !== '' ? $this->form->telephone : null,
                $this->form->email !== '' ? $this->form->email : null,
                $acteur,
                $cible,
            );
        }

        $index = route($this->zone.'.victimes.index');

        return view('livewire.victimes.formulaire', $donnees)->layout('layouts.app', [
            'title' => $edition ? 'Modifier une personne' : 'Enregistrer une personne',
            'breadcrumb' => [
                ['label' => 'Tableau de bord', 'url' => route('tableau-de-bord')],
                ['label' => $this->zone === 'admin' ? 'Victimes' : 'Mes victimes', 'url' => $index],
                ['label' => $edition ? 'Modifier' : 'Enregistrer'],
            ],
        ]);
    }

    private function valider(int $etape): void
    {
        $this->form->normaliser();
        if ($etape === 1 || $etape === 2) {
            $regles = collect($this->form->reglesEtape($etape))->mapWithKeys(fn ($r, $k) => ['form.'.$k => $r])->all();
            $attributs = collect(['prenom' => 'prénom', 'nom' => 'nom', 'dateNaissance' => 'date de naissance', 'telephone' => 'téléphone', 'email' => 'adresse e-mail', 'trancheAge' => 'tranche d\'âge', 'situation' => 'situation matrimoniale', 'repTelephone' => 'téléphone du représentant'])
                ->mapWithKeys(fn ($v, $k) => ['form.'.$k => $v])->all();
            $this->validate($regles, [
                'form.telephone.regex' => 'Saisissez le numéro au format international, par exemple +22997000000.',
                'form.repTelephone.regex' => 'Saisissez le numéro au format international, par exemple +22997000000.',
                'form.dateNaissance.before' => 'La date de naissance doit être passée.',
                'form.dateNaissance.date_format' => 'Saisissez une date valide.',
                'form.prenom.regex' => 'Le prénom contient des caractères non autorisés.',
                'form.nom.regex' => 'Le nom contient des caractères non autorisés.',
            ], $attributs);
            if ($etape === 1 && $this->form->trancheRetenue()->estMineur() && ! Victime::peutConsulterMineurs($this->acteur())) {
                throw ValidationException::withMessages(['form.dateNaissance' => ActionVictimeRefusee::mineurNonHabilite()->getMessage()]);
            }
            if ($etape === 2) {
                $this->controlerRepresentant();
            }
        } elseif ($etape === 3) {
            $this->validate([
                'consent' => ['accepted'],
                'moyen' => ['required', Rule::enum(MoyenRecueil::class)],
                'partage' => ['boolean'],
                'sensibles' => ['boolean'],
            ], ['consent.accepted' => 'Le consentement est obligatoire pour enregistrer cette personne.', 'moyen.required' => 'Indiquez comment le consentement a été recueilli.'], ['moyen' => 'moyen de recueil']);
        } elseif ($etape === 4) {
            $this->validate([
                'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
                'documents' => ['array', 'max:5'],
                'documents.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            ], ['photo.max' => 'Cette photo dépasse 5 Mo.', 'documents.*.max' => 'Un document dépasse 5 Mo.', 'photo.mimes' => 'Formats acceptés : JPEG, PNG, WebP.', 'documents.*.mimes' => 'Formats acceptés : JPEG, PNG, WebP et PDF.', 'documents.max' => 'Cinq documents au maximum à la création.']);
        }
    }

    /** Pour un mineur, le consentement est celui du représentant légal : son nom et son lien sont obligatoires (PROPOSITION_MINEURS §2). */
    private function controlerRepresentant(): void
    {
        if (! $this->form->trancheRetenue()->estMineur()) {
            return;
        }
        $erreurs = [];
        if ($this->form->repNom === '') {
            $erreurs['form.repNom'] = 'Le nom du représentant légal ou de l\'autorité compétente est obligatoire pour une personne mineure.';
        }
        if ($this->form->repLien === '') {
            $erreurs['form.repLien'] = 'Indiquez le lien avec la personne (parent, tuteur, autorité…).';
        }
        if ($erreurs !== []) {
            throw ValidationException::withMessages($erreurs);
        }
    }

    private function trouver(string $ulid): Victime
    {
        return Victime::query()->visiblePar($this->acteur())->where('ulid', $ulid)->firstOrFail();
    }

    private function acteur(): User
    {
        $acteur = auth()->user();
        abort_if($acteur === null, 401);

        return $acteur;
    }
}
