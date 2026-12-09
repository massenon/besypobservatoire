<?php

declare(strict_types=1);

namespace App\Livewire\Auth;

use App\Actions\Auth\DeposerDemandeInscription;
use App\Domain\Enums\Genre;
use App\Services\Journal\Journal;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Inscription du pair en 3 étapes (identité, compte, engagement). Aucun compte n'est créé avant l'envoi de l'étape 3 ;
 * le compte créé est `en_attente` : e-mail à vérifier puis approbation par un administrateur.
 *
 * Le mot de passe n'est jamais écrit en session : il vit uniquement dans l'état du composant (comme tout formulaire
 * Livewire) et est vidé après l'envoi. Les autres données sont conservées en session pour survivre à un rechargement.
 */
#[Layout('layouts.auth', ['title' => 'Inscription', 'width' => '560'])]
#[Title('Inscription')]
class Inscription extends Component
{
    private const NOM_REGEX = "/^[\\p{L}][\\p{L}\\p{M}' \\-]*$/u";

    #[Url(as: 'etape')]
    public int $step = 1;

    // Étape 1 : identité
    public string $prenom = '';

    public string $nom = '';

    public string $genre = 'non_precise';

    public string $ville = '';

    public string $pays = 'Bénin';

    // Étape 2 : compte
    public string $email = '';

    public string $telephone = '';

    public string $motDePasse = '';

    public string $motDePasseConfirmation = '';

    // Étape 3 : engagement
    public bool $accepteConfidentialite = false;

    public bool $accepteUsageDonnees = false;

    public bool $accepteConditions = false;

    /** Piège à robots : champ masqué qu'un humain ne remplit jamais. */
    public string $siteWeb = '';

    #[Locked]
    public int $etape3Debut = 0;

    public function mount(): void
    {
        $sauvegarde = (array) session('inscription', []);
        foreach (['prenom', 'nom', 'genre', 'ville', 'pays', 'email', 'telephone'] as $champ) {
            if (isset($sauvegarde[$champ]) && is_string($sauvegarde[$champ])) {
                $this->{$champ} = $sauvegarde[$champ];
            }
        }

        $this->step = max(1, min(3, $this->step));
        $maximale = (int) ($sauvegarde['etape_max'] ?? 1);
        if ($this->step > $maximale) {
            $this->step = $maximale;
        }
        // Le mot de passe n'est pas conservé : après un rechargement, on le ressaisit à l'étape 2.
        if ($this->step === 3 && $this->motDePasse === '') {
            $this->step = 2;
        }
    }

    public function suivant(): void
    {
        $this->valider($this->step);
        $this->memoriser(min($this->step + 1, 3));
        $this->step = min($this->step + 1, 3);
        if ($this->step === 3) {
            $this->etape3Debut = now()->getTimestamp();
        }
        $this->dispatch('etape-changee');
    }

    public function precedent(): void
    {
        $this->step = max(1, $this->step - 1);
        $this->dispatch('etape-changee');
    }

    public function envoyer(DeposerDemandeInscription $action): void
    {
        // Les trois étapes sont revalidées : le client peut avoir falsifié l'état.
        foreach ([1, 2, 3] as $etape) {
            $this->valider($etape);
        }

        $cle = 'inscription:'.request()->ip();
        $max = (int) config('besypo.inscription.max_par_heure_et_ip');
        if (RateLimiter::tooManyAttempts($cle, $max)) {
            $this->addError('general', 'Trop de tentatives. Réessayez dans un moment.');
            $this->dispatch('toast', type: 'error', message: 'Trop de tentatives. Réessayez dans un moment.');

            return;
        }
        RateLimiter::hit($cle, 3600);

        $tropRapide = now()->getTimestamp() - $this->etape3Debut < (int) config('besypo.inscription.delai_minimal_secondes');
        if ($this->siteWeb !== '' || $tropRapide) {
            // Robot probable : même réponse qu'un succès, rien n'est créé.
            Journal::securite('inscription.robot_ecarte', null, ['motif' => $this->siteWeb !== '' ? 'honeypot' : 'delai']);
            if ($tropRapide && $this->siteWeb === '') {
                $this->addError('general', 'Patientez quelques secondes avant d\'envoyer, puis réessayez.');

                return;
            }
            $this->terminer($this->email);

            return;
        }

        $action->handle([
            'prenom' => $this->prenom,
            'nom' => $this->nom,
            'genre' => $this->genre,
            'ville' => $this->ville,
            'pays' => $this->pays,
            'email' => $this->email,
            'telephone' => $this->telephone,
            'password' => $this->motDePasse,
        ], (string) request()->ip());

        $this->terminer($this->email);
    }

    public function render(): View
    {
        return view('livewire.auth.inscription', ['genres' => Genre::cases()]);
    }

    private function terminer(string $email): void
    {
        $this->reset('motDePasse', 'motDePasseConfirmation');
        session()->forget('inscription');
        session()->flash('inscription_email', $email);

        $this->redirectRoute('verification.notice');
    }

    private function valider(int $etape): void
    {
        try {
            if ($etape === 2) {
                $this->telephone = (string) preg_replace('/[\s.\-()]/', '', $this->telephone);
                $this->email = Str::lower(trim($this->email));
            }
            $this->validate($this->regles($etape), [], $this->validationAttributes());
        } catch (ValidationException $e) {
            $this->step = $etape;
            $this->dispatch('focus-erreur');

            throw $e;
        }
    }

    /** @return array<string, mixed> */
    private function regles(int $etape): array
    {
        return match ($etape) {
            1 => [
                'prenom' => ['required', 'string', 'min:2', 'max:80', 'regex:'.self::NOM_REGEX],
                'nom' => ['required', 'string', 'min:2', 'max:80', 'regex:'.self::NOM_REGEX],
                'genre' => ['required', Rule::enum(Genre::class)],
                'ville' => ['required', 'string', 'min:2', 'max:100'],
                'pays' => ['required', 'string', 'min:2', 'max:100'],
            ],
            2 => [
                'email' => ['required', 'string', 'email:rfc', 'max:190'],
                'telephone' => ['nullable', 'regex:/^\+[1-9]\d{7,14}$/'],
                'motDePasse' => ['required', 'string', Password::default(), $this->motDePasseDistinctDesIdentifiants()],
                'motDePasseConfirmation' => ['required', 'string', 'same:motDePasse'],
            ],
            default => [
                'accepteConfidentialite' => ['accepted'],
                'accepteUsageDonnees' => ['accepted'],
                'accepteConditions' => ['accepted'],
            ],
        };
    }

    /** Refuse un mot de passe qui contient l'identifiant de l'adresse e-mail, le prénom ou le nom (SECURITE_LOGIN R-PWD-2). */
    private function motDePasseDistinctDesIdentifiants(): \Closure
    {
        return function (string $attribut, mixed $valeur, \Closure $echec): void {
            $mdp = Str::lower((string) $valeur);
            $morceaux = [Str::before(Str::lower($this->email), '@'), Str::lower($this->prenom), Str::lower($this->nom)];
            foreach ($morceaux as $morceau) {
                if (mb_strlen($morceau) >= 4 && str_contains($mdp, $morceau)) {
                    $echec('Le mot de passe ne doit pas contenir votre adresse e-mail, votre prénom ou votre nom.');

                    return;
                }
            }
        };
    }

    private function memoriser(int $etapeMax): void
    {
        $precedent = (int) session('inscription.etape_max', 1);
        session()->put('inscription', [
            'prenom' => $this->prenom,
            'nom' => $this->nom,
            'genre' => $this->genre,
            'ville' => $this->ville,
            'pays' => $this->pays,
            'email' => $this->email,
            'telephone' => $this->telephone,
            'etape_max' => max($precedent, $etapeMax),
        ]);
    }

    /** @return array<string, string> */
    public function validationAttributes(): array
    {
        return [
            'prenom' => 'prénom',
            'nom' => 'nom',
            'genre' => 'genre',
            'ville' => 'ville',
            'pays' => 'pays',
            'email' => 'adresse e-mail',
            'telephone' => 'téléphone',
            'motDePasse' => 'mot de passe',
            'motDePasseConfirmation' => 'confirmation du mot de passe',
            'accepteConfidentialite' => 'engagement de confidentialité',
            'accepteUsageDonnees' => 'engagement sur l\'usage des données',
            'accepteConditions' => 'conditions d\'utilisation',
        ];
    }
}
