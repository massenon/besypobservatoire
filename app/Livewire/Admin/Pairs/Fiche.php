<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Pairs;

use App\Actions\Pairs\ChangerStatutPair;
use App\Actions\Pairs\EnregistrerFormationMineurs;
use App\Actions\Pairs\InviterPair;
use App\Actions\Pairs\ReaffecterDossiersPair;
use App\Actions\Pairs\ReinitialiserDoubleFacteurPair;
use App\Domain\Enums\StatutCas;
use App\Domain\Enums\StatutUtilisateur;
use App\Domain\Exceptions\ActionPairRefusee;
use App\Models\Cas;
use App\Models\DemandeAcces;
use App\Models\User;
use App\Models\Victime;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Activitylog\Models\Activity;

/** SCR-PAI-03 à 05 : fiche d'un pair (Profil, Victimes, Cas, Activité) avec ses actions de cycle de vie et la réaffectation. */
#[Layout('layouts.app')]
#[Title('Fiche du pair')]
class Fiche extends Component
{
    use AuthorizesRequests, WithPagination;

    private const ONGLETS = ['profil', 'victimes', 'cas', 'activite'];

    private const ACTIONS = ['suspendre', 'reactiver', 'archiver', 'restaurer', 'reaffecter', 'reinitialiser-2fa', 'valider-formation', 'retirer-formation'];

    /** Libellés français des événements du journal. */
    private const EVENEMENTS = [
        'pair.cree' => 'Compte créé',
        'pair.modifie' => 'Informations modifiées',
        'pair.invitation_envoyee' => 'Invitation envoyée',
        'pair.invitation_renvoyee' => 'Invitation renvoyée',
        'pair.suspendu' => 'Compte suspendu',
        'pair.reactive' => 'Compte réactivé',
        'pair.archive' => 'Compte archivé',
        'pair.restaure' => 'Compte restauré',
        'pair.dossiers_reaffectes' => 'Dossiers réaffectés',
        'pair.double_facteur_reinitialise' => 'Double authentification réinitialisée',
        'pair.formation_mineurs_validee' => 'Formation « mineurs » attestée',
        'pair.formation_mineurs_retiree' => 'Formation « mineurs » retirée',
        'login.succes' => 'Connexion',
        'login.echec' => 'Échec de connexion',
        'invitation.acceptee' => 'Invitation acceptée',
        'inscription.approuvee' => 'Inscription approuvée',
        'inscription.refusee' => 'Inscription refusée',
        'inscription.reautorisee' => 'Demande réautorisée',
    ];

    #[Locked]
    public string $ulid = '';

    #[Url(as: 'onglet', except: 'profil')]
    public string $onglet = 'profil';

    #[Url(as: 'statut-cas', except: '')]
    public string $filtreCas = '';

    #[Locked]
    public string $action = '';

    public string $motif = '';

    public string $cible = '';

    public string $motDePasse = '';

    public function mount(string $pair): void
    {
        $cible = $this->pair($pair);
        $this->authorize('view', $cible);
        $this->ulid = $cible->ulid;
        $this->normaliser();
    }

    public function choisirOnglet(string $onglet): void
    {
        $this->onglet = $onglet;
        $this->normaliser();
        $this->resetPage();
    }

    public function updatedFiltreCas(): void
    {
        $this->normaliser();
        $this->resetPage();
    }

    public function demander(string $action): void
    {
        abort_unless(in_array($action, self::ACTIONS, true), 422);
        $pair = $this->pair($this->ulid);
        $this->authorize($this->capacite($action), $pair);
        $this->reset('motif', 'cible', 'motDePasse');
        $this->resetValidation();
        $this->action = $action;
    }

    /**
     * Action confirmée dans une fenêtre SweetAlert2 : les valeurs saisies (motif, pair cible, mot de passe) arrivent ici,
     * puis les mêmes contrôles serveur que la fenêtre historique s'appliquent (autorisation, règles métier, mot de passe).
     *
     * @param  array<string, mixed>  $valeurs
     */
    public function executer(string $action, array $valeurs = []): void
    {
        $this->demander($action);
        $texte = static fn (string $cle): string => is_string($valeurs[$cle] ?? null) ? mb_substr(trim($valeurs[$cle]), 0, 255) : '';
        $this->motif = $texte('motif');
        $this->cible = $texte('cible');
        $this->motDePasse = is_string($valeurs['motDePasse'] ?? null) ? $valeurs['motDePasse'] : '';
        try {
            app()->call($this->confirmer(...));
        } catch (ValidationException $e) {
            $this->dispatch('toast', type: 'error', message: (string) collect($e->errors())->flatten()->first());
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            $this->dispatch('toast', type: 'error', message: (string) $this->getErrorBag()->first());
        }
        $this->annuler();
    }

    public function annuler(): void
    {
        $this->reset('action', 'motif', 'cible', 'motDePasse');
        $this->resetValidation();
    }

    public function renvoyerInvitation(InviterPair $inviter): void
    {
        $pair = $this->pair($this->ulid);
        $this->authorize('renvoyerInvitation', $pair);
        $acteur = $this->acteur();
        try {
            $inviter->handle($pair, $acteur, true);
            $this->dispatch('toast', type: 'success', message: 'Une nouvelle invitation a été envoyée. Les anciens liens ne fonctionnent plus.');
        } catch (ActionPairRefusee $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function confirmer(ChangerStatutPair $statut, ReaffecterDossiersPair $reaffecter, ReinitialiserDoubleFacteurPair $doubleFacteur, EnregistrerFormationMineurs $formation): void
    {
        if (! in_array($this->action, self::ACTIONS, true)) {
            return;
        }
        $pair = $this->pair($this->ulid);
        $this->authorize($this->capacite($this->action), $pair);
        $acteur = $this->acteur();
        $nom = $pair->nomComplet();

        try {
            switch ($this->action) {
                case 'suspendre':
                    $this->validate(['motif' => ['nullable', 'string', 'max:255']], [], ['motif' => 'motif']);
                    $statut->suspendre($pair, $acteur, $this->motif);
                    $message = "Le compte de {$nom} est suspendu.";
                    break;
                case 'reactiver':
                    $statut->reactiver($pair, $acteur);
                    $message = "Le compte de {$nom} est réactivé.";
                    break;
                case 'archiver':
                    $this->validate(['motif' => ['nullable', 'string', 'max:255']], [], ['motif' => 'motif']);
                    $statut->archiver($pair, $acteur, $this->motif);
                    $message = "Le compte de {$nom} est archivé.";
                    break;
                case 'restaurer':
                    $statut->restaurer($pair, $acteur);
                    $message = "Le compte de {$nom} est de nouveau actif.";
                    break;
                case 'reaffecter':
                    $this->validate(['cible' => ['required', 'string', 'size:26']], ['cible.required' => 'Choisissez le pair qui recevra les dossiers.'], ['cible' => 'pair cible']);
                    $destinataire = User::query()->pairs()->where('ulid', $this->cible)->first();
                    if ($destinataire === null) {
                        $this->addError('cible', 'Choisissez le pair qui recevra les dossiers.');

                        return;
                    }
                    $res = $reaffecter->handle($pair, $destinataire, $acteur);
                    $message = "{$res['victimes']} personne(s) accompagnée(s) et {$res['cas']} cas ont été confiés à {$destinataire->nomComplet()}.";
                    break;
                case 'reinitialiser-2fa':
                    if (! $this->motDePasseValide($acteur)) {
                        return;
                    }
                    $doubleFacteur->handle($pair, $acteur);
                    $message = "La double authentification de {$nom} est réinitialisée. Elle devra la reconfigurer.";
                    break;
                case 'valider-formation':
                    $formation->valider($pair, $acteur);
                    $message = "Formation « mineurs » attestée pour {$nom}.";
                    break;
                default:
                    $formation->retirer($pair, $acteur);
                    $message = "L'accès aux dossiers de mineurs est retiré à {$nom}.";
            }
        } catch (ActionPairRefusee $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
            $this->annuler();

            return;
        }

        $this->dispatch('toast', type: 'success', message: $message);
        $this->annuler();
    }

    public function render(): View
    {
        $pair = $this->pair($this->ulid);
        $this->authorize('view', $pair);
        $this->normaliser();

        $donnees = ['pair' => $pair, 'evenements' => self::EVENEMENTS, 'cibles' => collect()];
        $donnees['compteurs'] = [
            'victimes' => Victime::query()->where('pair_referent_id', $pair->id)->count(),
            'cas_ouverts' => Cas::query()->where('pair_responsable_id', $pair->id)->whereIn('statut', StatutCas::valeursNonFinales())->count(),
            'cas_total' => Cas::query()->where('pair_responsable_id', $pair->id)->count(),
        ];
        $donnees['demande'] = $pair->statut === StatutUtilisateur::EnAttente && ! $pair->invitationEnAttente()
            ? DemandeAcces::query()->where('user_id', $pair->id)->latest('id')->first() : null;

        match ($this->onglet) {
            'victimes' => $donnees['victimes'] = Victime::query()->where('pair_referent_id', $pair->id)->withCount('cas')->latest('created_at')->latest('id')->paginate(15),
            'cas' => $donnees['cas'] = Cas::query()->where('pair_responsable_id', $pair->id)->with('categorie:id,libelle')
                ->when($this->filtreCas !== '', fn ($q) => $q->where('statut', $this->filtreCas))->latest('ouvert_le')->latest('id')->paginate(15),
            'activite' => $donnees['activites'] = Activity::query()->with('causer')
                ->where(fn ($q) => $q->where(fn ($c) => $c->where('causer_type', $pair->getMorphClass())->where('causer_id', $pair->id))
                    ->orWhere(fn ($s) => $s->where('subject_type', $pair->getMorphClass())->where('subject_id', $pair->id)))
                ->latest('id')->paginate(15),
            default => null,
        };

        if ($this->onglet === 'profil') {
            $donnees['cibles'] = User::query()->pairs()->where('statut', StatutUtilisateur::Actif->value)->where('id', '!=', $pair->id)
                ->orderBy('nom')->orderBy('prenom')->limit(300)->get(['id', 'ulid', 'prenom', 'nom', 'ville']);
        }

        return view('livewire.admin.pairs.fiche', $donnees)->layout('layouts.app', ['title' => $pair->nomComplet(), 'breadcrumb' => [
            ['label' => 'Tableau de bord', 'url' => route('tableau-de-bord')],
            ['label' => 'Administration', 'url' => route('admin.tableau-de-bord')],
            ['label' => 'Pairs éducateurs', 'url' => route('admin.pairs.index')],
            ['label' => $pair->nomComplet()],
        ]]);
    }

    private function pair(string $ulid): User
    {
        return User::query()->pairs()->with('roles')->where('ulid', $ulid)->firstOrFail();
    }

    private function acteur(): User
    {
        $acteur = auth()->user();
        abort_if($acteur === null, 401);

        return $acteur;
    }

    private function capacite(string $action): string
    {
        return match ($action) {
            'suspendre' => 'suspendre',
            'reactiver' => 'reactiver',
            'archiver' => 'archiver',
            'restaurer' => 'restaurer',
            'reaffecter' => 'reaffecter',
            'reinitialiser-2fa' => 'reinitialiserDoubleFacteur',
            default => 'gererFormation',
        };
    }

    /** Action sensible : le mot de passe de l'administrateur est redemandé (limité à 5 essais par 15 minutes). */
    private function motDePasseValide(User $acteur): bool
    {
        $this->resetErrorBag('motDePasse');
        $cle = 'confirmation-2fa:'.$acteur->id;
        if (RateLimiter::tooManyAttempts($cle, 5)) {
            $this->addError('motDePasse', 'Trop d\'essais. Réessayez dans quelques minutes.');

            return false;
        }
        if ($this->motDePasse === '' || ! Hash::check($this->motDePasse, (string) $acteur->password)) {
            RateLimiter::hit($cle, 900);
            $this->addError('motDePasse', 'Mot de passe incorrect.');

            return false;
        }
        RateLimiter::clear($cle);

        return true;
    }

    private function normaliser(): void
    {
        if (! in_array($this->onglet, self::ONGLETS, true)) {
            $this->onglet = 'profil';
        }
        if ($this->filtreCas !== '' && StatutCas::tryFrom($this->filtreCas) === null) {
            $this->filtreCas = '';
        }
    }
}
