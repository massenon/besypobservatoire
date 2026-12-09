<?php

declare(strict_types=1);

namespace App\Livewire\Cas;

use App\Actions\Cas\AttribuerCas;
use App\Actions\Cas\ChangerStatutCas;
use App\Actions\Cas\EnregistrerSignalement;
use App\Actions\Cas\GererPiecesCas;
use App\Actions\Cas\RouvrirCas;
use App\Actions\Cas\SupprimerCas;
use App\Actions\Suivi\AjouterSuivi;
use App\Actions\Suivi\MasquerSuivi;
use App\Domain\Enums\StatutCas;
use App\Domain\Enums\StatutUtilisateur;
use App\Domain\Enums\TrancheAge;
use App\Domain\Exceptions\ActionCasRefusee;
use App\Domain\Exceptions\FichierRefuse;
use App\Domain\Rules\TransitionsStatutCas;
use App\Livewire\Forms\SuiviForm;
use App\Models\Cas;
use App\Models\MotifSansConsentement;
use App\Models\PieceJointe;
use App\Models\SuiviCas;
use App\Models\User;
use App\Services\Journal\Journal;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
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
 * SCR-CAS-03 et SCR-CAS-04 : fiche d'un cas (Résumé, Suivi, Victime, Pièces jointes, Historique) et ajout de suivi.
 * Hors périmètre ou mineur sans habilitation : 404 (jamais 403). Chaque action relit le cas sous le périmètre de l'utilisateur,
 * puis passe par une Action qui revérifie la Policy. L'ouverture de la fiche et l'affichage du récit sont journalisés.
 */
#[Layout('layouts.app')]
#[Title('Cas')]
class Fiche extends Component
{
    use AuthorizesRequests, WithFileUploads, WithPagination;

    private const ONGLETS = ['resume', 'suivi', 'messages', 'victime', 'pieces', 'historique'];

    private const EVENEMENTS = [
        'cas.declare' => 'Cas déclaré',
        'cas.modifie' => 'Cas modifié',
        'cas.consultee' => 'Fiche consultée',
        'cas.recit_consulte' => 'Récit consulté',
        'cas.statut_change' => 'Statut changé',
        'cas.suivi_ajoute' => 'Suivi ajouté',
        'cas.suivi_rectifie' => 'Suivi rectificatif ajouté',
        'cas.suivi_masque' => 'Suivi masqué',
        'cas.suivi_retabli' => 'Suivi rétabli',
        'cas.attribue' => 'Cas attribué à un autre pair',
        'cas.derogation_consentement' => 'Enregistrement sans consentement actif',
        'cas.supprime' => 'Cas supprimé',
        'cas.restaure' => 'Cas restauré',
        'cas.piece_ajoutee' => 'Pièce jointe ajoutée',
        'cas.piece_retiree' => 'Pièce jointe retirée',
        'cas.signalement_enregistre' => 'Signalement enregistré',
        'piece.telechargee' => 'Pièce jointe téléchargée',
        'piece.telechargee_mineur' => 'Pièce téléchargée (dossier de mineur)',
    ];

    private const EVENEMENTS_ACCES = ['cas.consultee', 'cas.recit_consulte', 'piece.telechargee', 'piece.telechargee_mineur'];

    /** Suggestions de qualification d'un suivi (texte libre accepté). */
    public const QUALIFICATIONS = ['Écoute', 'Conseil', 'Orientation', 'Accompagnement', 'Visite', 'Appel téléphonique', 'Relance'];

    #[Locked]
    public string $zone = 'pair';

    #[Locked]
    public string $ulid = '';

    #[Url(as: 'onglet', except: 'resume')]
    public string $onglet = 'resume';

    /** Le récit n'est déchiffré pour l'affichage qu'après un clic journalisé. */
    #[Locked]
    public bool $recitVisible = false;

    #[Locked]
    public bool $dialogueSuivi = false;

    #[Locked]
    public ?string $rectifieUlid = null;

    #[Locked]
    public bool $dialogueSignalement = false;

    public SuiviForm $suivi;

    public string $sigDate = '';

    public string $sigAutorite = '';

    public string $sigReference = '';

    public ?TemporaryUploadedFile $fichier = null;

    public function mount(string $cas): void
    {
        $acteur = $this->acteur();
        $this->zone = $acteur->estAdmin() ? 'admin' : 'pair';
        $cible = $this->cas($cas);
        $this->authorize('view', $cible);
        $this->ulid = $cible->ulid;
        $this->normaliser();
        Journal::gestion('acces', 'cas.consultee', $acteur, $cible, $cible->victime->estMineur() ? ['mineur' => true] : []);
    }

    public function choisirOnglet(string $onglet): void
    {
        $this->onglet = $onglet;
        $this->normaliser();
        $this->resetPage();
    }

    public function afficherRecit(): void
    {
        $cas = $this->cas($this->ulid);
        $this->authorize('view', $cas);
        $this->recitVisible = true;
        Journal::gestion('acces', 'cas.recit_consulte', $this->acteur(), $cas, $cas->victime->estMineur() ? ['mineur' => true] : []);
    }

    public function masquerRecit(): void
    {
        $this->recitVisible = false;
    }

    /**
     * Point d'entrée des actions confirmées par une fenêtre SweetAlert2.
     *
     * @param  array<string, mixed>  $valeurs
     */
    public function executer(string $action, array $valeurs = []): void
    {
        $acteur = $this->acteur();
        $cas = $this->cas($this->ulid);
        $texte = static fn (string $cle): string => is_string($valeurs[$cle] ?? null) ? mb_substr(trim($valeurs[$cle]), 0, 1000) : '';

        try {
            $statut = StatutCas::tryFrom($action);
            if ($statut !== null && $action !== 'ouvert') {
                $this->passer($cas, $statut, $acteur, $statut->estFinal() ? $texte('motif') : null);

                return;
            }
            match ($action) {
                'clore' => $this->passer($cas, StatutCas::Clos, $acteur, $texte('motif')),
                'rouvrir' => $this->rouvrir($cas, $acteur, $texte('motif')),
                'attribuer' => $this->attribuer($cas, $acteur, $texte('pair'), $texte('motif')),
                'supprimer' => $this->supprimer($cas, $acteur, mb_substr($texte('motif'), 0, 255)),
                'restaurer' => $this->restaurer($cas, $acteur),
                default => abort(422),
            };
        } catch (ActionCasRefusee|FichierRefuse $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function ouvrirSuivi(?string $rectifie = null): void
    {
        $cas = $this->cas($this->ulid);
        $this->authorize('ajouterSuivi', $cas);
        $this->rectifieUlid = null;
        if ($rectifie !== null) {
            abort_unless(SuiviCas::query()->where('cas_id', $cas->id)->where('ulid', $rectifie)->exists(), 404);
            $this->rectifieUlid = $rectifie;
        }
        $this->suivi->vider();
        $this->resetValidation();
        $this->dialogueSuivi = true;
    }

    public function fermerSuivi(): void
    {
        $this->dialogueSuivi = false;
        $this->rectifieUlid = null;
        $this->resetValidation();
    }

    public function enregistrerSuivi(AjouterSuivi $action): void
    {
        $acteur = $this->acteur();
        $cas = $this->cas($this->ulid);
        $this->authorize('ajouterSuivi', $cas);
        $this->suivi->actionMenee = trim($this->suivi->actionMenee);
        $this->suivi->observations = trim($this->suivi->observations);
        $this->validate(collect($this->suivi->regles())->mapWithKeys(fn ($r, $k) => ['suivi.'.$k => $r])->all(), [
            'suivi.dateSuivi.date_format' => 'Saisissez une date et une heure valides.',
            'suivi.actionMenee.max' => 'L\'action menée ne peut pas dépasser '.AjouterSuivi::TEXTE_MAX.' caractères.',
            'suivi.observations.max' => 'Le suivi ne peut pas dépasser '.AjouterSuivi::TEXTE_MAX.' caractères.',
        ], ['suivi.dateSuivi' => 'date du suivi', 'suivi.qualification' => 'qualification', 'suivi.nouveauStatut' => 'nouveau statut']);
        if ($this->suivi->actionMenee === '' && $this->suivi->observations === '') {
            throw ValidationException::withMessages(['suivi.actionMenee' => ActionCasRefusee::suivi()->getMessage()]);
        }
        $rectifie = $this->rectifieUlid === null ? null : SuiviCas::query()->where('cas_id', $cas->id)->where('ulid', $this->rectifieUlid)->first();

        try {
            $action->handle($cas, $this->suivi->donnees(), $acteur, $rectifie);
        } catch (ActionCasRefusee $e) {
            $this->addError('suivi.general', $e->getMessage());

            return;
        }
        $this->fermerSuivi();
        $this->onglet = 'suivi';
        $this->resetPage();
        $this->dispatch('toast', type: 'success', message: $rectifie === null ? 'Suivi ajouté.' : 'Suivi rectificatif ajouté.');
    }

    /** @param array<string, mixed> $valeurs */
    public function masquerSuiviConfirme(string $ulid, array $valeurs = []): void
    {
        $cas = $this->cas($this->ulid);
        $suivi = SuiviCas::query()->where('cas_id', $cas->id)->where('ulid', $ulid)->firstOrFail();
        $this->authorize('masquerSuivi', $cas);
        $motif = is_string($valeurs['motif'] ?? null) ? $valeurs['motif'] : '';
        try {
            app(MasquerSuivi::class)->masquer($suivi, $motif, $this->acteur());
            $this->dispatch('toast', type: 'success', message: 'Suivi masqué.');
        } catch (ActionCasRefusee $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    /** @param array<string, mixed> $valeurs */
    public function retablirSuiviConfirme(string $ulid, array $valeurs = []): void
    {
        $cas = $this->cas($this->ulid);
        $suivi = SuiviCas::query()->where('cas_id', $cas->id)->where('ulid', $ulid)->firstOrFail();
        $this->authorize('masquerSuivi', $cas);
        try {
            app(MasquerSuivi::class)->retablir($suivi, $this->acteur());
            $this->dispatch('toast', type: 'success', message: 'Suivi rétabli.');
        } catch (ActionCasRefusee $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function ajouterPiece(GererPiecesCas $action): void
    {
        $cas = $this->cas($this->ulid);
        $this->authorize('gererPieces', $cas);
        $this->validate(['fichier' => ['required', 'file', 'max:5120']], ['fichier.required' => 'Choisissez un fichier.', 'fichier.max' => 'Ce fichier dépasse 5 Mo.'], ['fichier' => 'fichier']);
        try {
            $action->ajouter($cas, $this->fichier instanceof UploadedFile ? $this->fichier : throw FichierRefuse::illisible(), $this->acteur());
        } catch (ActionCasRefusee|FichierRefuse $e) {
            $this->addError('fichier', $e->getMessage());

            return;
        }
        $this->reset('fichier');
        $this->dispatch('toast', type: 'success', message: 'Pièce jointe ajoutée.');
    }

    /** @param array<string, mixed> $valeurs */
    public function retirerPieceConfirmee(string $ulid, array $valeurs = []): void
    {
        $cas = $this->cas($this->ulid);
        $piece = $cas->piecesJointes()->where('ulid', $ulid)->first();
        if (! $piece instanceof PieceJointe) {
            abort(404);
        }
        $this->authorize('delete', $piece);
        try {
            app(GererPiecesCas::class)->retirer($piece, $this->acteur());
            $this->dispatch('toast', type: 'success', message: 'Pièce jointe retirée.');
        } catch (ActionCasRefusee $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function ouvrirSignalement(): void
    {
        $cas = $this->cas($this->ulid);
        $this->authorize('signaler', $cas);
        $this->resetValidation();
        $this->sigDate = now()->format('Y-m-d');
        $this->sigAutorite = '';
        $this->sigReference = '';
        $this->dialogueSignalement = true;
    }

    public function fermerSignalement(): void
    {
        $this->dialogueSignalement = false;
        $this->resetValidation();
    }

    public function enregistrerSignalement(EnregistrerSignalement $action): void
    {
        $cas = $this->cas($this->ulid);
        $this->authorize('signaler', $cas);
        $this->validate([
            'sigDate' => ['required', 'date_format:Y-m-d', 'before:tomorrow'],
            'sigAutorite' => ['required', 'string', 'max:150'],
            'sigReference' => ['nullable', 'string', 'max:100'],
        ], ['sigDate.required' => 'Indiquez la date du signalement.', 'sigDate.before' => 'La date ne peut pas être dans le futur.', 'sigAutorite.required' => 'Indiquez l\'autorité saisie.'], ['sigDate' => 'date', 'sigAutorite' => 'autorité', 'sigReference' => 'référence']);
        try {
            $action->handle($cas, ['date' => $this->sigDate, 'autorite' => $this->sigAutorite, 'reference' => $this->sigReference], $this->acteur());
        } catch (ActionCasRefusee $e) {
            $this->addError('sigAutorite', $e->getMessage());

            return;
        }
        $this->dialogueSignalement = false;
        $this->dispatch('toast', type: 'success', message: 'Signalement enregistré.');
    }

    public function render(): View
    {
        $acteur = $this->acteur();
        $cas = $this->cas($this->ulid);
        $this->authorize('view', $cas);
        $this->normaliser();
        if ($this->onglet === 'messages' && $cas->trashed()) {
            $this->onglet = 'resume';
        }
        $cas->load(['victime', 'categorie:id,libelle', 'typeViolence:id,libelle', 'typesService:id,libelle', 'pairResponsable:id,prenom,nom']);

        $donnees = [
            'cas' => $cas, 'zone' => $this->zone, 'estAdmin' => $acteur->estAdmin(), 'supprime' => $cas->trashed(),
            'evenements' => self::EVENEMENTS, 'qualifications' => self::QUALIFICATIONS,
            'statutsPossibles' => $this->statutsPossibles($cas, $acteur),
            'peutModifier' => $acteur->can('update', $cas) && ! $cas->statut->estFinal(),
            'peutSuivi' => $acteur->can('ajouterSuivi', $cas) && ! $cas->statut->estFinal(),
            'peutPieces' => $acteur->can('gererPieces', $cas) && ! $cas->statut->estFinal(),
            'pairsAttribuables' => ! $cas->statut->estFinal() && $acteur->can('attribuer', $cas) ? $this->pairsAttribuables($cas) : collect(),
            'ageNonPrecise' => $cas->victime->tranche_age === TrancheAge::NonPrecise,
            'peutAttribuer' => ! $cas->statut->estFinal() && $acteur->can('attribuer', $cas),
            'peutVoirIdentite' => $acteur->estAdmin() || $cas->victime->pair_referent_id === $acteur->id,
            'motifsSansConsentement' => $this->dialogueSuivi && ! $cas->victime->consentement_actif ? MotifSansConsentement::query()->actifs()->get(['id', 'libelle']) : collect(),
            'peutMasquer' => $acteur->can('masquerSuivi', $cas),
            'peutSignaler' => $acteur->can('signaler', $cas),
            'consentementActif' => $cas->victime->consentement_actif,
            'peutMessages' => $acteur->can('chat.voir') && ! $cas->trashed(),
            'nbSuivis' => $cas->suivis()->count(),
            'dernierSuivi' => $cas->derniere_activite_le ?? $cas->ouvert_le,
        ];

        match ($this->onglet) {
            'suivi' => $donnees += $this->donneesSuivi($cas, $donnees['statutsPossibles']),
            'victime' => $donnees['peutVoirVictime'] = ! $cas->victime->trashed() && $acteur->can('view', $cas->victime),
            'resume' => $donnees += $this->donneesResume($cas, $acteur),
            'pieces' => $donnees['pieces'] = $cas->piecesJointes()->with('ajoutePar:id,prenom,nom')->latest('id')->get(),
            'historique' => $donnees['activites'] = Activity::query()->with('causer')
                ->where('subject_type', $cas->getMorphClass())->where('subject_id', $cas->id)
                ->when(! $acteur->estAdmin(), fn ($q) => $q->whereNotIn('event', self::EVENEMENTS_ACCES))
                ->latest('id')->paginate(15),
            default => null,
        };
        if ($this->recitVisible && $this->onglet === 'resume') {
            $donnees['recit'] = $cas->recit;
        }

        return view('livewire.cas.fiche', $donnees)->layout('layouts.app', ['title' => 'Cas '.$cas->numero, 'breadcrumb' => [
            ['label' => 'Tableau de bord', 'url' => route('tableau-de-bord')],
            ['label' => $this->zone === 'admin' ? 'Cas' : 'Mes cas', 'url' => route($this->zone.'.cas.index')],
            ['label' => $cas->numero],
        ]]);
    }

    /**
     * Chronologie, plus récent d'abord ; un suivi rectifié reste visible (ajout seul), marqué « rectifié ».
     *
     * @param  list<array{cle: string, vers: StatutCas, libelle: string, motif: bool}>  $statutsPossibles
     * @return array<string, mixed>
     */
    private function donneesSuivi(Cas $cas, array $statutsPossibles): array
    {
        return [
            'suivis' => $cas->suivis()->reorder()->with(['auteur:id,prenom,nom', 'rectifie:id,ulid,date_suivi'])->latest('date_suivi')->latest('id')->paginate(15),
            'rectifies' => SuiviCas::query()->where('cas_id', $cas->id)->whereNotNull('rectifie_suivi_id')->pluck('rectifie_suivi_id')->all(),
            'statutsSuivi' => $cas->statut->estFinal() ? [] : array_values(array_map(fn (array $b) => $b['vers'], array_filter($statutsPossibles, fn (array $b) => $b['cle'] !== 'rouvrir'))),
        ];
    }

    /**
     * Boutons de changement de statut proposés à l'utilisateur (transitions permises ET droits). Un pair ne voit pas les statuts
     * finaux tant que l'âge de la personne n'est pas précisé (un administrateur le peut, avec motif).
     *
     * @return list<array{cle: string, vers: StatutCas, libelle: string, motif: bool}>
     */
    private function statutsPossibles(Cas $cas, User $acteur): array
    {
        if ($cas->trashed()) {
            return [];
        }
        $boutons = [];
        foreach (TransitionsStatutCas::depuis($cas->statut) as $vers) {
            $reouverture = TransitionsStatutCas::estReouverture($cas->statut, $vers);
            $permis = match (true) {
                $reouverture => $acteur->can('rouvrir', $cas),
                $vers->estFinal() => $acteur->can('clore', $cas),
                default => $acteur->can('changerStatut', $cas),
            };
            if (! $permis || ($vers->estFinal() && ! $acteur->estAdmin() && $cas->victime->tranche_age === TrancheAge::NonPrecise)) {
                continue;
            }
            $boutons[] = [
                'cle' => $reouverture ? 'rouvrir' : ($vers === StatutCas::Clos ? 'clore' : $vers->value),
                'vers' => $vers,
                'libelle' => $reouverture ? 'Rouvrir le cas' : $vers->libelleAction(),
                'motif' => TransitionsStatutCas::motifObligatoire($cas->statut, $vers),
            ];
        }

        return $boutons;
    }

    /**
     * Onglet Résumé : historique d'attribution et justifications de consentement, réservés aux administrateurs.
     *
     * @return array<string, mixed>
     */
    private function donneesResume(Cas $cas, User $acteur): array
    {
        if (! $acteur->estAdmin()) {
            return [];
        }

        return [
            'attributions' => $cas->attributions()->reorder()->with(['dePair:id,prenom,nom', 'versPair:id,prenom,nom', 'attribuePar:id,prenom,nom'])->latest('id')->get(),
            'derogations' => $cas->derogations()->reorder()->with(['motif:id,libelle', 'auteur:id,prenom,nom'])->latest('id')->get(),
        ];
    }

    /**
     * Pairs actifs pouvant recevoir ce cas (formation « mineurs » exigée si la personne est mineure), autre que le responsable actuel.
     *
     * @return Collection<int, User>
     */
    private function pairsAttribuables(Cas $cas): Collection
    {
        $requete = User::query()->pairs()->where('statut', StatutUtilisateur::Actif->value)->where('id', '!=', $cas->pair_responsable_id)->orderBy('nom')->orderBy('prenom');
        if ($cas->victime->estMineur()) {
            $requete->whereNotNull('formation_mineurs_validee_le');
        }

        return $requete->limit(300)->get(['id', 'ulid', 'prenom', 'nom', 'ville']);
    }

    private function attribuer(Cas $cas, User $acteur, string $pairUlid, string $motif): void
    {
        $this->authorize('attribuer', $cas);
        $cible = User::query()->pairs()->where('ulid', $pairUlid)->first();
        if ($cible === null) {
            throw ActionCasRefusee::cibleAttributionInvalide();
        }
        app(AttribuerCas::class)->handle($cas, $cible, $motif, $acteur);
        $this->dispatch('toast', type: 'success', message: 'Le cas a été attribué.');
    }

    private function passer(Cas $cas, StatutCas $vers, User $acteur, ?string $motif): void
    {
        app(ChangerStatutCas::class)->handle($cas, $vers, $acteur, $motif);
        $this->dispatch('toast', type: 'success', message: "Le statut du cas est maintenant « {$vers->libelle()} ».");
    }

    private function rouvrir(Cas $cas, User $acteur, string $motif): void
    {
        app(RouvrirCas::class)->handle($cas, $acteur, $motif);
        $this->dispatch('toast', type: 'success', message: 'Le cas est rouvert.');
    }

    private function supprimer(Cas $cas, User $acteur, string $motif): void
    {
        $this->authorize('delete', $cas);
        app(SupprimerCas::class)->supprimer($cas, $motif, $acteur);
        session()->flash('toast', ['type' => 'success', 'message' => 'Cas supprimé. Il reste restaurable depuis la corbeille.']);
        $this->redirectRoute($this->zone.'.cas.index', navigate: true);
    }

    private function restaurer(Cas $cas, User $acteur): void
    {
        $this->authorize('restore', $cas);
        app(SupprimerCas::class)->restaurer($cas, $acteur);
        $this->dispatch('toast', type: 'success', message: 'Cas restauré.');
    }

    /** Relit le cas sous le périmètre de l'utilisateur ; supprimé = visible des administrateurs seulement (corbeille). */
    private function cas(string $ulid): Cas
    {
        $acteur = $this->acteur();
        $cas = Cas::withTrashed()->visiblePar($acteur)->where('ulid', $ulid)->firstOrFail();
        abort_if($cas->trashed() && ! $acteur->can('restore', $cas), 404);

        return $cas;
    }

    private function normaliser(): void
    {
        if (! in_array($this->onglet, self::ONGLETS, true) || ($this->onglet === 'messages' && ! $this->acteur()->can('chat.voir'))) {
            $this->onglet = 'resume';
        }
    }

    private function acteur(): User
    {
        $acteur = auth()->user();
        abort_if($acteur === null, 401);

        return $acteur;
    }
}
