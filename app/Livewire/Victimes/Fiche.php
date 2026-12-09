<?php

declare(strict_types=1);

namespace App\Livewire\Victimes;

use App\Actions\Victimes\ChangerReferentVictime;
use App\Actions\Victimes\GererConsentement;
use App\Actions\Victimes\GererPiecesJointes;
use App\Actions\Victimes\SupprimerVictime;
use App\Domain\Enums\MoyenRecueil;
use App\Domain\Enums\StatutUtilisateur;
use App\Domain\Enums\TypePieceJointe;
use App\Domain\Exceptions\ActionPairRefusee;
use App\Domain\Exceptions\ActionVictimeRefusee;
use App\Domain\Exceptions\FichierRefuse;
use App\Models\PieceJointe;
use App\Models\User;
use App\Models\Victime;
use App\Services\Journal\Journal;
use App\Services\Parametres\Parametres;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Spatie\Activitylog\Models\Activity;

/**
 * SCR-VIC-03 : fiche d'une victime (Résumé, Cas, Consentements, Pièces jointes, Historique). L'ouverture est journalisée (RG-040).
 * Hors périmètre ou mineur sans habilitation : 404. Chaque action revérifie l'autorisation sur la fiche relue en base.
 */
#[Layout('layouts.app')]
#[Title('Fiche')]
class Fiche extends Component
{
    use AuthorizesRequests, WithFileUploads, WithPagination;

    private const ONGLETS = ['resume', 'cas', 'consentements', 'pieces', 'historique'];

    private const EVENEMENTS = [
        'victime.creee' => 'Fiche créée',
        'victime.modifiee' => 'Fiche modifiée',
        'victime.consultee' => 'Fiche consultée',
        'victime.supprimee' => 'Fiche supprimée',
        'victime.restauree' => 'Fiche restaurée',
        'victime.referent_change' => 'Pair référent changé',
        'victime.consentement_recueilli' => 'Consentement recueilli',
        'victime.consentement_retire' => 'Consentement retiré',
        'victime.piece_ajoutee' => 'Pièce jointe ajoutée',
        'victime.piece_retiree' => 'Pièce jointe retirée',
        'piece.telechargee' => 'Pièce jointe téléchargée',
        'piece.telechargee_mineur' => 'Pièce téléchargée (dossier de mineur)',
    ];

    #[Locked]
    public string $zone = 'pair';

    #[Locked]
    public string $ulid = '';

    #[Url(as: 'onglet', except: 'resume')]
    public string $onglet = 'resume';

    public ?TemporaryUploadedFile $fichier = null;

    public string $typePiece = 'document';

    public string $moyen = '';

    public bool $partage = false;

    public bool $sensibles = false;

    #[Locked]
    public bool $dialogueConsentement = false;

    public function mount(string $victime): void
    {
        $this->zone = $this->acteur()->estAdmin() ? 'admin' : 'pair';
        $cible = $this->victime($victime);
        $this->authorize('view', $cible);
        $this->ulid = $cible->ulid;
        $this->normaliser();
        Journal::gestion('acces', 'victime.consultee', $this->acteur(), $cible, $cible->estMineur() ? ['mineur' => true] : []);
    }

    public function choisirOnglet(string $onglet): void
    {
        $this->onglet = $onglet;
        $this->normaliser();
        $this->resetPage();
    }

    /**
     * Point d'entrée unique des actions confirmées par une fenêtre SweetAlert2 (les valeurs saisies viennent de la fenêtre).
     *
     * @param  array<string, mixed>  $valeurs
     */
    public function executer(string $action, array $valeurs = []): void
    {
        $acteur = $this->acteur();
        $victime = $this->victime($this->ulid);
        $texte = static fn (string $cle): string => is_string($valeurs[$cle] ?? null) ? mb_substr(trim($valeurs[$cle]), 0, 255) : '';

        try {
            match ($action) {
                'supprimer' => $this->supprimer($victime, $acteur, $texte('motif'), $texte('mot'), (string) ($valeurs['motDePasse'] ?? '')),
                'restaurer' => $this->restaurer($victime, $acteur),
                'changer-referent' => $this->changerReferent($victime, $acteur, $texte('cible')),
                'retirer-consentement' => $this->retirerConsentement($victime, $acteur),
                default => abort(422),
            };
        } catch (ActionVictimeRefusee|ActionPairRefusee|FichierRefuse $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function ouvrirConsentement(): void
    {
        $victime = $this->victime($this->ulid);
        $this->authorize('gererConsentement', $victime);
        $this->reset('moyen', 'partage', 'sensibles');
        $this->resetValidation();
        $this->dialogueConsentement = true;
    }

    public function fermerConsentement(): void
    {
        $this->dialogueConsentement = false;
        $this->resetValidation();
    }

    public function recueillirConsentement(GererConsentement $action): void
    {
        $victime = $this->victime($this->ulid);
        $this->authorize('gererConsentement', $victime);
        $this->validate(['moyen' => ['required', Rule::enum(MoyenRecueil::class)], 'partage' => ['boolean'], 'sensibles' => ['boolean']], ['moyen.required' => 'Indiquez comment le consentement a été recueilli.'], ['moyen' => 'moyen de recueil']);
        try {
            $action->recueillir($victime, MoyenRecueil::from($this->moyen), $this->partage, $this->sensibles, $this->acteur());
        } catch (ActionVictimeRefusee $e) {
            $this->addError('moyen', $e->getMessage());

            return;
        }
        $this->dialogueConsentement = false;
        $this->dispatch('toast', type: 'success', message: 'Consentement enregistré.');
    }

    public function ajouterPiece(GererPiecesJointes $action): void
    {
        $victime = $this->victime($this->ulid);
        $this->authorize('gererPieces', $victime);
        $this->validate([
            'fichier' => ['required', 'file', 'max:5120'],
            'typePiece' => ['required', Rule::enum(TypePieceJointe::class)],
        ], ['fichier.required' => 'Choisissez un fichier.', 'fichier.max' => 'Ce fichier dépasse 5 Mo.'], ['fichier' => 'fichier']);
        try {
            $action->ajouter($victime, $this->fichier instanceof UploadedFile ? $this->fichier : throw FichierRefuse::illisible(), TypePieceJointe::from($this->typePiece), $this->acteur());
        } catch (ActionVictimeRefusee|FichierRefuse $e) {
            $this->addError('fichier', $e->getMessage());

            return;
        }
        $this->reset('fichier');
        $this->dispatch('toast', type: 'success', message: 'Pièce jointe ajoutée.');
    }

    public function render(): View
    {
        $acteur = $this->acteur();
        $victime = $this->victime($this->ulid);
        $this->authorize('view', $victime);
        $this->normaliser();

        $dernierConsentement = $victime->consentements()->reorder()->with('texte:id,version')->latest('recueilli_le')->latest('id')->first();
        $donnees = [
            'victime' => $victime, 'zone' => $this->zone, 'evenements' => self::EVENEMENTS, 'estAdmin' => $acteur->estAdmin(),
            'supprimee' => $victime->trashed(), 'dernierConsentement' => $dernierConsentement,
            'nbCas' => $victime->cas()->count(),
            'voirSensibles' => $acteur->can('viewDonneesSensibles', $victime) && $dernierConsentement?->donnees_sensibles_autorise === true,
            'moyens' => MoyenRecueil::cases(), 'pairs' => collect(),
            'photosAutorisees' => app(Parametres::class)->booleen('securite.photos_autorisees') && ! $victime->estMineur(),
        ];
        $donnees['dernierSuivi'] = $victime->cas()->max('derniere_activite_le');

        match ($this->onglet) {
            'cas' => $donnees['cas'] = $victime->cas()->with('categorie:id,libelle', 'typeViolence:id,libelle')->latest('ouvert_le')->latest('id')->paginate(15),
            'consentements' => $donnees['consentements'] = $victime->consentements()->reorder()->with('texte:id,version', 'recueilliPar:id,prenom,nom')->latest('recueilli_le')->latest('id')->get(),
            'pieces' => $donnees['pieces'] = $victime->piecesJointes()->with('ajoutePar:id,prenom,nom')->latest('id')->get(),
            'historique' => $donnees['activites'] = Activity::query()->with('causer')
                ->where('subject_type', $victime->getMorphClass())->where('subject_id', $victime->id)
                ->when(! $acteur->estAdmin(), fn ($q) => $q->whereNotIn('event', ['victime.consultee', 'piece.telechargee', 'piece.telechargee_mineur']))
                ->latest('id')->paginate(15),
            default => null,
        };

        if ($acteur->can('reaffecter', $victime)) {
            $donnees['pairs'] = User::query()->pairs()->where('statut', StatutUtilisateur::Actif->value)->where('id', '!=', $victime->pair_referent_id)
                ->orderBy('nom')->orderBy('prenom')->limit(300)->get(['id', 'ulid', 'prenom', 'nom', 'ville']);
        }

        return view('livewire.victimes.fiche', $donnees)->layout('layouts.app', ['title' => 'Fiche '.$victime->code, 'breadcrumb' => [
            ['label' => 'Tableau de bord', 'url' => route('tableau-de-bord')],
            ['label' => $this->zone === 'admin' ? 'Victimes' : 'Mes victimes', 'url' => route($this->zone.'.victimes.index')],
            ['label' => $victime->code],
        ]]);
    }

    private function supprimer(Victime $victime, User $acteur, string $motif, string $mot, string $motDePasse): void
    {
        $this->authorize('delete', $victime);
        if ($motif === '') {
            throw ActionVictimeRefusee::motifObligatoire();
        }
        if (mb_strtoupper($mot) !== mb_strtoupper($victime->code)) {
            throw new ActionVictimeRefusee('Le code saisi ne correspond pas : la fiche n\'a pas été supprimée.');
        }
        $this->exigerMotDePasse($acteur, $motDePasse);
        app(SupprimerVictime::class)->supprimer($victime, $motif, $acteur);
        session()->flash('toast', ['type' => 'success', 'message' => 'Fiche supprimée. Elle reste restaurable depuis la corbeille.']);
        $this->redirectRoute($this->zone.'.victimes.index', navigate: true);
    }

    private function restaurer(Victime $victime, User $acteur): void
    {
        $this->authorize('restore', $victime);
        app(SupprimerVictime::class)->restaurer($victime, $acteur);
        $this->dispatch('toast', type: 'success', message: 'Fiche restaurée.');
    }

    private function changerReferent(Victime $victime, User $acteur, string $cible): void
    {
        $this->authorize('reaffecter', $victime);
        $pair = User::query()->pairs()->where('ulid', $cible)->first();
        if ($pair === null) {
            throw ActionPairRefusee::cibleInvalide();
        }
        app(ChangerReferentVictime::class)->handle($victime, $pair, $acteur);
        $this->dispatch('toast', type: 'success', message: "Le pair référent est maintenant {$pair->nomComplet()}.");
    }

    private function retirerConsentement(Victime $victime, User $acteur): void
    {
        $this->authorize('gererConsentement', $victime);
        app(GererConsentement::class)->retirer($victime, $acteur);
        $this->dispatch('toast', type: 'success', message: 'Consentement retiré. Un administrateur en est informé.');
    }

    /** @param array<string, mixed> $valeurs */
    public function retirerPieceConfirmee(string $ulid, array $valeurs = []): void
    {
        $acteur = $this->acteur();
        $victime = $this->victime($this->ulid);
        $this->authorize('gererPieces', $victime);
        $piece = $victime->piecesJointes()->where('ulid', $ulid)->first();
        if (! $piece instanceof PieceJointe) {
            abort(404);
        }
        app(GererPiecesJointes::class)->retirer($piece, $acteur);
        $this->dispatch('toast', type: 'success', message: 'Pièce jointe retirée.');
    }

    /** Action critique (niveau 3) : le mot de passe est redemandé, 5 essais par 15 minutes. */
    private function exigerMotDePasse(User $acteur, string $motDePasse): void
    {
        $cle = 'confirmation-suppression:'.$acteur->id;
        if (RateLimiter::tooManyAttempts($cle, 5)) {
            throw new ActionVictimeRefusee('Trop d\'essais. Réessayez dans quelques minutes.');
        }
        if ($motDePasse === '' || ! Hash::check($motDePasse, (string) $acteur->password)) {
            RateLimiter::hit($cle, 900);
            throw new ActionVictimeRefusee('Mot de passe incorrect : la fiche n\'a pas été supprimée.');
        }
        RateLimiter::clear($cle);
    }

    private function victime(string $ulid): Victime
    {
        $acteur = $this->acteur();
        $victime = Victime::withTrashed()->visiblePar($acteur)->where('ulid', $ulid)->firstOrFail();
        abort_if($victime->trashed() && ! $acteur->can('restore', $victime), 404);

        return $victime;
    }

    private function normaliser(): void
    {
        if (! in_array($this->onglet, self::ONGLETS, true)) {
            $this->onglet = 'resume';
        }
        if (! in_array($this->typePiece, ['document', 'photo'], true)) {
            $this->typePiece = 'document';
        }
    }

    private function acteur(): User
    {
        $acteur = auth()->user();
        abort_if($acteur === null, 401);

        return $acteur;
    }
}
