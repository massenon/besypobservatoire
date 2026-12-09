<?php

declare(strict_types=1);

namespace App\Providers;

use App\Listeners\AppliquerExpediteur;
use App\Listeners\JournaliserEvenementsSecurite;
use App\Models\Cas;
use App\Models\CategorieCas;
use App\Models\MotifSansConsentement;
use App\Models\TypeService;
use App\Models\TypeViolence;
use App\Models\User;
use App\Models\Victime;
use App\Policies\ReferentielPolicy;
use App\Services\Messagerie\CompteursNavigation;
use App\Services\Parametres\Parametres;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Parametres::class);
        $this->app->scoped(CompteursNavigation::class);
    }

    public function boot(): void
    {
        // N+1 = exception en dev et en test (PERFORMANCE_LOAD_FAST R-P15).
        Model::preventLazyLoading(! $this->app->isProduction());

        // Alias stables pour les relations polymorphes (pièces jointes) ; non strict : les paquets gardent leurs classes.
        Relation::morphMap(['victime' => Victime::class, 'cas' => Cas::class]);

        if ($this->app->isProduction()) {
            URL::forceHttps();
        }

        // Politique de mot de passe : 12 caractères minimum, contrôle de fuite désactivable hors ligne.
        Password::defaults(function () {
            $regle = Password::min((int) config('besypo.password.longueur_min'))->max(128);

            return config('besypo.password.verifier_fuites') ? $regle->uncompromised(3) : $regle;
        });

        // Le super administrateur passe toutes les autorisations (matrice : il possède de toute façon toutes les permissions).
        Gate::before(fn (?User $user) => $user?->hasRole('super_admin') ? true : null);

        foreach ([CategorieCas::class, TypeViolence::class, TypeService::class, MotifSansConsentement::class] as $referentiel) {
            Gate::policy($referentiel, ReferentielPolicy::class);
        }

        Event::subscribe(JournaliserEvenementsSecurite::class);
        Event::listen(MessageSending::class, AppliquerExpediteur::class);
    }
}
