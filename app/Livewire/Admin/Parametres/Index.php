<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Parametres;

use App\Domain\Enums\TypeParametre;
use App\Models\Parametre;
use App\Services\Journal\Journal;
use App\Services\Parametres\Parametres;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * EX-PAR-01 et 02 : paramètres de l'organisation et de sécurité. Valeurs bornées, journalisées (clés seulement), appliquées
 * sans redéploiement (cache invalidé). Aucun secret ici : ils vivent dans .env.
 */
#[Layout('layouts.app')]
#[Title('Paramètres')]
class Index extends Component
{
    use AuthorizesRequests;

    private const ONGLETS = ['organisation', 'securite', 'conformite', 'email', 'maintenance'];

    #[Url(as: 'onglet', except: 'organisation')]
    public string $onglet = 'organisation';

    // Organisation
    public string $nomOrganisation = '';

    public string $nomSite = '';

    public string $siteWeb = '';

    public string $emailContact = '';

    public string $telephone = '';

    public string $adresse = '';

    public string $ville = '';

    public string $pays = '';

    // Sécurité
    public int|string $inactiviteAdmin = 10;

    public int|string $inactivitePair = 15;

    public string $doubleFacteurPairs = 'recommande';

    public int|string $tentativesMax = 5;

    public int|string $seuilConfidentialite = 5;

    public bool $photosAutorisees = false;

    public function mount(Parametres $p): void
    {
        $this->authorize('viewAny', Parametre::class);
        if (! in_array($this->onglet, self::ONGLETS, true)) {
            $this->onglet = 'organisation';
        }
        $this->nomOrganisation = (string) $p->texte('organisation.nom', '');
        $this->nomSite = (string) $p->texte('organisation.site', '');
        $this->siteWeb = (string) $p->texte('organisation.url', '');
        $this->emailContact = (string) $p->texte('organisation.email', '');
        $this->telephone = (string) $p->texte('organisation.telephone', '');
        $this->adresse = (string) $p->texte('organisation.adresse', '');
        $this->ville = (string) $p->texte('organisation.ville', '');
        $this->pays = (string) $p->texte('organisation.pays', '');
        $this->inactiviteAdmin = $p->entier('securite.inactivite_admin_minutes', 10) ?? 10;
        $this->inactivitePair = $p->entier('securite.inactivite_pair_minutes', 15) ?? 15;
        $this->doubleFacteurPairs = (string) $p->texte('securite.double_facteur_pairs', 'recommande');
        $this->tentativesMax = $p->entier('securite.tentatives_max', 5) ?? 5;
        $this->seuilConfidentialite = $p->entier('export.seuil_confidentialite', 5) ?? 5;
        $this->photosAutorisees = $p->booleen('securite.photos_autorisees');
    }

    public function choisirOnglet(string $onglet): void
    {
        if (in_array($onglet, self::ONGLETS, true)) {
            $this->onglet = $onglet;
        }
    }

    public function enregistrerOrganisation(Parametres $p): void
    {
        $this->authorize('update', Parametre::class);
        $this->telephone = (string) preg_replace('/[\s.\-()]/', '', $this->telephone);
        $this->validate([
            'nomOrganisation' => ['required', 'string', 'min:2', 'max:150'],
            'nomSite' => ['required', 'string', 'min:2', 'max:100'],
            'siteWeb' => ['nullable', 'url:https,http', 'max:190'],
            'emailContact' => ['nullable', 'email:rfc', 'max:190'],
            'telephone' => ['nullable', 'regex:/^\+[1-9]\d{7,14}$/'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'ville' => ['nullable', 'string', 'max:100'],
            'pays' => ['nullable', 'string', 'max:100'],
        ], ['telephone.regex' => 'Saisissez le numéro au format international, par exemple +22997000000.'], [
            'nomOrganisation' => 'nom de l\'organisation', 'nomSite' => 'nom du site', 'siteWeb' => 'site web', 'emailContact' => 'e-mail de contact',
        ]);

        $acteur = auth()->user();
        $valeurs = [
            'organisation.nom' => $this->nomOrganisation, 'organisation.site' => $this->nomSite, 'organisation.url' => $this->siteWeb,
            'organisation.email' => $this->emailContact, 'organisation.telephone' => $this->telephone, 'organisation.adresse' => $this->adresse,
            'organisation.ville' => $this->ville, 'organisation.pays' => $this->pays,
        ];
        $this->ecrire($p, 'organisation', $valeurs, TypeParametre::Texte);
        Journal::gestion('parametres', 'parametres.organisation_modifies', $acteur, null, ['cles' => array_keys($valeurs)]);
        $this->dispatch('toast', type: 'success', message: 'Les modifications ont été enregistrées.');
    }

    public function enregistrerSecurite(Parametres $p): void
    {
        $this->authorize('update', Parametre::class);
        $this->validate([
            'inactiviteAdmin' => ['required', 'integer', 'between:5,60'],
            'inactivitePair' => ['required', 'integer', 'between:5,120'],
            'doubleFacteurPairs' => ['required', Rule::in(['recommande', 'obligatoire'])],
            'tentativesMax' => ['required', 'integer', 'between:3,10'],
            'seuilConfidentialite' => ['required', 'integer', 'between:3,50'],
            'photosAutorisees' => ['boolean'],
        ], ['between' => 'La valeur doit être comprise entre :min et :max.'], [
            'inactiviteAdmin' => 'inactivité des administrateurs', 'inactivitePair' => 'inactivité des pairs', 'tentativesMax' => 'tentatives de connexion',
            'seuilConfidentialite' => 'seuil de confidentialité', 'doubleFacteurPairs' => 'double authentification des pairs',
        ]);

        $acteur = auth()->user();
        $entiers = [
            'securite.inactivite_admin_minutes' => (int) $this->inactiviteAdmin, 'securite.inactivite_pair_minutes' => (int) $this->inactivitePair,
            'securite.tentatives_max' => (int) $this->tentativesMax, 'export.seuil_confidentialite' => (int) $this->seuilConfidentialite,
        ];
        $this->ecrire($p, 'securite', array_map('strval', $entiers), TypeParametre::Entier, ['export.seuil_confidentialite' => 'export']);
        $this->ecrire($p, 'securite', ['securite.double_facteur_pairs' => $this->doubleFacteurPairs], TypeParametre::Texte);
        $this->ecrire($p, 'securite', ['securite.photos_autorisees' => $this->photosAutorisees ? 'true' : 'false'], TypeParametre::Booleen);
        Journal::gestion('parametres', 'parametres.securite_modifies', $acteur, null, [
            'cles' => [...array_keys($entiers), 'securite.double_facteur_pairs', 'securite.photos_autorisees'],
            'double_facteur_pairs' => $this->doubleFacteurPairs,
        ]);
        $this->dispatch('toast', type: 'success', message: 'Les modifications ont été enregistrées.');
    }

    public function render(): View
    {
        return view('livewire.admin.parametres.index', ['peutModifier' => (bool) auth()->user()?->can('update', Parametre::class)])
            ->layout('layouts.app', ['title' => 'Paramètres', 'breadcrumb' => [
                ['label' => 'Tableau de bord', 'url' => route('tableau-de-bord')],
                ['label' => 'Administration', 'url' => route('admin.tableau-de-bord')],
                ['label' => 'Paramètres'],
            ]]);
    }

    /**
     * @param  array<string, string>  $valeurs
     * @param  array<string, string>  $groupes
     */
    private function ecrire(Parametres $p, string $groupe, array $valeurs, TypeParametre $type, array $groupes = []): void
    {
        $parId = auth()->id();
        foreach ($valeurs as $cle => $valeur) {
            $p->definir($cle, $groupes[$cle] ?? $groupe, $valeur === '' ? null : $valeur, $type, is_int($parId) ? $parId : null);
        }
    }
}
