<?php

declare(strict_types=1);

namespace App\Livewire\Cas;

use App\Actions\Cas\DeclarerCas;
use App\Actions\Cas\JustifierSansConsentement;
use App\Actions\Cas\ModifierCas;
use App\Domain\Enums\Genre;
use App\Domain\Enums\MoyenRecueil;
use App\Domain\Enums\PrioriteCas;
use App\Domain\Enums\StatutUtilisateur;
use App\Domain\Enums\TrancheAge;
use App\Domain\Enums\TypeTexteConsentement;
use App\Domain\Exceptions\ActionCasRefusee;
use App\Domain\Exceptions\ActionVictimeRefusee;
use App\Livewire\Forms\CasForm;
use App\Livewire\Forms\VictimeForm;
use App\Models\Cas;
use App\Models\CategorieCas;
use App\Models\MotifSansConsentement;
use App\Models\Referentiel;
use App\Models\TexteConsentement;
use App\Models\TypeService;
use App\Models\TypeViolence;
use App\Models\User;
use App\Models\Victime;
use App\Services\Journal\Journal;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * SCR-CAS-02 : déclaration d'un cas en 5 étapes (victime, faits, services, récit, récapitulatif) ; la même page modifie un cas
 * (3 étapes : faits, services, récit). Une nouvelle victime et son cas sont enregistrés dans UNE transaction (RG-024).
 * La personne choisie est relue à chaque étape sous le périmètre de l'utilisateur : aucun identifiant forgé n'est accepté.
 */
#[Layout('layouts.app')]
#[Title('Déclarer un cas')]
class Formulaire extends Component
{
    use AuthorizesRequests;

    public CasForm $form;

    public VictimeForm $victime;

    #[Locked]
    public string $zone = 'pair';

    #[Locked]
    public ?string $ulid = null;

    /** Position dans la liste des étapes (1 = première). */
    public int $step = 1;

    /** `existante` ou `nouvelle` (création seulement). */
    public string $mode = 'existante';

    public string $victimeUlid = '';

    public string $rechercheVictime = '';

    public bool $consent = false;

    public bool $partage = false;

    public string $moyen = '';

    public string $referent = '';

    /** Justification obligatoire quand la personne choisie n'a pas de consentement actif (D-46). */
    public string $derogMotif = '';

    public string $derogCommentaire = '';

    public function mount(Request $request, ?string $cas = null): void
    {
        $acteur = $this->acteur();
        $this->zone = $acteur->estAdmin() ? 'admin' : 'pair';
        $this->form->dateFaits = now()->format('Y-m-d');

        if ($cas === null) {
            $this->authorize('create', Cas::class);
            $prerempli = $request->query('victime');
            if (is_string($prerempli) && $prerempli !== '') {
                // Personne imposée par le lien « Déclarer un cas » : hors périmètre ou sans consentement = 404 / refus clair.
                $trouvee = Victime::query()->visiblePar($acteur)->where('ulid', $prerempli)->firstOrFail();
                $this->victimeUlid = $trouvee->ulid;
                $this->step = 2;
            }

            return;
        }

        $cible = $this->trouverCas($cas);
        $this->authorize('update', $cible);
        abort_if($cible->statut->estFinal(), 403, 'Ce cas est en lecture seule : il ne peut plus être modifié.');
        $this->ulid = $cible->ulid;
        $this->form->remplirDepuis($cible);
        Journal::gestion('acces', 'cas.recit_consulte', $acteur, $cible, ['via' => 'modification']);
    }

    /** @return list<string> */
    private function etapes(): array
    {
        return $this->ulid === null ? ['victime', 'faits', 'services', 'recit', 'recap'] : ['faits', 'services', 'recit'];
    }

    public function suivant(): void
    {
        $etapes = $this->etapes();
        $this->valider($etapes[$this->step - 1]);
        if ($this->step < count($etapes)) {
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
        if ($etape >= 1 && $etape < $this->step) {
            $this->step = $etape;
        }
    }

    public function choisirMode(string $mode): void
    {
        if ($this->ulid === null && in_array($mode, ['existante', 'nouvelle'], true)) {
            $this->mode = $mode;
            $this->resetValidation();
        }
    }

    public function enregistrer(DeclarerCas $declarer, ModifierCas $modifier): void
    {
        $acteur = $this->acteur();
        $this->form->normaliser();

        if ($this->ulid !== null) {
            $cible = $this->trouverCas($this->ulid);
            $this->authorize('update', $cible);
            foreach (['faits', 'services', 'recit'] as $etape) {
                $this->valider($etape, true);
            }
            try {
                $modifier->handle($cible, $this->form->donnees(), $this->form->servicesIds(), $acteur);
            } catch (ActionCasRefusee $e) {
                $this->addError('general', $e->getMessage());

                return;
            }
            session()->flash('toast', ['type' => 'success', 'message' => 'Modifications enregistrées.']);
            $this->redirectRoute($this->zone.'.cas.show', ['cas' => $cible->ulid], navigate: true);

            return;
        }

        $this->authorize('create', Cas::class);
        foreach (['victime', 'faits', 'services', 'recit'] as $etape) {
            try {
                $this->valider($etape);
            } catch (ValidationException $e) {
                $this->step = array_search($etape, $this->etapes(), true) + 1;
                throw $e;
            }
        }

        try {
            if ($this->mode === 'nouvelle') {
                $referent = $acteur;
                if ($acteur->estAdmin()) {
                    $referent = User::query()->pairs()->where('statut', StatutUtilisateur::Actif->value)->where('ulid', $this->referent)->first();
                    if ($referent === null) {
                        $this->addError('referent', 'Choisissez le pair référent.');
                        $this->step = 1;

                        return;
                    }
                }
                $cas = $declarer->avecNouvelleVictime(
                    $this->victime->donnees(false),
                    ['accorde' => $this->consent, 'moyen' => MoyenRecueil::from($this->moyen), 'partage' => $this->partage, 'sensibles' => false],
                    $referent, $this->form->donnees(), $this->form->servicesIds(), $acteur,
                );
            } else {
                $choisie = $this->victimeChoisie();
                $cas = $declarer->handle($choisie, $this->form->donnees(), $this->form->servicesIds(), $acteur,
                    $choisie->consentement_actif ? null : ['motif_id' => (int) $this->derogMotif, 'commentaire' => $this->derogCommentaire]);
            }
        } catch (ActionCasRefusee|ActionVictimeRefusee $e) {
            $this->addError('general', $e->getMessage());

            return;
        }

        $this->dispatch('cas-declare');
        session()->flash('toast', ['type' => 'success', 'message' => "Le cas {$cas->numero} a été créé."]);
        $this->redirectRoute($this->zone.'.cas.show', ['cas' => $cas->ulid], navigate: true);
    }

    public function render(): View
    {
        $acteur = $this->acteur();
        $edition = $this->ulid !== null;
        $etapes = $this->etapes();
        $this->step = min(max(1, $this->step), count($etapes));
        $etape = $etapes[$this->step - 1];
        $tranche = $this->victime->trancheRetenue();
        $mineurNouveau = $this->mode === 'nouvelle' && $tranche->estMineur();

        $selection = $this->victimeUlid !== '' ? Victime::query()->visiblePar($acteur)->where('ulid', $this->victimeUlid)->first() : null;
        /** @var Collection<int, Victime> $resultats */
        $resultats = collect();
        $texte = null;
        $pairs = collect();
        if (! $edition && $etape === 'victime') {
            if ($this->mode === 'existante') {
                $resultats = Victime::query()->visiblePar($acteur)
                    ->when($selection !== null, fn ($q) => $q->where('ulid', '!=', $this->victimeUlid))
                    ->rechercher($this->rechercheVictime)->orderByDesc('created_at')->orderByDesc('id')->limit(8)
                    ->get(['id', 'ulid', 'code', 'prenom', 'nom', 'ville', 'tranche_age', 'date_naissance', 'consentement_actif']);
            } else {
                $texte = TexteConsentement::query()->actifPour($mineurNouveau ? TypeTexteConsentement::Mineur : TypeTexteConsentement::Standard)->first();
                if ($acteur->estAdmin()) {
                    $pairs = User::query()->pairs()->where('statut', StatutUtilisateur::Actif->value)->orderBy('nom')->orderBy('prenom')->limit(300)->get(['id', 'ulid', 'prenom', 'nom', 'ville']);
                }
            }
        }

        $index = route($this->zone.'.cas.index');

        return view('livewire.cas.formulaire', [
            'edition' => $edition, 'etapes' => $etapes, 'etape' => $etape, 'maxEtape' => count($etapes),
            'selection' => $selection, 'resultats' => $resultats, 'texte' => $texte, 'pairs' => $pairs,
            'tranche' => $tranche, 'mineurNouveau' => $mineurNouveau, 'peutMineurs' => Victime::peutConsulterMineurs($acteur),
            'genres' => Genre::cases(), 'tranches' => TrancheAge::cases(), 'moyens' => MoyenRecueil::cases(), 'priorites' => PrioriteCas::cases(),
            'categories' => $this->listeReferentiel(CategorieCas::class),
            'violences' => $this->listeReferentiel(TypeViolence::class),
            'typesService' => $this->listeReferentiel(TypeService::class),
            'recapVictime' => $this->resumeVictime($selection),
            'sansConsentement' => ! $edition && $this->mode === 'existante' && $selection !== null && ! $selection->consentement_actif,
            'motifsSansConsentement' => MotifSansConsentement::query()->actifs()->get(['id', 'libelle', 'description']),
            'retour' => $edition ? route($this->zone.'.cas.show', (string) $this->ulid) : $index,
        ])->layout('layouts.app', [
            'title' => $edition ? 'Modifier le cas' : 'Déclarer un cas',
            'breadcrumb' => [
                ['label' => 'Tableau de bord', 'url' => route('tableau-de-bord')],
                ['label' => $this->zone === 'admin' ? 'Cas' : 'Mes cas', 'url' => $index],
                ['label' => $edition ? 'Modifier' : 'Déclarer'],
            ],
        ]);
    }

    /**
     * Référentiel utilisable : éléments actifs, plus ceux déjà portés par le cas en cours de modification.
     *
     * @param  class-string<Referentiel>  $classe
     * @return Collection<int, Referentiel>
     */
    private function listeReferentiel(string $classe): Collection
    {
        $courants = [];
        if ($this->ulid !== null) {
            $courants = array_filter(array_merge(
                $classe === CategorieCas::class ? [(int) $this->form->categorieId] : [],
                $classe === TypeViolence::class ? [(int) $this->form->typeViolenceId] : [],
                $classe === TypeService::class ? $this->form->servicesIds() : [],
            ));
        }

        /** @var Collection<int, Referentiel> $liste */
        $liste = $classe::query()->where(fn ($q) => $q->where('actif', true)->orWhereIn('id', $courants))->orderBy('ordre')->orderBy('libelle')->get(['id', 'libelle', 'description', 'actif']);

        return $liste;
    }

    /** @return array{code: string, identite: string, ville: string}|null */
    private function resumeVictime(?Victime $selection): ?array
    {
        if ($this->mode === 'nouvelle' && $this->ulid === null) {
            return ['code' => 'Nouvelle personne', 'identite' => trim($this->victime->prenom.' '.$this->victime->nom), 'ville' => $this->victime->ville];
        }
        if ($selection === null) {
            return null;
        }

        return ['code' => $selection->code, 'identite' => $selection->estMineur() ? $selection->initiales().' (mineur(e))' : $selection->nomComplet(), 'ville' => (string) $selection->ville];
    }

    private function valider(string $etape, bool $edition = false): void
    {
        $this->form->normaliser();
        if ($etape === 'victime') {
            $this->validerVictime();

            return;
        }
        if (! in_array($etape, ['faits', 'services', 'recit'], true)) {
            return;
        }
        $regles = collect($this->form->reglesEtape($etape, ! $edition))->mapWithKeys(fn ($r, $k) => ['form.'.$k => $r])->all();
        $this->validate($regles, $this->form->messagesFr(), $this->form->attributsFr());
    }

    private function validerVictime(): void
    {
        if ($this->mode === 'existante') {
            $victime = $this->victimeChoisie();
            if (! $victime->consentement_actif) {
                $this->derogCommentaire = trim($this->derogCommentaire);
                $this->validate([
                    'derogMotif' => ['required', 'integer', Rule::exists('motifs_sans_consentement', 'id')->where('actif', true)],
                    'derogCommentaire' => ['required', 'string', 'min:'.JustifierSansConsentement::COMMENTAIRE_MIN, 'max:'.JustifierSansConsentement::COMMENTAIRE_MAX],
                ], [
                    'derogMotif.required' => 'Choisissez le motif de l\'exception.', 'derogMotif.exists' => 'Ce motif n\'est plus disponible.',
                    'derogCommentaire.required' => 'Le commentaire est obligatoire.', 'derogCommentaire.min' => 'Le commentaire doit contenir au moins '.JustifierSansConsentement::COMMENTAIRE_MIN.' caractères.',
                ], ['derogMotif' => 'motif', 'derogCommentaire' => 'commentaire']);
            }

            return;
        }
        $this->victime->normaliser();
        $this->victime->email = '';
        $regles = $this->victime->reglesEtape(1) + array_intersect_key($this->victime->reglesEtape(2), array_flip(['telephone', 'ville', 'region', 'pays', 'repNom', 'repLien', 'repTelephone']));
        $regles = collect($regles)->mapWithKeys(fn ($r, $k) => ['victime.'.$k => $r])->all();
        $this->validate($regles + [
            'consent' => ['accepted'],
            'moyen' => ['required', Rule::enum(MoyenRecueil::class)],
            'partage' => ['boolean'],
        ], [
            'victime.telephone.regex' => 'Saisissez le numéro au format international, par exemple +22997000000.',
            'victime.repTelephone.regex' => 'Saisissez le numéro au format international, par exemple +22997000000.',
            'victime.dateNaissance.before' => 'La date de naissance doit être passée.',
            'victime.dateNaissance.date_format' => 'Saisissez une date valide.',
            'victime.prenom.regex' => 'Le prénom contient des caractères non autorisés.',
            'victime.nom.regex' => 'Le nom contient des caractères non autorisés.',
            'consent.accepted' => 'Le consentement est obligatoire pour enregistrer cette personne.',
            'moyen.required' => 'Indiquez comment le consentement a été recueilli.',
        ], ['victime.prenom' => 'prénom', 'victime.nom' => 'nom', 'victime.dateNaissance' => 'date de naissance', 'victime.telephone' => 'téléphone', 'victime.trancheAge' => 'tranche d\'âge', 'moyen' => 'moyen de recueil']);

        if ($this->victime->trancheRetenue()->estMineur()) {
            if (! Victime::peutConsulterMineurs($this->acteur())) {
                throw ValidationException::withMessages(['victime.dateNaissance' => ActionVictimeRefusee::mineurNonHabilite()->getMessage()]);
            }
            $erreurs = [];
            if ($this->victime->repNom === '') {
                $erreurs['victime.repNom'] = 'Le nom du représentant légal ou de l\'autorité compétente est obligatoire pour une personne mineure.';
            }
            if ($this->victime->repLien === '') {
                $erreurs['victime.repLien'] = 'Indiquez le lien avec la personne (parent, tuteur, autorité…).';
            }
            if ($erreurs !== []) {
                throw ValidationException::withMessages($erreurs);
            }
        }
        if ($this->acteur()->estAdmin()) {
            $this->validate(['referent' => ['required', 'string', 'size:26']], ['referent.required' => 'Choisissez le pair référent.'], ['referent' => 'pair référent']);
        }
    }

    /** Personne existante choisie, relue sous le périmètre de l'utilisateur (sinon erreur de champ, jamais l'existence d'une fiche cachée). */
    private function victimeChoisie(): Victime
    {
        $victime = $this->victimeUlid === '' ? null : Victime::query()->visiblePar($this->acteur())->where('ulid', $this->victimeUlid)->first();
        if ($victime === null) {
            throw ValidationException::withMessages(['victimeUlid' => 'Choisissez la personne concernée dans la liste.']);
        }

        return $victime;
    }

    private function trouverCas(string $ulid): Cas
    {
        return Cas::query()->visiblePar($this->acteur())->where('ulid', $ulid)->firstOrFail();
    }

    private function acteur(): User
    {
        $acteur = auth()->user();
        abort_if($acteur === null, 401);

        return $acteur;
    }
}
